<?php
declare(strict_types=1);
$root=getenv('OPG_HTTP_ROOT')?:dirname(__DIR__);require $root.'/includes/bootstrap.php';
if(PHP_SAPI!=='cli'||!str_starts_with((string)db()->query('SELECT DATABASE()')->fetchColumn(),'opg_test_'))throw new RuntimeException('Disposable opg_test_* database and CLI required.');
$p=db();if($p->query('SHOW TABLES')->fetch())throw new RuntimeException('Empty disposable database required.');SqlScript::run($p,$root.'/sql/install.sql');
$hash=password_hash('FixtureOnly-Change123!',PASSWORD_DEFAULT);
for($i=1;$i<=24;$i++)$p->prepare('INSERT INTO users(id,username,display_name,password_hash,status,created_at,updated_at) VALUES(?,?,?,?,"active",NOW(),NOW())')->execute([$i,'fixture_'.$i,'بازیکن '.$i,$hash]);
$room=(new RoomService())->create(1,'quiz',['room_name'=>'اتاق تست ۲۴ نفر','max_players'=>24,'allow_spectators'=>1,'is_public'=>1,'settings'=>['question_time'=>180,'rounds_count'=>10]]);
for($i=2;$i<=24;$i++)(new RoomService())->join($room,$i);
for($i=1;$i<=24;$i++)(new RoomService())->setReady($room,$i,true);
$session=(new GameEngine())->start($room,1);$game=(new GameEngine())->state($room,1,false);
(new GameEngine())->act($room,1,'start_question',['_session_id'=>$session,'_expected_revision'=>$game['revision'],'_action_scope'=>$game['action_scope'],'_request_id'=>'fixture-start-question']);
$rooms=new RoomService();$r=$rooms->find($room);
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
$cookies=[];
for($i=1;$i<=24;$i++){
    session_id('opgtestuser'.str_pad((string)$i,3,'0',STR_PAD_LEFT).'session');session_start();
    $_SESSION=['user_id'=>$i,'auth_version'=>1,'csrf_token'=>'fixture-csrf-'.str_repeat('a',40),'auth_started_at'=>time(),'auth_last_activity'=>time()];session_write_close();$cookies[]='OPGSESSID='.session_id();
}
file_put_contents(getenv('OPG_HTTP_FIXTURE_JSON')?:'/tmp/opg-web-fixture.json',json_encode(['room'=>$room,'session'=>$session,'invite'=>$r['invite_token'],'cookies'=>$cookies,'csrf'=>'fixture-csrf-'.str_repeat('a',40)]));
echo "PASS HTTP fixture: 24 separate users, sessions, room and active quiz\n";
