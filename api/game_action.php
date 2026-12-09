<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$user=require_login();verify_csrf();$data=[];
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
try{$data=input_json();
    if(!throttle('game_action',45,30,(int)$user['id']))json_response(['ok'=>false,'message'=>'عملیات‌ها را کمی آهسته‌تر انجام دهید.','request_id'=>request_id()],429);
    $result=(new GameEngine())->act((int)($data['room_id']??0),(int)$user['id'],(string)($data['action']??''),array_merge(is_array($data['payload']??null)?$data['payload']:[],['_request_id'=>(string)($data['request_id']??request_id())]));json_response($result);
}catch(Throwable $e){app_log($e,'game_action room='.(int)($data['room_id']??0).' user='.(int)$user['id'].' action='.(string)($data['action']??''));json_response(['ok'=>false,'message'=>public_error($e),'request_id'=>request_id()],400);}
