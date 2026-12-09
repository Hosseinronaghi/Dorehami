<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$user=require_login();$chat=new ChatService();$social=new SocialService();
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
try{
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();$d=input_json();$action=(string)($d['action']??'send');$target=(int)($d['receiver']??$d['target']??0);
        if(!throttle('private_chat_action',30,60,(int)$user['id']))json_response(['ok'=>false,'message'=>'عملیات‌ها را کمی آهسته‌تر انجام دهید.'],429);
        if($action==='block'){$social->block((int)$user['id'],$target);json_response(['ok'=>true,'blocked'=>true]);}
        if($action==='unblock'){$social->unblock((int)$user['id'],$target);json_response(['ok'=>true,'blocked'=>false,'friendship_ended'=>true]);}
        $id=$chat->sendPrivate((int)$user['id'],$target,(string)($d['message']??''));json_response(['ok'=>true,'id'=>$id]);
    }
    $other=(int)($_GET['user']??0);$after=(int)($_GET['after']??0);
    if($other<1||!poll_throttle('private_chat_poll',90,60,(int)$user['id']))json_response(['ok'=>false,'message'=>'درخواست نامعتبر یا بیش از حد است.'],429);
    $stmt=db()->prepare('SELECT 1 FROM user_blocks WHERE blocker_user_id=? AND blocked_user_id=? LIMIT 1');$stmt->execute([(int)$user['id'],$other]);$blockedByMe=(bool)$stmt->fetchColumn();
    $stmt=db()->prepare('SELECT 1 FROM user_blocks WHERE blocker_user_id=? AND blocked_user_id=? LIMIT 1');$stmt->execute([$other,(int)$user['id']]);$blockedMe=(bool)$stmt->fetchColumn();
    $messages=($blockedByMe||$blockedMe)?[]:$chat->conversation((int)$user['id'],$other,$after);
    json_response(['ok'=>true,'messages'=>$messages,'blocked_by_me'=>$blockedByMe,'blocked_me'=>$blockedMe]);
}catch(Throwable $e){json_response(['ok'=>false,'message'=>public_error($e)],400);}
