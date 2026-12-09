<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$user=require_login();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
try{
    $roomId=(int)($_GET['room_id']??0);
    if(!poll_throttle('game_state',90,60,(int)$user['id']))json_response(['ok'=>false,'message'=>'تعداد درخواست‌ها بیش از حد است.','request_id'=>request_id()],429);
    json_response(['ok'=>true,'game'=>(new GameEngine())->state($roomId,(int)$user['id'])]);
}catch(Throwable $e){app_log($e,'game_state');json_response(['ok'=>false,'message'=>public_error($e),'request_id'=>request_id()],400);}
