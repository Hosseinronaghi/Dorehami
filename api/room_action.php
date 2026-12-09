<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$user=require_login();verify_csrf();$data=[];$roomId=0;$action='';
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
try{$data=input_json();$roomId=(int)($data['room_id']??0);$action=(string)($data['action']??'');
 if(!throttle('room_action',45,30,(int)$user['id']))json_response(['ok'=>false,'message'=>'عملیات‌ها را کمی آهسته‌تر انجام دهید.','request_id'=>request_id()],429);
 $rooms=new RoomService();
 switch($action){
  case 'team':$rooms->setTeam($roomId,(int)$user['id'],isset($data['team'])?(string)$data['team']:null);break;
  case 'teams':$rooms->updateTeams($roomId,(int)$user['id'],is_array($data['team_names']??null)?$data['team_names']:[]);break;
  case 'ready':$rooms->setReady($roomId,(int)$user['id'],!empty($data['ready']));break;
  case 'warn_ready':$rooms->warnUnready($roomId,(int)$user['id'],(int)($data['target']??0));break;
  case 'leave':$rooms->leave($roomId,(int)$user['id']);break;
  case 'close_room':$rooms->closeRoom($roomId,(int)$user['id']);break;
  case 'restart_room':$rooms->restartRoom($roomId,(int)$user['id']);break;
  case 'lock':$rooms->setLock($roomId,(int)$user['id'],!empty($data['locked']));break;
  case 'role':$rooms->updateMemberRole($roomId,(int)$user['id'],(int)($data['target']??0),(string)($data['role']??'player'));break;
  case 'kick':$rooms->kick($roomId,(int)$user['id'],(int)($data['target']??0));break;
  case 'next_host':$rooms->setNextHost($roomId,(int)$user['id'],(int)($data['target']??0));break;
  case 'request_player':$rooms->requestPlayerRole($roomId,(int)$user['id']);break;
  case 'role_request':$rooms->respondRoleRequest($roomId,(int)$user['id'],(int)($data['request_id']??0),!empty($data['accept']));break;
  case 'settings':$rooms->updateSettings($roomId,(int)$user['id'],is_array($data['settings']??null)?$data['settings']:[]);break;
  case 'pause':(new GameEngine())->pause($roomId,(int)$user['id'],true);break;
  case 'resume':(new GameEngine())->pause($roomId,(int)$user['id'],false);break;
  case 'start':$engine=new GameEngine();$session=$engine->start($roomId,(int)$user['id']);$game=$engine->state($roomId,(int)$user['id'],false);json_response(['ok'=>true,'message'=>'بازی با موفقیت شروع شد.','session_id'=>$session,'game'=>$game]);
  default:throw new RuntimeException('عملیات نامعتبر است.');
 }
 json_response(['ok'=>true,'message'=>'انجام شد.']);
}catch(Throwable $e){app_log($e,'room_action');json_response(['ok'=>false,'message'=>public_error($e),'request_id'=>request_id()],400);}
