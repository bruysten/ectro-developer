<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/mail.php';
require_once __DIR__.'/academy-crm-delivery.php';

const ACADEMY_CONTACT='hello@intelligence-gmbh.com';
const LEAD_STATES=['new','working','contacted','won','closed','withdrawn'];

function saveAcademyLead(array $data, string $source, array $mail, ?callable $transport=null, ?callable $crmTransport=null): void {
    $id=id();
    $direct=$source==='contact';
    $email=emailField($data);
    $name=$direct ? textField($data,'name',100) : '';
    $company=$direct ? textField($data,'company',140,false) : '';
    $interest=textField($data,'interest',120);
    $message=$direct ? textField($data,'message',2000,false) : textField($data,'sharedResult',120,false);
    $lang=($data['lang']??'de')==='en'?'en':'de';
    $requested=$direct ? now() : $data['requested'];
    $consent=$direct?'contact-request-v1':'readiness-contact-v1';
    if (!$direct && $message!=='') $consent='readiness-result-v1';
    if ($direct && ($data['consent']??null)!==true) fail(422,'Bitte bestätigen Sie die Kontaktanfrage.');
    if (preg_match('/[\r\n]/',$name.$company.$interest)) fail(422,'Ungültige Eingabe.');
    query('INSERT INTO academy_leads(id,source,email,name,company,interest,lang,message,created_at,requested_at,consent) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
        [$id,$source,$email,$name,$company,$interest,$lang,$message,now(),$requested,$consent]);
    $state='disabled';
    if ($mail['enabled']) {
        $body=$direct?$message:'';
        $text="ECTRO Academy · $interest\n$name\n$company\n$email\n$lang\n\n$body\n\n".$mail['app_url'].'/admin/#leads';
        $state=mailjetSend($mail,['To'=>[['Email'=>ACADEMY_CONTACT]],'ReplyTo'=>['Email'=>$email],
            'Subject'=>'ECTRO Academy · Neue Anfrage','TextPart'=>$text,'TrackOpens'=>'disabled','TrackClicks'=>'disabled'],false,$transport)['status'];
    }
    query('UPDATE academy_leads SET notification=? WHERE id=?',[$state,$id]);
    academyCrmTryLeadDelivery($id, $crmTransport);
}

function academyLeadList(array $data,bool $crm=false):array {
    $page=filter_var($data['page']??1,FILTER_VALIDATE_INT);
    $status=$data['status']??'';
    $search=textField($data,'search',120,false);
    if (!$page || $page<1 || $page>100000 || ($status!=='' && !in_array($status,LEAD_STATES,true))) fail(422,'Ungültiger Filter.');
    $where=$crm?"status!='withdrawn'":"1=1";
    $params=[];
    if ($status!=='') { $where.=' AND status=?';$params[]=$status; }
    if ($search!=='') {
        $where.=" AND instr(lower(name||' '||company||' '||email||' '||interest), lower(?))>0";
        $params[]=$search;
    }
    $columns=$crm?'id,source,email,name,company,interest,lang,message,created_at,status':'*';
    return ['total'=>(int)one("SELECT count(*) n FROM academy_leads WHERE $where",$params)['n'],
        'items'=>all("SELECT $columns FROM academy_leads WHERE $where ORDER BY created_at DESC,id LIMIT 25 OFFSET ".(($page-1)*25),$params)];
}

function manageAcademyLead(array $admin,array $data, ?callable $crmTransport=null):array {
    if (($admin['role']??'')!=='admin') fail(403,'Kein Zugriff.');
    $id=textField($data,'id',32);
    $version=$data['version']??0;
    $delete=($data['delete']??false)===true;
    $status=$data['status']??'';
    $notes=textField($data,'notes',3000,false);
    if (!is_int($version)||(!$delete&&!in_array($status,LEAD_STATES,true))) fail(422,'Ungültige Anfrage.');
    $result = transaction(function()use($id,$version,$delete,$admin,$status,$notes){
        $stmt=$delete ? query('DELETE FROM academy_leads WHERE id=? AND version=?',[$id,$version])
            :query("UPDATE academy_leads SET status=?,notes=?,version=version+1 WHERE id=? AND version=? AND (status!='withdrawn' OR ?='withdrawn')",[$status,$notes,$id,$version,$status]);
        if(!$stmt->rowCount()) fail(409,'Eintrag geändert oder gelöscht. Bitte neu laden.');
        audit($admin['id'],$delete?'lead.deleted':'lead.updated',['id'=>$id,'status'=>$status]);
        return ['ok'=>true];
    });
    academyCrmTryLeadDelivery($id, $crmTransport);
    return $result;
}

function academyCrmKey():string {
    if (!empty(academyCrmDeliverySettings()['legacyRetired'])) return '';
    return (string)(getenv('ACADEMY_CRM_SECRET') ?: (config()['academy_crm_secret']??''));
}
function verifyCrmRead(string $body,string $time,string $nonce,string $signature):void {
    $key=academyCrmKey();
    if(strlen($key)<32 || !ctype_digit($time) || abs(time()-(int)$time)>60 || !preg_match('/^[a-f0-9]{32}$/D',$nonce)
        || !hash_equals(hash_hmac('sha256',"academy-leads.v1\n$time\n$nonce\n$body",$key),$signature)) fail(403,'Forbidden');
    $hash=hash('sha256','crm-read:'.$nonce);
    query('DELETE FROM rate_limits WHERE expires < ?',[time()]);
    if(!query('INSERT OR IGNORE INTO rate_limits(key,hits,expires) VALUES(?,1,?)',[$hash,time()+125])->rowCount())fail(403,'Forbidden');
}
