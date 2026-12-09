<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/includes/helpers.php';
require dirname(__DIR__).'/games/modules/GameModuleInterface.php';
require dirname(__DIR__).'/games/modules/AbstractGameModule.php';
require dirname(__DIR__).'/games/modules/SpyGame.php';
require dirname(__DIR__).'/classes/GameActionGuard.php';
function test_security(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
$state=['phase'=>'discussion','scores'=>['1'=>0,'2'=>0],'spies'=>[1],'word'=>'محرمانه','votes'=>[]];
foreach([3,4] as $uid){$v=(new SpyGame())->view($state,[],[],['id'=>$uid,'room_role'=>$uid===3?'spectator':'judge']);test_security(($v['private_word']??'')===''&&!isset($v['word'],$v['spies']),'Spy word hidden from nonparticipant '.$uid);}
$secret='sk-proj-'.str_repeat('a',32);
test_security(!str_contains(redact_diagnostic('error Bearer '.$secret),$secret),'diagnostic secret redacted');
foreach(['../config/local.php','https://example.org/x.mp3','assets/content/audio/a.php','assets/content/images/../a.svg','assets/content/images/a.svg?x=1'] as $path){$bad=false;try{validate_content_data(['media_path'=>$path]);}catch(RuntimeException){$bad=true;}test_security($bad,'reject unsafe media path');}
test_security(validate_content_data(['media_path'=>'assets/content/audio/123abc.mp3'])['media_path']==='assets/content/audio/123abc.mp3','accept designated local media');
$s=['id'=>1,'revision'=>3];$state=['phase'=>'question','round_no'=>1];$scope=GameActionGuard::scope($s,$state);
GameActionGuard::validate($s,$state,['_session_id'=>1,'_expected_revision'=>2,'_action_scope'=>$scope],'answer');
test_security(true,'same-question concurrent answers accepted');
$bad=false;try{GameActionGuard::validate($s,['phase'=>'question','round_no'=>2],['_session_id'=>1,'_expected_revision'=>2,'_action_scope'=>$scope],'answer');}catch(RuntimeException){$bad=true;}
test_security($bad,'previous-question answer rejected');
$file=tempnam(sys_get_temp_dir(),'opg-log-');append_bounded_log($file,str_repeat('x',200),100);test_security(filesize($file)===0,'log append cannot exceed its hard cap');unlink($file);

require dirname(__DIR__).'/classes/ContentService.php';
$players=[['user_id'=>1,'room_role'=>'host','is_connected'=>1],['user_id'=>2,'room_role'=>'player','is_connected'=>1],['user_id'=>3,'room_role'=>'player','is_connected'=>1]];
$spy=new SpyGame();$room=['host_user_id'=>1];$content=new ContentService();
for($i=0;$i<20;$i++){
    $s=$spy->start($room,$players,['topic_mode'=>'custom','custom_word'=>'درخت','rounds_count'=>5],$content);
    $s=$spy->action('start_round',[],$s,$room,$players,['id'=>1,'room_role'=>'host'],$content)['state'];
    test_security(!in_array(1,$s['spies'],true)&&$s['max_rounds']===1,'custom-word author never becomes spy; known word not reused');
}
