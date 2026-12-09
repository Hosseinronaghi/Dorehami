<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/includes/helpers.php';
require_once dirname(__DIR__).'/games/config.php';
spl_autoload_register(static function($class){foreach(['classes','games/modules'] as $dir){$file=dirname(__DIR__).'/'.$dir.'/'.$class.'.php';if(is_file($file)){require_once $file;return;}}});
$checks=0;
function check(bool $value,string $name):void {global $checks;if(!$value)throw new RuntimeException('FAIL: '.$name);$checks++;echo 'PASS: '.$name.PHP_EOL;}
function rejects(callable $run,string $name):void {try{$run();}catch(RuntimeException){check(true,$name);return;}check(false,$name);}

$sql="-- first\nINSERT INTO t VALUES('a; b', 'x'';y'); /* ; */ INSERT INTO t VALUES(\"hello;world\"); # comment\nSELECT `a;b` FROM t;";
check(count(SqlScript::statements($sql))===3,'SQL quoted semicolons and comments');
rejects(fn()=>SqlScript::statements("SELECT 'unfinished"),'reject incomplete SQL');
foreach(['core'=>2,'dowr'=>11] as $name=>$expected){
 $file=dirname(__DIR__).'/sql/content_pack_'.$name.'_3_0_0.sql';
 check(count(SqlScript::statements(file_get_contents($file)))===$expected,$name.' executes every content statement');
}
$session=['id'=>7,'revision'=>4];$context=['_session_id'=>7,'_expected_revision'=>4];
GameActionGuard::validate($session,['deadline'=>time()-1],$context,'timeout');check(true,'expired timeout accepted');
rejects(fn()=>GameActionGuard::validate($session,['deadline'=>time()+10],$context,'timeout'),'early timeout rejected');
rejects(fn()=>GameActionGuard::validate($session,['deadline'=>0],$context,'timeout'),'zero deadline rejected');
rejects(fn()=>GameActionGuard::validate($session,[],['_session_id'=>7,'_expected_revision'=>3],'spin'),'stale revision rejected');
rejects(fn()=>GameActionGuard::validate($session,[],['_session_id'=>6,'_expected_revision'=>4],'spin'),'old session rejected');
$voting=['phase'=>'voting','round_no'=>1];$scope=GameActionGuard::scope($session,$voting);
GameActionGuard::validate($session,$voting,['_session_id'=>7,'_expected_revision'=>3,'_action_scope'=>$scope],'vote');
check(true,'independent votes in same phase may arrive concurrently');
rejects(fn()=>GameActionGuard::validate($session,['phase'=>'result','round_no'=>1],['_session_id'=>7,'_expected_revision'=>3,'_action_scope'=>$scope],'vote'),'old voting scope cannot affect result');

$content=new ContentService();$room=['id'=>1,'host_user_id'=>1];
$players=[];foreach(range(1,4) as $id)$players[]=['user_id'=>$id,'room_role'=>$id===1?'host':'player','is_connected'=>1,'team_id'=>$id<=2?'team_1':'team_2'];
$host=['id'=>1,'room_role'=>'host'];
$twenty=new TwentyQuestionsGame();$state=$twenty->start($room,$players,[],$content);
$state=$twenty->action('set_word',['secret'=>'درخت'],$state,$room,$players,$host,$content)['state'];
$state=$twenty->action('ask',['question'=>'زنده است؟'],$state,$room,$players,['id'=>2],$content)['state'];
$qid=$state['pending_question']['qid'];
$state=$twenty->action('ask',['question'=>'بزرگ است؟'],$state,$room,$players,['id'=>3],$content)['state'];
$state=$twenty->action('answer',['qid'=>$qid,'answer'=>'yes'],$state,$room,$players,$host,$content)['state'];
check(count($state['questions'])===1,'first answer advances exactly one question');
rejects(fn()=>$twenty->action('answer',['qid'=>$qid,'answer'=>'no'],$state,$room,$players,$host,$content),'old question answer cannot consume queued question');

$spy=new SpyGame();$state=['phase'=>'voting','votes'=>[],'scores'=>['1'=>0,'2'=>0,'3'=>0,'4'=>0],'spies'=>[2],'game_master'=>1,'round_no'=>1,'word'=>'پارک','history'=>[]];
$state=$spy->action('resolve_vote',[],$state,$room,$players,$host,$content)['state'];
check($state['winner']==='none'&&array_sum($state['scores'])===0,'no votes gives no winner or points');

$truth=new TruthDareGame();$state=$truth->start($room,$players,['content_mode'=>'custom','custom_truths'=>'حالت چطور است؟','custom_dares'=>'بخند'],$content);
$state=$truth->action('spin',['type'=>'truth'],$state,$room,$players,$host,$content)['state'];
rejects(fn()=>$truth->action('spin',[],$state,$room,$players,$host,$content),'second spin cannot burn another turn');

$dowr=new DowrGame();$settings=['mode'=>'team','content_mode'=>'custom','custom_words'=>'یک، دو، سه، چهار','rounds_count'=>1,'turn_time'=>90];
$state=$dowr->start($room,$players,$settings,$content);
$state=$dowr->action('start_turn',[],$state,$room,$players,$host,$content)['state'];
check($state['turn_no']===1,'first Dowr turn');
rejects(fn()=>$dowr->action('pass',['turn_no'=>0],$state,$room,$players,$host,$content),'stale Dowr turn rejected');
$missing=$players;$missing[3]['is_connected']=0;
$state=$dowr->action('pass',['turn_no'=>1],$state,$room,$missing,$host,$content)['state'];
check(($state['waiting_team']??'')==='team_2'&&$state['phase']==='result','completed turn saved while next team absent');
$state=$dowr->action('start_turn',['skip_absent'=>true],$state,$room,$missing,$host,$content)['state'];
check($state['turn_no']===3&&$state['phase']==='playing','host can skip missing team and continue');
$dowr->afterDeparture($state,1);
check($state['phase']==='result'&&$state['team_times']['team_1']===180,'departure charges full active turn time');

$normalized=normalize_game_room_settings('guess_movie',['clue_types'=>['emoji','invalid']],6);
check(!str_contains((string)$normalized['clue_types'],'Array')&&!str_contains((string)$normalized['clue_types'],'invalid'),'multicheck normalized without Array corruption');
rejects(fn()=>normalize_game_room_settings('guess_movie',['round_time'=>['invalid']],6),'array payload rejected for scalar setting');
echo $checks.' runtime regression checks passed.'.PHP_EOL;
