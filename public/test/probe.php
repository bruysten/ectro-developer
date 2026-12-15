<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/bootstrap.php';
secureHeaders();
header('X-Robots-Tag: noindex, nofollow');
try {
    if (!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)) {
        header('Allow: GET, POST'); jsonOut(['error'=>'method'],405);
    }
    sessionStart();
    if ($_SERVER['REQUEST_METHOD']==='GET') {
        $_SESSION['diagnostic_nonce']=bin2hex(random_bytes(24));
        $_SESSION['diagnostic_at']=time();
        $nonce=$_SESSION['diagnostic_nonce'];
        session_write_close();
        $manifest=json_decode(file_get_contents(APP_ROOT.'/docs/asset-integrity.json'),true,512,JSON_THROW_ON_ERROR);
        $assets=[];
        foreach (['app.js','app.css','academy/home.css','lab-worker.js','sandbox/sandbox.js'] as $name) {
            $path=$name==='sandbox/sandbox.js'?'public/'.$name:'public/assets/'.$name;
            $assets[]=['url'=>substr($path,6),'sha256'=>$manifest[$path]??hash_file('sha256',APP_ROOT.'/'.$path)];
        }
        jsonOut(['nonce'=>$nonce,'assets'=>$assets]);
    }
    if ((int)($_SERVER['CONTENT_LENGTH']??0)>512) jsonOut(['error'=>'size'],413);
    $data=input();
    if (!is_string($data['nonce']??null) || empty($_SESSION['diagnostic_nonce']) ||
        !hash_equals($_SESSION['diagnostic_nonce'],$data['nonce']) ||
        time()-(int)($_SESSION['diagnostic_at']??0)>180) jsonOut(['error'=>'session'],403);
    unset($_SESSION['diagnostic_nonce']);
    if (time()>=(int)($_SESSION['diagnostic_until']??0)) {
        $_SESSION['diagnostic_until']=time()+60;
        $_SESSION['diagnostic_hits']=0;
    }
    if ((int)($_SESSION['diagnostic_hits']??0)>=12) jsonOut(['error'=>'wait'],429);
    $_SESSION['diagnostic_hits']=(int)($_SESSION['diagnostic_hits']??0)+1;
    session_write_close();
    $ok=false; $temporary=null; $started=hrtime(true);
    try {
        $sample=random_bytes(32);
        if (!hash_equals($sample,decryptSecret(encryptSecret($sample)))) throw new RuntimeException('crypto');
        $temporary=tempnam(dataDir(),'.diagnostic-');
        if ($temporary===false) throw new RuntimeException('storage');
        chmod($temporary,0600);
        $test=new PDO('sqlite:'.$temporary,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $test->exec('CREATE TABLE probe (value TEXT)');
        $statement=$test->prepare('INSERT INTO probe VALUES (?)'); $statement->execute([bin2hex($sample)]);
        if ($test->query('SELECT value FROM probe')->fetchColumn()!==bin2hex($sample)) throw new RuntimeException('write');
        $statement=null; $test=null;
        $file=dataDir().'/app.sqlite';
        if (!is_file($file) || !is_writable($file)) throw new RuntimeException('database');
        $database=new PDO('sqlite:'.$file,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $database->exec('PRAGMA busy_timeout=2000; BEGIN IMMEDIATE; ROLLBACK; PRAGMA query_only=ON');
        $database->query('SELECT id FROM users LIMIT 0');
        $database->query('SELECT key FROM settings LIMIT 0');
        $database->query('SELECT id FROM projects LIMIT 0');
        $ok=extension_loaded('mbstring') && extension_loaded('pdo_mysql');
    } catch (Throwable $e) {
        // Public diagnostics disclose only the result, never configuration or exceptions.
        $ok=false;
    } finally {
        if (is_string($temporary)) {
            unset($statement,$test);
            if (is_file($temporary)) unlink($temporary);
        }
    }
    jsonOut(['session'=>true,'server'=>$ok,'durationMs'=>round((hrtime(true)-$started)/1e6,1)]);
} catch (Throwable $e) {
    jsonOut(['error'=>'unavailable'],503);
}
