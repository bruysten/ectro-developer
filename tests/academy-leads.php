<?php
declare(strict_types=1);

$dir = sys_get_temp_dir().'/ectro-academy-leads-'.bin2hex(random_bytes(6));
mkdir($dir, 0700);
putenv('APP_DATA_DIR='.$dir);
putenv('APP_ENV=development');
putenv('APP_KEY='.base64_encode(random_bytes(32)));
register_shutdown_function(static function () use ($dir): void {
    foreach (glob($dir.'/*') as $file) unlink($file);
    rmdir($dir);
});

require __DIR__.'/../app/public-readiness.php';

$checks = 0;
function expectLead(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    ++$checks;
}
function rejectsLead(int $status, callable $call): void {
    try {
        $call();
    } catch (ApiError $error) {
        expectLead($error->status === $status, "Expected HTTP $status, got {$error->status}: {$error->getMessage()}");
        return;
    }
    throw new RuntimeException("Expected HTTP $status");
}

$admin = ['id'=>id(), 'role'=>'admin'];
query('INSERT INTO users(id,name,email,password,role,created_at) VALUES(?,?,?,?,?,?)',
    [$admin['id'], 'Test administrator', 'admin@example.test', 'unused', 'admin', now()]);
$mail = [
    'enabled'=>true, 'api_key'=>'fake', 'api_secret'=>'fake',
    'app_url'=>'https://academy.example.test', 'sender_email'=>'sender@example.test', 'sender_name'=>'Academy',
];
$cfg = [
    'readiness_privacy_url'=>'https://academy.example.test/privacy/',
    'readiness_contact'=>ACADEMY_CONTACT,
];
$messages = [];
$send = static function (array $payload) use (&$messages): array {
    $messages[] = $payload['Messages'][0];
    return [200, '{"Messages":[{"Status":"success"}]}'];
};
$failSend = static fn(array $payload): array => [401, '{}'];
$contact = [
    'email'=>'Dana@EXAMPLE.TEST', 'name'=>'Dana Example', 'company'=>'Example Team',
    'interest'=>'Data & AI Masterclass', 'lang'=>'de', 'message'=>"Erste Zeile\nZweite Zeile", 'consent'=>true,
];

rejectsLead(422, fn() => saveAcademyLead([...$contact, 'consent'=>false], 'contact', $mail, $send));
rejectsLead(422, fn() => saveAcademyLead([...$contact, 'email'=>'invalid'], 'contact', $mail, $send));
expectLead(academyLeadList([])['total'] === 0 && !$messages, 'Invalid requests create neither a lead nor mail');
saveAcademyLead($contact, 'contact', $mail, $send);
$list = academyLeadList(['search'=>'EXAMPLE TEAM','status'=>'new']);
expectLead($list['total'] === 1 && count($list['items']) === 1, 'Search and status identify a lead');
$row = $list['items'][0];
expectLead($row['email'] === 'dana@example.test' && $row['message'] === $contact['message'], 'Contact fields are captured');
expectLead($row['source'] === 'contact' && $row['consent'] === 'contact-request-v1' && (bool)$row['requested_at'], 'Contact acknowledgement and request time are captured');
expectLead($row['notification'] === 'sent' && $messages[0]['To'][0]['Email'] === ACADEMY_CONTACT &&
    $messages[0]['ReplyTo']['Email'] === $row['email'] && str_contains($messages[0]['TextPart'], '/admin/#leads'),
    'Lead notification has the configured administrative destination and reply address');
expectLead($messages[0]['TrackOpens'] === 'disabled' && $messages[0]['TrackClicks'] === 'disabled', 'Lead mail disables tracking');

saveAcademyLead([...$contact, 'email'=>'delivery-failed@example.test'], 'contact', $mail, $failSend);
expectLead(academyLeadList(['search'=>'delivery-failed'])['items'][0]['notification'] === 'failed', 'A mail failure preserves the inquiry with its delivery state');
saveAcademyLead([...$contact, 'email'=>'mail-disabled@example.test'], 'contact', [...$mail, 'enabled'=>false], $send);
expectLead(academyLeadList(['search'=>'mail-disabled'])['items'][0]['notification'] === 'disabled' && count($messages) === 1, 'Disabled mail preserves the inquiry without invoking transport');

$update = ['id'=>$row['id'], 'version'=>(int)$row['version'], 'status'=>'working', 'notes'=>'Internal follow-up'];
rejectsLead(403, fn() => manageAcademyLead(['id'=>$admin['id'], 'role'=>'teacher'], $update));
rejectsLead(422, fn() => manageAcademyLead($admin, [...$update, 'status'=>'invalid']));
expectLead(manageAcademyLead($admin, $update)['ok'], 'Administrator updates status and notes');
rejectsLead(409, fn() => manageAcademyLead($admin, $update));
$edited = academyLeadList(['status'=>'working'])['items'][0];
expectLead($edited['notes'] === $update['notes'] && (int)$edited['version'] === $update['version'] + 1, 'Concurrent update cannot overwrite a newer version');
$crmEntry = academyLeadList(['status'=>'working'], true)['items'][0];
expectLead(!array_intersect(['notes','notification','consent','version','requested_at'], array_keys($crmEntry)), 'CRM reads omit internal notes and consent metadata');
$withdraw = [...$update, 'version'=>(int)$edited['version'], 'status'=>'withdrawn'];
manageAcademyLead($admin, $withdraw);
expectLead(academyLeadList(['status'=>'withdrawn'])['total'] === 1 &&
    academyLeadList(['status'=>'withdrawn'], true)['total'] === 0, 'Withdrawn records stay visible to administrators and disappear from CRM results');
rejectsLead(409, fn() => manageAcademyLead($admin, [...$withdraw, 'version'=>$withdraw['version'] + 1, 'status'=>'new']));
rejectsLead(409, fn() => manageAcademyLead($admin, [...$withdraw, 'delete'=>true]));
expectLead(manageAcademyLead($admin, ['id'=>$row['id'], 'version'=>$withdraw['version'] + 1, 'delete'=>true])['ok'], 'Administrator deletes at the current version');
expectLead(academyLeadList(['status'=>'withdrawn'])['total'] === 0, 'Deleted records are gone');
$events = json_encode(all("SELECT event,details FROM events WHERE event LIKE 'lead.%'"), JSON_THROW_ON_ERROR);
expectLead(str_contains($events, 'lead.deleted') && !str_contains($events, $row['email']) && !str_contains($events, $update['notes']), 'Audit history records actions without personal fields or notes');

$answers = array_fill_keys(array_keys(checkCatalogue(true)['criteria']), 'unknown');
$reportInput = ['answers'=>$answers, 'lang'=>'en'];
$previewInput = [...$reportInput, 'preview'=>true];
$preview = checkSubmit($previewInput, $mail, $cfg, $send);
expectLead($preview === ['preview'=>['score'=>1.0, 'upperScore'=>7.0, 'unknown'=>30]], 'Preview only exposes the score bounds and open count');
expectLead(checkSubmit($previewInput, [...$mail, 'enabled'=>false], $cfg, $send) === $preview && count($messages) === 1,
    'Preview never requires or sends an email');
rejectsLead(503, fn() => checkSubmit($reportInput, [...$mail, 'enabled'=>false], $cfg, $send));
rejectsLead(422, fn() => checkSubmit([...$previewInput, 'answers'=>[]], $mail, $cfg, $send));
$complete = array_fill_keys(array_keys($answers), 'yes');
expectLead(checkSubmit([...$previewInput, 'answers'=>$complete], $mail, $cfg, $send)['preview']['score'] == 7, 'Established practices reach the top of the scale');
$german = checkReport($complete, false);
$html = readinessMailHtml($german, false, $cfg['readiness_privacy_url'], null);
expectLead(str_contains($html, '7,0') && substr_count($html, 'scope="rowgroup"') === 10 &&
    !str_contains($html, '#confirm=') && !str_contains($html, '<img'), 'Graphical German report contains all topics and no remote images');
expectLead(checkSubmit([...$previewInput, 'answers'=>$complete, 'email'=>'preview@example.test','delivery'=>true,'contact'=>true], $mail, $cfg, $send)['preview'] === $german['bounds']
    && count($messages) === 1 && academyLeadList(['search'=>'preview@example.test'])['total'] === 0, 'Preview matches mail bounds and cannot trigger delivery or a lead');
$delivery = [...$reportInput, 'email'=>'report@example.test', 'delivery'=>true];
rejectsLead(422, fn() => checkSubmit([...$delivery, 'delivery'=>false], $mail, $cfg, $send));
$sent = checkSubmit($delivery, $mail, $cfg, $send);
expectLead($sent === ['sent'=>true, 'contact'=>false] && $messages[1]['To'][0]['Email'] === $delivery['email'] &&
    !str_contains($messages[1]['TextPart'], '#confirm='), 'Result-only delivery sends a localized report without a contact link');
$inline=$messages[1]['InlinedAttachments'][0];
expectLead($inline['ContentType']==='image/png' && str_contains($messages[1]['HTMLPart'], 'src="cid:'.$inline['ContentID'].'"') &&
    base64_decode($inline['Base64Content'],true)===readinessRadarPng(checkReport($answers,true)['topics']) &&
    !preg_match('/<img[^>]+src="https?:/i',$messages[1]['HTMLPart']), 'Mailjet embeds the calculated profile by CID without remote images');
expectLead(academyLeadList(['search'=>'report@example.test'])['total'] === 0, 'Result-only delivery does not create a lead');
rejectsLead(502, fn() => checkSubmit([...$delivery, 'email'=>'not-delivered@example.test'], $mail, $cfg, $failSend));

$request = [...$delivery, 'email'=>'callback@example.test', 'contact'=>true];
$sent = checkSubmit($request, $mail, $cfg, $send);
$matched = preg_match('~https://academy\.example\.test/readiness/\?lang=en#confirm=(\S+)~', $messages[2]['TextPart'], $matches);
expectLead($sent === ['sent'=>true, 'contact'=>true] && $matched === 1, 'Optional contact request adds the localized confirmation link');
expectLead(academyLeadList(['search'=>$request['email']])['total'] === 0, 'Awaiting confirmation creates no Academy lead');
expectLead(str_contains($messages[2]['HTMLPart'], 'Confirm contact request') && str_contains($messages[2]['HTMLPart'], $matches[1])
    && !str_contains($messages[1]['HTMLPart'], '#confirm='), 'Only opted-in recipients get confirmation in the HTML report');
$confirm = ['confirm'=>rawurldecode($matches[1])];
expectLead(checkSubmit($confirm, $mail, $cfg, $send) === ['confirmed'=>true], 'Confirmation processes the contact request');
$lead = academyLeadList(['search'=>$request['email']])['items'][0];
expectLead($lead['source'] === 'readiness' && $lead['consent'] === 'readiness-contact-v1' && $lead['lang'] === 'en' &&
    $lead['interest'] === 'Executive AI Bootcamp' && $lead['message'] === '', 'Confirmed lead contains the English recommendation and no assessment answers');
expectLead($messages[3]['To'][0]['Email'] === ACADEMY_CONTACT && $messages[3]['ReplyTo']['Email'] === $lead['email'],
    'Confirmation sends the internal lead notification');
rejectsLead(429, fn() => checkSubmit($confirm, $mail, $cfg, $send));
expectLead(academyLeadList(['search'=>$request['email']])['total'] === 1 && count($messages) === 4, 'Confirmation replay produces no duplicate lead or mail');

for ($i = 0; $i < 25; ++$i) {
    saveAcademyLead([...$contact, 'email'=>"page-$i@example.test"], 'contact', [...$mail, 'enabled'=>false], $send);
}
$first = academyLeadList([]);
$second = academyLeadList(['page'=>2]);
expectLead($first['total'] === 28 && count($first['items']) === 25 && count($second['items']) === 3 &&
    !array_intersect(array_column($first['items'], 'id'), array_column($second['items'], 'id')), 'Stable pages contain distinct records with a consistent total');
rejectsLead(422, fn() => academyLeadList(['status'=>'invalid']));
rejectsLead(422, fn() => academyLeadList(['page'=>0]));

// Separate delivery from consulting consent and score sharing in all three perspectives.
foreach ([['personal',''],['team','lead'],['team','member'],['organization','area'],['organization','whole']] as [$scope,$role]) {
    $address = "case-$scope-$role@example.test";
    $a = array_fill_keys(array_keys(checkCatalogue(false,$scope)['criteria']), 'partial');
    $input = ['scope'=>$scope,'role'=>$role,'answers'=>$a,'email'=>$address,'lang'=>'de','contact'=>true,'shareResult'=>true,'delivery'=>true];
    $before = count($messages);
    $peek = checkSubmit([...$input,'preview'=>true], $mail, $cfg, $send);
    expectLead(!empty($peek['tips']['en']['week']) && !empty($peek['tips']['de']['insight']) && $before===count($messages), 'Bilingual actionable preview');
    rejectsLead(422,fn()=>checkSubmit([...$input,'role'=>'wrong'], $mail, $cfg, $send));
    rejectsLead(422,fn()=>checkSubmit([...$input,'delivery'=>false], $mail, $cfg, $send));
    checkSubmit($input,$mail,$cfg,$send);
    $msg = $messages[$before];
    expectLead(str_contains($msg['HTMLPart'],'src="cid:'.READINESS_CHART_ID.'"') && str_contains($msg['HTMLPart'],'CRM'), 'Chart and permission in report');
    expectLead(preg_match('~#confirm=([^&\s]+)&result=1~',$msg['TextPart'],$match)===1,'Score sharing must be disclosed in the confirmation');
    $confirmation=['confirm'=>rawurldecode($match[1])];
    rejectsLead(422,fn()=>checkSubmit($confirmation,$mail,$cfg,$send));
    expectLead(!academyLeadList(['search'=>$address],true)['total'],'No score or lead before explicit opt-in');
    checkSubmit($confirmation+['acceptResult'=>true],$mail,$cfg,$send);
    $crm=academyLeadList(['search'=>$address],true)['items'][0];
    $report = checkRoleReport($a,false,$scope,$role);
    expectLead(str_ends_with($crm['message'],$report['range'].' / 7') && !str_contains($crm['message'],array_key_first($a)), 'Only the overall result goes to CRM');
    expectLead(!str_contains($messages[$before+1]['TextPart'],$crm['message']), 'Internal email does not contain the score');
}
rejectsLead(422,fn()=>checkSubmit([...$input,'scope'=>'personal','role'=>'','preview'=>true],$mail,$cfg,$send));
rejectsLead(422,fn()=>checkSubmit([...$input,'scope'=>'unrecognised'], $mail, $cfg, $send));

echo "$checks Academy lead and public readiness delivery checks passed.\n";
