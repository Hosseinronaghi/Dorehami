<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__).'/games/modules/GameModuleInterface.php';
require dirname(__DIR__).'/games/modules/AbstractGameModule.php';
foreach (['MafiaGame','SpyGame','DowrGame'] as $name) require dirname(__DIR__).'/games/modules/'.$name.'.php';
function verifyPrivacy(bool $condition,string $label): void {if(!$condition)throw new RuntimeException('FAIL: '.$label);echo 'PASS: '.$label.PHP_EOL;}
$mafia=['phase'=>'night','roles'=>['1'=>'mafia','2'=>'citizen','3'=>'detective'],'night_actions'=>['mafia_target'=>2,'doctor'=>1], 'investigations'=>['3'=>['night'=>1,'target'=>1,'result'=>'mafia']],'history'=>[['votes'=>['1'=>2],'night'=>1]],'day_votes'=>['1'=>2]];
$game=new MafiaGame();
foreach ([1,2,3,9] as $id) {
    $v=$game->view($mafia,[],[],['id'=>$id]);
    verifyPrivacy(!isset($v['night_actions'],$v['roles'],$v['investigations'],$v['day_votes'])&& !array_key_exists('night_actions',$v),'mafia private state omitted for viewer '.$id);
    verifyPrivacy(!isset($v['history'][0]['votes']),'night vote history hidden from viewer '.$id);
    if($id===3)verifyPrivacy(($v['private_investigations']['night']??0)===1,'detective sees own investigation');
    if($id===2)verifyPrivacy(!isset($v['private_mafia_ids']),'citizen has no mafia teammate list');
}
$spy=['scores'=>['1'=>0,'2'=>0],'phase'=>'roles','spies'=>[1],'word'=>'پرستار','custom_word'=>'پرستار','votes'=>['2'=>1],'tie_candidates'=>[1],'guess'=>'پرستار'];
$spyGame=new SpyGame();
foreach([1,2] as $id){
 $v=$spyGame->view($spy,[],[],['id'=>$id]);
 verifyPrivacy(!isset($v['spies'],$v['word'],$v['votes'],$v['custom_word'],$v['tie_candidates']),'spy server state secret fields omitted for viewer '.$id);
 if($id===1) verifyPrivacy(($v['private_word']??'')==='','spy cannot see secret word');
 if($id===2) verifyPrivacy(($v['private_word']??'')==='پرستار','non-spy sees own secret word');
}
$dowr=['phase'=>'playing','mode'=>'team','word'=>'درخت','word_id'=>39,'guesser'=>2,'performer'=>1,'custom_words'=>['درخت'],'used'=>[39],'turn_schedule'=>[]];
$dowrGame=new DowrGame();
$guess=$dowrGame->view($dowr,[],[],['id'=>2]);
verifyPrivacy(!isset($guess['word'],$guess['word_id']),'Dowr guesser gets no secret word or ID');
$other=$dowrGame->view($dowr,[],[],['id'=>3]);
verifyPrivacy(($other['word']??'')==='درخت','Dowr other non-guesser may see current word');
