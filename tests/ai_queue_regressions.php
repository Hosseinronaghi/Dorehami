<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require (getenv('OPG_HTTP_ROOT')?:dirname(__DIR__)).'/includes/bootstrap.php';
if(!str_starts_with((string)db()->query('SELECT DATABASE()')->fetchColumn(),'opg_test_'))throw new RuntimeException('Disposable opg_test_* database required.');
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
function qc(bool $ok,string $m):void{if(!$ok)throw new RuntimeException('FAIL '.$m);echo 'PASS '.$m.PHP_EOL;}
$roomSvc=new RoomService();$engine=new GameEngine();
$room=$roomSvc->create(1,'name_family',['room_name'=>'صف داوری','max_players'=>6,'settings'=>['rounds_count'=>3,'word_validation_mode'=>'ai_assist']]);
foreach([2,3] as $id)$roomSvc->join($room,$id);foreach([1,2,3] as $id)$roomSvc->setReady($room,$id,true);
$engine->start($room,1);save_setting('ai_enabled','1');save_setting('ai_word_validation_enabled','1');save_setting('ai_judging_queue_enabled','1');
$seq=0;
function qa(string $action,array $payload=[],int $actor=1):array{global $engine,$room,$seq;$g=$engine->state($room,$actor,false);return $engine->act($room,$actor,$action,array_merge($payload,['_session_id'=>$g['session_id'],'_expected_revision'=>$g['revision'],'_action_scope'=>$g['action_scope'],'_request_id'=>'queue-request-'.(++$seq)]));}
function round_finish():array{global $engine,$room;$g=$engine->state($room,1,false);$s=$g['state'];foreach([1,2,3] as $id)qa('submit',['answers'=>array_fill_keys($s['categories'],$s['letter'].'نام')],$id);$start=microtime(true);$d=qa('finish_round');qc(microtime(true)-$start<1,'game action does not wait for AI');return $d['state'];}
$g=round_finish();qc(!empty($g['state']['validation_pending']),'review job queued');
$jobId=$g['state']['validation_job_id'];$q=db()->prepare('SELECT payload_json FROM ai_jobs WHERE id=?');$q->execute([$jobId]);$encoded=$q->fetchColumn();qc(str_starts_with($encoded,'enc:')&&!str_contains($encoded,'submissions'),'AI answers encrypted at rest');
$before=$g['state']['scores'];$result=AIJudgingQueue::process();qc($result['done']===1,'queued validation applies once with local fallback when providers unavailable');
qc($engine->state($room,1,false)['state']['scores']===$before,'fallback does not duplicate provisional points');
qc(db()->query('SELECT payload_json FROM ai_jobs WHERE id='.(int)$jobId)->fetchColumn()==='{}','processed answers erased');
qc(AIJudgingQueue::process()['done']===0,'second worker cannot reapply job');
qa('next_round');qa('start_round');$g=round_finish();$expected=$g['state']['scores'];$expected['2']+=5;
$engine->moderate($room,1,'adjust_score',['target'=>2,'points'=>5,'_session_id'=>$g['session_id'],'_expected_revision'=>$g['revision'],'_request_id'=>'human-override-queue']);
qc(AIJudgingQueue::process()['discarded']===1,'human correction invalidates pending AI result');qc($engine->state($room,1,false)['state']['scores']===$expected,'human score preserved after queued processing');
$roomSvc->leaveIfStale($room,3);qc($roomSvc->member($room,3)!==null,'stale cleanup rechecks fresh heartbeat');
db()->prepare('UPDATE room_members SET last_seen_at=DATE_SUB(NOW(),INTERVAL 6 MINUTE) WHERE room_id=? AND user_id=3')->execute([$room]);$roomSvc->leaveIfStale($room,3);qc($roomSvc->member($room,3)===null,'stale membership released after grace period');
echo 'PASS queue, encryption, fallback, human override and stale-member regression suite'.PHP_EOL;
// Private Mafia chat is scoped to a session and excludes eliminated senders.
$mafiaRoom=$roomSvc->create(1,'mafia',['room_name'=>'تست محرمانگی چت','max_players'=>6,'settings'=>['narrator_mode'=>'human']]);
foreach(range(2,6) as $id)$roomSvc->join($mafiaRoom,$id);foreach(range(1,6) as $id)$roomSvc->setReady($mafiaRoom,$id,true);
$engine->start($mafiaRoom,1);$g=$engine->state($mafiaRoom,1,false);
function ma(string $action,array $payload=[]):void{global $engine,$mafiaRoom,$seq;$g=$engine->state($mafiaRoom,1,false);$engine->act($mafiaRoom,1,$action,array_merge($payload,['_session_id'=>$g['session_id'],'_expected_revision'=>$g['revision'],'_action_scope'=>$g['action_scope'],'_request_id'=>'mafia-chat-'.(++$seq)]));}
ma('advance');$raw=$engine->sessionByRoom($mafiaRoom);$s=json_decode_array($raw['state_json']);$mafia=0;$citizen=0;foreach($s['roles'] as $id=>$role){if($role==='mafia')$mafia=(int)$id;else $citizen=(int)$id;}
$chat=new ChatService();$message=$chat->sendRoom($mafiaRoom,$mafia,'پیام محرمانه آزمایشی');
qc(!in_array($message,array_map('intval',array_column($chat->roomMessages($mafiaRoom,$citizen),'id')),true),'citizen cannot read Mafia night chat');
qc(in_array($message,array_map('intval',array_column($chat->roomMessages($mafiaRoom,$mafia),'id')),true),'current Mafia teammate reads its own session chat');
$s['alive']=array_values(array_filter($s['alive'],fn($id)=>(int)$id!==$mafia));db()->prepare('UPDATE game_sessions SET state_json=? WHERE id=?')->execute([json_encode_db($s),$raw['id']]);
$blocked=false;try{$chat->sendRoom($mafiaRoom,$mafia,'بازیکن حذف‌شده');}catch(RuntimeException){$blocked=true;}qc($blocked,'eliminated Mafia cannot send secret chat');
ma('finish_game');$roomSvc->restartRoom($mafiaRoom,1);foreach(range(1,6) as $id)$roomSvc->setReady($mafiaRoom,$id,true);$engine->start($mafiaRoom,1);$s=json_decode_array($engine->sessionByRoom($mafiaRoom)['state_json']);
foreach($s['roles'] as $id=>$role)if($role==='mafia')$mafia=(int)$id;
qc(!in_array($message,array_map('intval',array_column($chat->roomMessages($mafiaRoom,$mafia),'id')),true),'new session Mafia cannot read previous session secret chat');
