<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$user=require_login();verify_csrf();$data=[];
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
try{$data=input_json();$id=(new ChatService())->sendRoom((int)($data['room_id']??0),(int)$user['id'],(string)($data['message']??''));json_response(['ok'=>true,'id'=>$id]);}catch(Throwable $e){json_response(['ok'=>false,'message'=>public_error($e)],400);}
