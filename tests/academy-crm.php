<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
$root = sys_get_temp_dir().'/ectro-academy-crm-'.bin2hex(random_bytes(6));
if (!mkdir($root, 0700)) throw new RuntimeException('Could not create fixture directory');
register_shutdown_function(static function () use ($root) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir()) rmdir($file->getPathname());
        else unlink($file->getPathname());
    }
    rmdir($root);
});
putenv('APP_DATA_DIR='.$root.'/academy');
putenv('APP_ENV=development');
putenv('APP_KEY='.base64_encode(random_bytes(32)));
$secret = bin2hex(random_bytes(32));
putenv('ACADEMY_CRM_SECRET='.$secret);
require __DIR__.'/../app/public-readiness.php';

function check(bool $valid, string $message): void {
    if (!$valid) throw new RuntimeException($message);
}
function reject(int $status, callable $action): void {
    try {
        $action();
    } catch (ApiError $error) {
        check($error->status === $status, "Expected HTTP $status, received {$error->status}");
        return;
    }
    throw new RuntimeException("Expected HTTP $status rejection");
}

$mail = ['enabled'=>false];
$contact = ['email'=>'EXAMPLE@EXAMPLE.TEST','name'=>'Fixture Person','company'=>'Fixture Ltd',
    'interest'=>'Workshop','lang'=>'en','message'=>'Sample enquiry','consent'=>true];
reject(422, fn()=>saveAcademyLead(array_replace($contact, ['consent'=>false]), 'contact', $mail));
check(academyLeadList([], true)['total'] === 0, 'Unconsented contact must not enter the feed');
saveAcademyLead($contact, 'contact', $mail);
$demoMail = $mail + ['sender_email'=>'academy@example.test','sender_name'=>'Fixture Academy',
    'app_url'=>'https://academy.example.test','api_key'=>'fake','api_secret'=>'fake'];
$demoMail['enabled'] = true;
$demoConfig = ['readiness_privacy_url'=>'https://academy.example.test/privacy','readiness_contact'=>'academy@example.test'];
$answers = array_fill_keys(array_keys(checkCatalogue(true)['criteria']), 'unknown');
$outbox = [];
$transport = static function (array $payload) use (&$outbox): array {
    $outbox[] = $payload['Messages'][0];
    return [200, '{"Messages":[{"Status":"success"}]}'];
};
checkSubmit(['answers'=>$answers,'email'=>'report@example.test','delivery'=>true], $demoMail, $demoConfig, $transport);
checkSubmit(['answers'=>$answers,'email'=>'readiness@example.test','delivery'=>true,'contact'=>true], $demoMail, $demoConfig, $transport);
check(academyLeadList([], true)['total'] === 1, 'Result delivery and unconfirmed readiness contact create no leads');
check(preg_match('/#confirm=(\S+)/', $outbox[1]['TextPart'], $confirmation) === 1, 'Confirmation link sent to requester');
$confirm = ['confirm'=>rawurldecode($confirmation[1])];
checkSubmit($confirm, $demoMail, $demoConfig, $transport);
reject(429, fn()=>checkSubmit($confirm, $demoMail, $demoConfig, $transport));
$lead = academyLeadList(['search'=>'EXAMPLE@EXAMPLE.TEST'], true)['items'][0];
check($lead['source'] === 'contact' && $lead['email'] === 'example@example.test' && $lead['message'] === 'Sample enquiry', 'CRM receives the contact fields');
check(academyLeadList(['search'=>'READINESS@EXAMPLE.TEST'], true)['items'][0]['source'] === 'readiness', 'CRM receives confirmed readiness follow-ups');
$admin = ['id'=>id(), 'role'=>'admin'];
query('INSERT INTO users(id,name,email,password,role,created_at) VALUES(?,?,?,?,?,?)', [$admin['id'],'Fixture Admin','admin@example.test','unused','admin',now()]);
$update = ['id'=>$lead['id'],'status'=>'contacted','notes'=>'Internal notes','version'=>1];
reject(403, fn()=>manageAcademyLead(['role'=>'user'], $update));
manageAcademyLead($admin, $update);
reject(409, fn()=>manageAcademyLead($admin, $update));
$rows = academyLeadList(['status'=>'contacted'], true);
check($rows['total'] === 1 && $rows['items'][0]['id'] === $lead['id'], 'CRM reads the current state');
check(!array_intersect(['notes','consent','version','notification','requested_at'], array_keys($rows['items'][0])), 'CRM field projection excludes internal metadata');
manageAcademyLead($admin, array_replace($update, ['status'=>'withdrawn','version'=>2]));
check(academyLeadList([], true)['total'] === 1 && academyLeadList(['status'=>'withdrawn'], true)['total'] === 0, 'CRM excludes withdrawn leads for every filter');
check(academyLeadList(['status'=>'withdrawn'])['total'] === 1, 'Academy administrator retains visibility of withdrawn records');

$body = '{"page":1,"search":"","status":""}';
$sign = static fn($time,$nonce,$payload) => hash_hmac('sha256',"academy-leads.v1\n$time\n$nonce\n$payload",$secret);
$time = (string)time();
$nonce = id();
$signature = $sign($time, $nonce, $body);
reject(403, fn()=>verifyCrmRead($body.' ', $time, $nonce, $signature));
verifyCrmRead($body, $time, $nonce, $signature);
reject(403, fn()=>verifyCrmRead($body, $time, $nonce, $signature));
$expired = (string)(time()-90);
$nonce = id();
reject(403, fn()=>verifyCrmRead($body, $expired, $nonce, $sign($expired, $nonce, $body)));
reject(403, fn()=>verifyCrmRead($body, $time, 'invalid', $sign($time, 'invalid', $body)));
putenv('ACADEMY_CRM_SECRET=short');
reject(403, fn()=>verifyCrmRead($body, $time, $nonce, $sign($time, $nonce, $body)));

echo "Academy CRM lead projection, status, consent, and signed-read checks passed.\n";

// Managed secrets override legacy configuration even when the most recent action is a revocation.
putenv('ACADEMY_CRM_SECRET='.$secret);
$server = academyCrmStatus();
check($server['source']==='server' && $server['configured'], 'Legacy installation is still connected');
$replace = ['operation'=>'rotate','version'=>$server['version']];
reject(403,fn()=>changeAcademyCrm(['role'=>'teacher'],$replace));
reject(422,fn()=>changeAcademyCrm($admin,['operation'=>'create','version'=>$server['version']]));
$managed = changeAcademyCrm($admin,$replace);
reject(409,fn()=>changeAcademyCrm($admin,$replace));
check(strlen($managed['secret'])===64 && ctype_xdigit($managed['secret']), '256-bit random secret');
check($managed['status']===academyCrmStatus() && !isset($managed['status']['secret']), 'Only generation returns the secret');
check(!isset(settings()['academy_crm']), 'Integration is excluded from generic settings');
check(!str_contains(json_encode(all("SELECT value FROM settings")), $managed['secret']), 'Stored secret is encrypted');
$verify = static function(string $key) use ($body): string {
    $time = (string)time();
    $nonce = id();
    return verifyCrmRead($body,$time,$nonce,hash_hmac('sha256',"academy-leads.v1\n$time\n$nonce\n$body",$key));
};
reject(403,fn()=>$verify($secret));
$version = $verify($managed['secret']);
reject(422,fn()=>academyCrmRead(['page'=>-1], $version));
check(academyCrmStatus()['lastRead']===null,'Failed filter does not confirm a connection');
$feed = academyCrmRead(['page'=>1],$verify($managed['secret']));
$confirmed = academyCrmStatus();
check($feed['total']===1 && $confirmed['lastRead'] && $confirmed['readId'], 'Confirmed read records success');
check(!isset(settings()['academy_crm_read']), 'Read state stays private');
academyCrmRead([], $verify($managed['secret']));
check(academyCrmStatus()['readId']!==$confirmed['readId'],'Consecutive reads can be distinguished');
$fresh = changeAcademyCrm($admin,['operation'=>'rotate','version'=>$version]);
check(!$fresh['status']['lastRead'] && $fresh['secret']!==$managed['secret'],'Rotation resets the access indicator');
reject(403,fn()=>academyCrmRead([], $version));
reject(403,fn()=>$verify($managed['secret']));
$revoke = ['operation'=>'revoke','version'=>$verify($fresh['secret'])];
$revoked = changeAcademyCrm($admin,$revoke);
check(!isset($revoked['secret']) && !$revoked['status']['configured'], 'Revocation removes the current key');
reject(403,fn()=>$verify($fresh['secret']));
reject(403,fn()=>$verify($secret));
$created = changeAcademyCrm($admin,['operation'=>'create','version'=>$revoked['status']['version']]);
check($verify($created['secret'])===$created['status']['version'], 'Can reconnect after revocation');
$events = all("SELECT event, details FROM events WHERE event LIKE 'admin.crm.%'");
check(array_column($events,'event')===['admin.crm.rotate','admin.crm.rotate','admin.crm.revoke','admin.crm.create']
    && array_unique(array_column($events,'details'))===['[]'], 'Audit trail without key material');
echo "CRM secret configuration, rotation, revocation, stale changes and signed status checks passed.\n";

if (isset($argv[1])) {
    $entry = realpath($argv[1].'/endpoints/dashboard/academy-leads.php');
    check($entry !== false, 'Supply the ECTRO-CRM checkout as the first argument');
    $crmData = $root.'/crm';
    $fixture = static function (string $relative, array $data) use ($crmData): void {
        $path = $crmData.'/'.$relative;
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
        file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));
    };
    $fixture('companies/intel/company.json', ['id'=>'intel','name'=>'  Intelligence   GMBH  ']);
    $fixture('companies/other/company.json', ['id'=>'other','name'=>'Fixture Parent Ltd']);
    $sessionId = id();
    $session = ['sessionId'=>$sessionId,'userId'=>'fixture','scope'=>'frontend','tenantId'=>'',
        'ipHash'=>hash('sha256','127.0.0.1'),'userAgentHash'=>hash('sha256',''), 'expiresAt'=>gmdate('c',time()+300)];
    $fixture('sessions/'.$sessionId.'.json', $session);
    $fixture('users/fixture/credentials.json', ['userId'=>'fixture','systemRole'=>'user','status'=>'active']);
    $probe = static function (string $pin, string $tenant = '', ?string $sessionHeader = null, bool $scopeOnly = true) use ($entry,$crmData,$sessionId,$secret):array {
        $runner = <<<'RUNNER'
        define('SYSTEM_DATA_PATH', $argv[2]);
        define('SYSTEM_LOG_PATH', $argv[2].'/logs');
        define('DATA_PATH', $argv[2]);
        define('TENANT_ID', $argv[4]);
        putenv('ACADEMY_INTELLIGENCE_COMPANY_ID='.$argv[3]);
        $secret = $argv[6];
        putenv('ACADEMY_CRM_SECRET='.$secret);
        function curl_init(string $url): stdClass {
            if ($url !== 'https://ectro-academy.de/api/academy-leads.php') throw new RuntimeException('Unexpected Academy URL');
            return new stdClass();
        }
        function curl_setopt_array(stdClass $handle, array $opts): bool {
            $handle->opts = $opts;
            return true;
        }
        function curl_exec(stdClass $handle): bool {
            $opts = $handle->opts;
            $headers = [];
            foreach ($opts[CURLOPT_HTTPHEADER] as $entry) {
                [$name, $value] = explode(': ', $entry, 2);
                $headers[$name] = $value;
            }
            $time = $headers['X-Academy-Time'];
            $nonce = $headers['X-Academy-Nonce'];
            $body = $opts[CURLOPT_POSTFIELDS];
            $digest = hash_hmac('sha256', "academy-leads.v1\n$time\n$nonce\n$body", getenv('ACADEMY_CRM_SECRET'));
            if ($digest !== $headers['X-Academy-Signature'] || !$opts[CURLOPT_SSL_VERIFYPEER]) {
                throw new RuntimeException('Invalid Academy request');
            }
            $leads = ['unique@example.test','multiple@example.test','other@example.test'];
            $response = json_encode(['total'=>count($leads),'items'=>array_map(static fn($email)=>['email'=>$email], $leads)]);
            return $opts[CURLOPT_WRITEFUNCTION]($handle, $response) === strlen($response);
        }
        function curl_getinfo(stdClass $handle, int $option): int { return 200; }

        $_SERVER['SCRIPT_FILENAME'] = $argv[1];
        $_SERVER['SCRIPT_NAME'] = $_SERVER['REQUEST_URI'] = '/endpoints/dashboard/academy-leads.php';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_X_SESSION_ID'] = $argv[5];
        $_POST = $argv[7] === 'scope' ? ['scopeOnly'=>1] : [];
        require $argv[1];
        RUNNER;
        $process = proc_open([PHP_BINARY,'-d','disable_functions=curl_init,curl_setopt_array,curl_exec,curl_getinfo',
            '-r',$runner,$entry,$crmData,$pin,$tenant,$sessionHeader ?? $sessionId,$secret,$scopeOnly ? 'scope' : 'leads'],
            [1=>['pipe','w'], 2=>['pipe','w']], $pipes);
        check(is_resource($process), 'Could not start CRM probe');
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        check(proc_close($process) === 0, 'CRM scope probe failed: '.$errors);
        return json_decode($output, true, 16, JSON_THROW_ON_ERROR);
    };
    $fixture('users/fixture/profile.json', ['companies'=>['other']]);
    check(($probe('intel')['error'] ?? '') === 'company', 'Unrelated company member cannot access the connector');
    $fixture('users/fixture/profile.json', ['companies'=>['intel']]);
    check($probe('intel') === ['companyId'=>'intel'], 'Assigned CRM member can see the lead entry');
    $fixture('clients/in-scope/client.json', ['id'=>'in-scope','initCompanyId'=>'intel']);
    $fixture('clients/out-of-scope/client.json', ['id'=>'out-of-scope','companyIds'=>['other']]);
    $fixture('clients/in-scope/stakeholders/first/stakeholder.json', ['id'=>'first','email'=>'first@example.test',
        'additionalEmails'=>[' UNIQUE@example.test ','unique@example.test','multiple@example.test']]);
    $fixture('clients/in-scope/stakeholders/second/stakeholder.json', ['id'=>'second','email'=>'multiple@example.test']);
    $fixture('clients/out-of-scope/stakeholders/third/stakeholder.json', ['id'=>'third','email'=>'other@example.test',
        'additionalEmails'=>['unique@example.test']]);
    $items = $probe('intel', scopeOnly:false)['items'];
    check(array_column($items, 'companyId') === ['intel','intel','intel'], 'Every result is scoped to intelligence GmbH');
    check(array_column($items, 'matches') === [1,2,0] && array_column($items, 'stakeholder') === ['first',null,null],
        'Match secondary addresses, deduplicate a stakeholder, and exclude other companies');
    check($probe('') === ['companyId'=>'intel'], 'Unique legal name resolves with normalized case and spaces');
    check(($probe('other')['error'] ?? '') === 'company_mapping', 'A pin pointing to another legal company fails closed');
    check(($probe('intel', '', '')['error'] ?? '') === 'invalid_session', 'An unauthenticated caller cannot resolve lead scope');
    $fixture('users/fixture/credentials.json', ['userId'=>'fixture','systemRole'=>'auditor','status'=>'active']);
    check(($probe('intel')['error'] ?? '') === 'forbidden', 'Finance-only role cannot view leads');
    $fixture('users/fixture/credentials.json', ['userId'=>'fixture','systemRole'=>'root','status'=>'active']);
    $fixture('users/fixture/profile.json', ['companies'=>[]]);
    check($probe('intel') === ['companyId'=>'intel'], 'CRM root can access its main company feed');
    $fixture('companies/duplicate/company.json', ['id'=>'duplicate','name'=>'intelligence GmbH']);
    unlink($crmData.'/_cache/summaries/companies-summary.json');
    check(($probe('')['error'] ?? '') === 'company_mapping', 'Ambiguous legal name requires a valid pin');
    $tenant = 'fixture-tenant';
    $fixture('sessions/'.$sessionId.'.json', array_replace($session, ['tenantId'=>$tenant]));
    $fixture('users/fixture/credentials.json', ['userId'=>'fixture','systemRole'=>'user','status'=>'active']);
    check(($probe('intel', $tenant)['error'] ?? '') === 'forbidden', 'A client workspace cannot access Academy leads');
    echo "CRM main-workspace access, roles, company mapping, and stakeholder matching checks passed.\n";
}
