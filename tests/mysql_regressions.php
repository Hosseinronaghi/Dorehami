<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$dsn=(string)getenv('OPG_TEST_DSN');
if(!preg_match('/(?:^|;)dbname=(opg_test_[a-zA-Z0-9_]+)(?:;|$)/',$dsn))throw new RuntimeException('Use an EMPTY disposable database named opg_test_*.');
$GLOBALS['test_pdo']=new PDO($dsn,(string)getenv('OPG_TEST_USER'),(string)getenv('OPG_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
function db():PDO{return $GLOBALS['test_pdo'];}
require_once dirname(__DIR__).'/config/config.php';
require_once dirname(__DIR__).'/includes/helpers.php';
require_once dirname(__DIR__).'/includes/security.php';
require_once dirname(__DIR__).'/includes/auth.php';
require_once dirname(__DIR__).'/games/config.php';
spl_autoload_register(static function($class){foreach(['classes','games/modules'] as $dir){$file=dirname(__DIR__).'/'.$dir.'/'.$class.'.php';if(is_file($file)){require_once $file;return;}}});
function verify(bool $value,string $message):void {if(!$value)throw new RuntimeException('FAIL '.$message);echo 'PASS '.$message.PHP_EOL;}
function denied(callable $action,string $message):void {try{$action();}catch(RuntimeException){verify(true,$message);return;}verify(false,$message);}
if(($argv[1]??'')==='--judge-worker'){
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    echo json_encode((new GameEngine())->moderate((int)$input['room'],1,'adjust_score',$input['payload']),JSON_THROW_ON_ERROR);exit;
}
if(db()->query('SHOW TABLES')->fetch())throw new RuntimeException('Database must be empty; existing tables are never removed.');
$_SERVER['REMOTE_ADDR']='127.0.0.1';$_SERVER['HTTP_USER_AGENT']='OPG regression';$_SESSION=[];
$tmp=sys_get_temp_dir().'/opg-tests-'.bin2hex(random_bytes(8));mkdir($tmp,0700);define('OPG_LIVE_ROOT',$tmp);
SqlScript::run(db(),dirname(__DIR__).'/sql/install.sql');
$initial=(int)db()->query('SELECT COUNT(*) FROM game_contents')->fetchColumn();
verify((int)db()->query("SELECT COUNT(*) FROM game_contents WHERE game_slug='dowr'")->fetchColumn()>=1100,'fresh install contains complete Dowr bank');
db()->exec("UPDATE game_contents SET body='admin-edited' WHERE game_slug='pantomime' AND title='باز کردن چتر'");
$migration=require dirname(__DIR__).'/update/migrate.php';
$migration(db(),'3.2.1','3.3.0-rc2');$migration(db(),'3.3.0-rc2','3.3.0-rc2');
verify((int)db()->query('SELECT COUNT(*) FROM game_contents')->fetchColumn()===$initial,'two migrations keep exact content count');
verify(db()->query("SELECT body FROM game_contents WHERE game_slug='pantomime' AND title='باز کردن چتر'")->fetchColumn()==='admin-edited','administrator content is preserved');
$snapshots=glob($tmp.'/storage/backups/database-before-*.sql');
verify(count($snapshots)===2&&str_ends_with(file_get_contents($snapshots[0]),"-- SNAPSHOT COMPLETE\n"),'completed database snapshots persist outside staging');
foreach([1,2,3] as $id)db()->prepare('INSERT INTO users(id,display_name,username,created_at,updated_at) VALUES(?,?,?,NOW(),NOW())')->execute([$id,'بازیکن '.$id,'test_'.$id]);
$rooms=new RoomService();
$room=$rooms->create(1,'truth_dare',['room_name'=>'اتاق آزمایش','max_players'=>6,'allow_spectators'=>1,'settings'=>['content_mode'=>'custom','custom_truths'=>'خوبی؟','custom_dares'=>'بخند']]);
$rooms->join($room,2);$rooms->join($room,3);
foreach([1,2,3] as $id)$rooms->setReady($room,$id,true);
$engine=new GameEngine();$engine->start($room,1);$game=$engine->state($room,1,false);
$context=['_session_id'=>$game['session_id'],'_expected_revision'=>$game['revision'],'_request_id'=>'judge-test-00001','target'=>2,'points'=>5];
$engine->moderate($room,1,'adjust_score',$context);
$duplicate=$engine->moderate($room,1,'adjust_score',$context);
verify(!empty($duplicate['duplicate'])&&(int)$duplicate['state']['state']['scores']['2']===5,'duplicate judge request applies points once');
$expectedScore=5;
if(function_exists('proc_open')){
    $game=$engine->state($room,1,false);
    $body=['room'=>$room,'payload'=>['_session_id'=>$game['session_id'],'_expected_revision'=>$game['revision'],'_request_id'=>'concurrent-judge-001','target'=>2,'points'=>1]];
    $workers=[];
    for($i=0;$i<2;$i++){
        $process=proc_open([PHP_BINARY,__FILE__,'--judge-worker'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
        if(!is_resource($process))throw new RuntimeException('Could not launch concurrency worker.');
        fwrite($pipes[0],json_encode($body,JSON_THROW_ON_ERROR));fclose($pipes[0]);$workers[]=[$process,$pipes];
    }
    $duplicates=0;
    foreach($workers as [$process,$pipes]){
        $result=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        verify(proc_close($process)===0,'concurrent worker completed: '.$errors);
        $result=json_decode($result,true,512,JSON_THROW_ON_ERROR);if(!empty($result['duplicate']))$duplicates++;
    }
    $game=$engine->state($room,1,false);$expectedScore=6;
    verify($duplicates===1&&(int)$game['state']['scores']['2']===6,'two simultaneous judge requests apply points once');
}else{echo 'SKIP two-process concurrency: proc_open disabled.'.PHP_EOL;}
$game=$engine->state($room,1,false);
$spin=['_session_id'=>$game['session_id'],'_expected_revision'=>$game['revision'],'_request_id'=>'spin-test-000001','type'=>'truth'];
$engine->act($room,1,'spin',$spin);
verify(!empty($engine->act($room,1,'spin',$spin)['duplicate']),'retry is deduplicated before phase check');
$spin['_request_id']='spin-test-000002';denied(fn()=>$engine->act($room,1,'spin',$spin),'different stale request cannot consume another turn');
$game=$engine->state($room,1,false);$early=['_session_id'=>$game['session_id'],'_expected_revision'=>$game['revision'],'_request_id'=>'early-timeout-01'];
denied(fn()=>$engine->act($room,1,'timeout',$early),'timeout cannot advance a future deadline');
$state=$game['state'];$state['deadline']=time()-1;
db()->prepare('UPDATE game_sessions SET state_json=?,revision=revision+1 WHERE id=?')->execute([json_encode_db($state),$game['session_id']]);
$engine->advanceExpired($room);$after=$engine->state($room,1,false);$engine->advanceExpired($room);$again=$engine->state($room,1,false);
verify($after['revision']===$again['revision'],'repeated automatic timeout advances once');
$rooms->kick($room,1,2);denied(fn()=>$rooms->join($room,2,'',false,true),'kicked member cannot rejoin with invite');
$rooms->leave($room,1);$rooms->join($room,1);
$members=$rooms->members($room);
verify(count(array_filter($members,fn($member)=>$member['room_role']==='host'))===1,'returning original host does not restore obsolete authority');
echo 'MySQL regression suite passed. Fixture database and snapshots retained for inspection.'.PHP_EOL;
if($restoreDsn=(string)getenv('OPG_TEST_RESTORE_DSN')){
    if(!preg_match('/(?:^|;)dbname=(opg_test_[a-zA-Z0-9_]+)(?:;|$)/',$restoreDsn))throw new RuntimeException('Restore database must be named opg_test_*.');
    $restore=new PDO($restoreDsn,(string)getenv('OPG_TEST_USER'),(string)getenv('OPG_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
    if($restore->query('SHOW TABLES')->fetch())throw new RuntimeException('Restore database must be empty.');
    $latest=DatabaseSnapshot::create(db(),$tmp.'/storage/backups');
    SqlScript::run($restore,$tmp.'/storage/backups/'.$latest);
    verify((int)$restore->query('SELECT COUNT(*) FROM game_contents')->fetchColumn()===$initial,'snapshot restores content count');
    verify((int)$restore->query('SELECT score FROM game_session_players WHERE user_id=2 LIMIT 1')->fetchColumn()===$expectedScore,'snapshot restores numeric score without coercion');
}else{echo 'SKIP snapshot restore: OPG_TEST_RESTORE_DSN not provided.'.PHP_EOL;}
