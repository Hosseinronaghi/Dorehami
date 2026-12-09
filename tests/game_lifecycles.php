<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$dsn=(string)getenv('OPG_TEST_DSN');
if(!preg_match('/dbname=opg_test_[a-zA-Z0-9_]+(?:;|$)/',$dsn))throw new RuntimeException('Disposable opg_test_* database required.');
$GLOBALS['pdo']=new PDO($dsn,(string)getenv('OPG_TEST_USER'),(string)getenv('OPG_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
function db():PDO{return $GLOBALS['pdo'];}
require dirname(__DIR__).'/config/config.php';
require dirname(__DIR__).'/includes/helpers.php';
require dirname(__DIR__).'/includes/security.php';
require dirname(__DIR__).'/includes/auth.php';
require dirname(__DIR__).'/games/config.php';
spl_autoload_register(static function($c){foreach(['classes','games/modules'] as $d){$f=dirname(__DIR__).'/'.$d.'/'.$c.'.php';if(is_file($f)){require_once $f;return;}}});
db()->exec("SET time_zone='+03:30'");
function verify_game(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
if(db()->query('SHOW TABLES')->fetch())throw new RuntimeException('Empty test database required.');
SqlScript::run(db(),dirname(__DIR__).'/sql/install.sql');
$_SERVER['REMOTE_ADDR']='127.0.0.1';$_SERVER['HTTP_USER_AGENT']='OPG lifecycle regression';$_SESSION=[];
foreach(range(1,8) as $id)db()->prepare('INSERT INTO users(id,username,display_name,status,created_at,updated_at) VALUES(?,?,?,"active",NOW(),NOW())')->execute([$id,'test_'.$id,'بازیکن '.$id]);
$rooms=new RoomService();$engine=new GameEngine();$seq=0;
function raw_game(int $room):array{$q=db()->prepare('SELECT id,state_json FROM game_sessions WHERE room_id=? ORDER BY id DESC LIMIT 1');$q->execute([$room]);return json_decode_array($q->fetch()['state_json']);}
function do_action(int $room,string $action,array $payload=[],int $actor=1):array{
    global $engine,$seq;
    $g=$engine->state($room,$actor,false);
    return $engine->act($room,$actor,$action,array_merge($payload,['_session_id'=>$g['session_id'],'_expected_revision'=>$g['revision'],'_action_scope'=>$g['action_scope'],'_request_id'=>'lifecycle-'.(++$seq).'-intent']));
}
foreach(array_keys(game_catalog()) as $slug){
    $settings=['rounds_count'=>1,'content_mode'=>'custom','custom_words'=>'درخت، خانه، آسمان، دریا','custom_truths'=>'یک خاطره بگو','custom_dares'=>'لبخند بزن','topic_mode'=>'custom','custom_word'=>'درخت','difficulty'=>'mixed','narrator_mode'=>'human','vote_mode'=>'automatic'];
    $room=$rooms->create(1,$slug,['room_name'=>'آزمایش '.$slug,'max_players'=>8,'allow_spectators'=>1,'settings'=>$settings]);
    foreach(range(2,6) as $id)$rooms->join($room,$id);
    $rooms->join($room,7,'',true);foreach(range(1,6) as $id)$rooms->setReady($room,$id,true);
    $session=$engine->start($room,1);
    $visited=[];
    for($step=0;$step<240;$step++){
        $s=raw_game($room);$phase=$s['phase'];$visited[$phase]=true;
        if($phase==='finished')break;
        if($slug==='name_family'){
            if($phase==='playing'){
                foreach(range(1,6) as $id)do_action($room,'submit',['answers'=>array_fill_keys($s['categories'],$s['letter'].'آزمایش')],$id);
                do_action($room,'finish_round');
            }elseif($phase==='review')do_action($room,'next_round');else do_action($room,'start_round');
        }elseif($slug==='spy'){
            if($phase==='between')do_action($room,'start_round');
            elseif($phase==='roles'){
                verify_game(($engine->state($room,7,false)['state']['private_word']??'')==='','Spy spectator word hidden');
                do_action($room,'start_discussion');
            }elseif($phase==='discussion')do_action($room,'spy_guess',['guess'=>$s['word']],(int)$s['spies'][0]);
            elseif($phase==='result')do_action($room,'next_round');else throw new RuntimeException('Unexpected Spy phase');
        }elseif($slug==='dowr'){
            if(in_array($phase,['between','result'],true))do_action($room,'start_turn');
            else do_action($room,'correct',['turn_no'=>$s['turn_no']],(int)$s['performer']);
        }elseif(in_array($slug,['pantomime','lip_reading'],true)){
            if(in_array($phase,['between','result'],true))do_action($room,'start_turn');
            else do_action($room,'guess',['guess'=>$s[$slug==='pantomime'?'word':'phrase']],(int)$s['performer']===2?3:2);
        }elseif($slug==='truth_dare'){
            if(in_array($phase,['ready','result'],true))do_action($room,'spin',['type'=>'truth']);else do_action($room,'complete',[],(int)$s['current_player']);
        }elseif($slug==='twenty_questions'){
            $chooser=(int)$s['chooser'];$guesser=$chooser===2?3:2;
            if($phase==='setup')do_action($room,'set_word',['secret'=>'درخت'],$chooser);
            elseif($phase==='questions'){
                verify_game(!isset($engine->state($room,$guesser,false)['state']['secret']),'TwentyQuestions secret hidden');
                do_action($room,'ask',['question'=>'زنده است؟'],$guesser);$s=raw_game($room);
                do_action($room,'answer',['qid'=>$s['pending_question']['qid'],'answer'=>'yes'],$chooser);
                do_action($room,'guess',['guess'=>'درخت'],$guesser);
            }else do_action($room,'next_round');
        }elseif($slug==='quiz'){
            if(in_array($phase,['between','result'],true))do_action($room,'start_question');
            else{
                // All players answer from the exact SAME revision, as on six concurrent phones.
                $g=$engine->state($room,1,false);
                foreach(range(1,6) as $id)$engine->act($room,$id,'answer',['option'=>$s['correct'],'_session_id'=>$session,'_expected_revision'=>$g['revision'],'_action_scope'=>$g['action_scope'],'_request_id'=>'quiz-'.$step.'-player-'.$id]);
                do_action($room,'reveal');
            }
        }elseif($slug==='complete_sentence'){
            if(in_array($phase,['between','result'],true))do_action($room,'start_round');
            elseif($phase==='writing'){
                foreach(range(1,6) as $id)do_action($room,'submit',['text'=>'پاسخ آزمایشی '.$id],$id);
                do_action($room,'start_vote');
            }else{
                foreach(range(1,6) as $id){$token='';foreach($s['vote_tokens'] as $t=>$owner)if((int)$owner!==$id){$token=$t;break;}do_action($room,'vote',['token'=>$token],$id);}
                do_action($room,'resolve');
            }
        }elseif($slug==='mafia'){
            if(in_array($phase,['roles','night_result','day','day_result'],true))do_action($room,'advance');
            elseif($phase==='night'){
                $v=$engine->state($room,7,false)['state'];verify_game(!isset($v['roles'],$v['night_actions'],$v['investigations']),'Mafia spectator secrets hidden');
                do_action($room,'resolve_night');
            }elseif($phase==='day_vote'){
                $target=0;foreach($s['alive'] as $id)if($s['roles'][(string)$id]==='mafia'){$target=(int)$id;break;}
                foreach($s['alive'] as $id)if((int)$id!==$target)do_action($room,'day_vote',['target'=>$target],(int)$id);
                do_action($room,'resolve_day');
            }else throw new RuntimeException('Unexpected Mafia phase '.$phase);
        }else{
            if(in_array($phase,['between','result'],true))do_action($room,'start_round');
            else{verify_game(!isset($engine->state($room,7,false)['state']['answer']),'Media answer hidden');do_action($room,'guess',['guess'=>$s['accepted'][0]],2);}
        }
    }
    $s=raw_game($room);verify_game($s['phase']==='finished',$slug.' reaches natural finish');
    $q=db()->prepare('SELECT COUNT(*) FROM game_records WHERE session_id=?');$q->execute([$session]);verify_game((int)$q->fetchColumn()===6,$slug.' records all six players');
    verify_game(count($s['history']??[])>0,$slug.' preserves history');
    $rejected=false;try{do_action($room,'finish_game');}catch(RuntimeException){$rejected=true;}verify_game($rejected,$slug.' rejects post-finish actions');
}
