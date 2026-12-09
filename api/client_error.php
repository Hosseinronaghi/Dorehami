<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/bootstrap.php';
$user=require_login();verify_csrf();if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
try{
    if(!throttle('client_error',30,300,(int)$user['id']))json_response(['ok'=>true,'stored'=>false,'throttled'=>true,'request_id'=>request_id()]);
    if (!empty($_SERVER['CONTENT_LENGTH']) && (int)$_SERVER['CONTENT_LENGTH'] > 12000) json_response(['ok'=>false,'message'=>'حجم خطا بیش از حد است.'],413);
    $d=input_json();
    $stored=debug_client_event($d,(int)$user['id']);
    json_response(['ok'=>true,'stored'=>$stored,'request_id'=>request_id()]);
}catch(Throwable $e){app_log($e,'client_error_endpoint');json_response(['ok'=>true,'stored'=>false,'request_id'=>request_id()]);}
