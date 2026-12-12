<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/academy-leads.php';
secureHeaders();
try {
    if ($_SERVER['REQUEST_METHOD']!=='POST') fail(405,'POST');
    $body=file_get_contents('php://input',false,null,0,2049);
    if (strlen($body)>2048) fail(413,'Size');
    $version=verifyCrmRead($body,$_SERVER['HTTP_X_ACADEMY_TIME']??'',$_SERVER['HTTP_X_ACADEMY_NONCE']??'',$_SERVER['HTTP_X_ACADEMY_SIGNATURE']??'');
    rateLimit('academy.crm',180,60);
    $filters=json_decode($body,true,4,JSON_THROW_ON_ERROR);
    if(!is_array($filters)) fail(422,'Filter');
    jsonOut(academyCrmRead($filters,$version));
} catch (ApiError $e) { jsonOut(['error'=>'Request rejected'],$e->status); }
catch(Throwable) { jsonOut(['error'=>'Unavailable'],503); }
