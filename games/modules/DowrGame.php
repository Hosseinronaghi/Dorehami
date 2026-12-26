<?php
declare(strict_types=1);

final class DowrGame extends AbstractGameModule
{
    public function __construct(string $slug = 'dowr') {}

    public function start(array $room,array $players,array $settings,ContentService $content): array
    {
        $ids=$this->playerIds($players);
        $scores=array_fill_keys(array_map('strval',$ids),0);
        $teams=[];
        foreach($players as $p){
            if(!in_array($p['room_role']??'',['host','assistant','player'],true)) continue;
            $teams[(string)(int)$p['user_id']]=(string)($p['team_id']??'');
        }
        $teamIds=array_values(array_unique(array_filter(array_values($teams),static fn($v)=>$v!=='')));
        $mode=(string)($settings['mode']??'individual');
        if($mode==='team'){
            if(count($teamIds)<2) throw new RuntimeException('برای حالت تیمی دور، حداقل دو تیم دونفره لازم است.');
            $composition=[];
            foreach($teamIds as $teamId){
                $members=array_values(array_filter($ids,fn($id)=>(string)($teams[(string)$id]??'')===(string)$teamId));
                $composition[(string)$teamId]=$members;
                if(count($members)!==2){
                    throw new RuntimeException('هر تیم در بازی دور باید دقیقاً ۲ بازیکن داشته باشد. تیم‌های یک‌نفره یا سه‌نفره قابل شروع نیستند.');
                }
            }
            foreach($ids as $id){
                if((string)($teams[(string)$id]??'')==='') throw new RuntimeException('همه بازیکنان باید پیش از شروع دور در یک تیم دونفره قرار بگیرند.');
            }
        }
        $customWords=$this->parseWords((string)($settings['custom_words']??''));
        if(($settings['content_mode']??'bank')==='custom'&&!$customWords)throw new RuntimeException('برای منبع دستی بازی دور، حداقل یک کلمه وارد کنید.');
        $rounds=max(1,(int)($settings['rounds_count']??3));
        $unitCount=max(1,count($ids));
        $turnSchedule=[];
        if($mode==='individual'&&($settings['turn_order']??'ordered')==='random'){
            for($round=0;$round<$rounds;$round++)$turnSchedule=array_merge($turnSchedule,$this->shuffled($ids));
        }
        return [
            'phase'=>'between','mode'=>$mode,'players'=>$ids,'teams'=>$teams,'team_ids'=>$teamIds,
            'turn_order'=>(string)($settings['turn_order']??'ordered'),'turn_time'=>(int)($settings['turn_time']??90),
            'rounds_per_unit'=>$rounds,'players_per_round'=>$unitCount,'turn_no'=>0,'max_turns'=>$rounds*$unitCount,
            'difficulty'=>(string)($settings['difficulty']??'normal'),'category'=>(string)($settings['category']??'all'),
            'content_mode'=>(string)($settings['content_mode']??'bank'),'custom_words'=>$customWords,'turn_schedule'=>$turnSchedule,
            'correct_points'=>max(1,(int)($settings['correct_points']??1)),'pass_penalty'=>max(0,(int)($settings['pass_penalty']??0)),
            'streak_bonus'=>max(0,(int)($settings['streak_bonus']??1)),
            'performer'=>0,'guesser'=>0,'active_team'=>'','word'=>'','word_id'=>0,'deadline'=>0,'countdown_audio'=>true,
            'turn_correct'=>0,'turn_passed'=>0,'streak'=>0,'scores'=>$scores,'team_scores'=>array_fill_keys($teamIds,0),
            'team_times'=>array_fill_keys($teamIds,0),'player_times'=>array_fill_keys(array_map('strval',$ids),0),
            'team_correct'=>array_fill_keys($teamIds,0),'team_passes'=>array_fill_keys($teamIds,0),'team_best_streak'=>array_fill_keys($teamIds,0),
            'history'=>[],'used'=>[],'team_turn_counts'=>array_fill_keys($teamIds,0),'team_streak'=>array_fill_keys($teamIds,0),
            'player_turn_counts'=>array_fill_keys(array_map('strval',$ids),0),'player_streak'=>array_fill_keys(array_map('strval',$ids),0),
            'round_no'=>0,'max_rounds'=>$rounds,'turn_started_at'=>0,'result_ranking'=>[],
        ];
    }

    public function view(array $state,array $room,array $players,array $viewer): array
    {
        $out=$state;unset($out['custom_words'],$out['used'],$out['turn_schedule']);
        $uid=(int)$viewer['id'];
        $hideIndividual=($state['mode']??'individual')==='individual'&&$uid!==(int)($state['performer']??0);
        $hideTeam=($state['mode']??'individual')==='team'&&$uid===(int)($state['guesser']??0);
        if(($state['phase']??'')==='playing' && ($hideIndividual||$hideTeam)){
            unset($out['word'],$out['word_id']);
            $out['word_hidden_for_guesser']=true;
        } else {
            $out['word_hidden_for_guesser']=false;
        }
        return $out;
    }

    public function action(string $action,array $payload,array $state,array $room,array $players,array $actor,ContentService $content): array
    {
        $uid=(int)$actor['id'];
        $ids=$this->playerIds($players);
        if($action==='start_turn'){
            $this->requireHost($room,$actor);
            if(($state['phase']??'')!=='between' && ($state['phase']??'')!=='result') throw new RuntimeException('اکنون نمی‌توان نوبت جدید را شروع کرد.');
            if(count($ids)<2)throw new RuntimeException('برای ادامه بازی دور حداقل دو بازیکن متصل لازم است.');
            return $this->advanceToNextTurn($state,$ids,$content,'نوبت دور شروع شد.','round_start',!empty($payload['skip_absent']));
        }
        if(in_array($action,['correct','pass','end_turn'],true)){
            if(!isset($payload['turn_no'])||(int)$payload['turn_no']!==(int)$state['turn_no'])throw new RuntimeException('این درخواست متعلق به نوبت فعلی نیست.');
            if(($state['phase']??'')!=='playing') throw new RuntimeException('نوبت فعالی وجود ندارد.');
            if($action==='correct'){
                if((int)$actor['id']!==(int)($state['performer']??0)) throw new RuntimeException('ثبت پاسخ درست فقط برای توضیح‌دهنده همین نوبت مجاز است.');
                $points=(int)$state['correct_points'];
                $state['turn_correct']=(int)$state['turn_correct']+1;
                $state['streak']=(int)$state['streak']+1;
                if(($team=(string)($state['active_team']??''))!=='')$state['team_streak'][$team]=(int)$state['streak'];
                else $state['player_streak'][(string)(int)$state['performer']]=(int)$state['streak'];
                $bonus=0;
                if((int)$state['streak_bonus']>0 && $state['streak']%3===0)$bonus=(int)$state['streak_bonus'];
                $points+=$bonus;
                $elapsed=$this->recordTurnTime($state,false);
                $this->applyPoints($state,$points);
                $this->recordDowrStats($state,'correct');
                $state['history'][]=['turn'=>$state['turn_no'],'round'=>$state['round_no'],'performer'=>$state['performer'],'guesser'=>$state['guesser'],'team'=>$state['active_team'],'word'=>$state['word'],'result'=>'correct','points'=>$points,'streak'=>$state['streak'],'elapsed'=>$elapsed,'at'=>time()];
                // One secret word belongs to one team turn. Once it is guessed, move to the next team immediately.
                return $this->advanceToNextTurn($state,$ids,$content,$bonus>0?'درست! پاداش ثبت شد و نوبت به تیم بعدی رسید.':'درست! نوبت به تیم بعدی رسید.','win');
            }
            if(!$this->canOperateTurn($room,$actor,$state)) throw new RuntimeException('فقط توضیح‌دهنده، میزبان یا داور می‌تواند این عملیات را انجام دهد.');
            if($action==='pass'){
                $penalty=(int)$state['pass_penalty'];
                $state['turn_passed']=(int)$state['turn_passed']+1;$state['streak']=0;if(($team=(string)($state['active_team']??''))!=='')$state['team_streak'][$team]=0;else $state['player_streak'][(string)(int)$state['performer']]=0;
                if($penalty>0)$this->applyPoints($state,-$penalty);
                $elapsed=$this->recordTurnTime($state,true);
                $this->recordDowrStats($state,'pass');
                $state['history'][]=['turn'=>$state['turn_no'],'round'=>$state['round_no'],'performer'=>$state['performer'],'guesser'=>$state['guesser'],'team'=>$state['active_team'],'word'=>$state['word'],'result'=>'pass','points'=>-$penalty,'elapsed'=>$elapsed,'at'=>time()];
                // Passing also ends this team's single-word turn; the next team receives a new word.
                return $this->advanceToNextTurn($state,$ids,$content,$penalty>0?'کلمه رد شد، جریمه اعمال شد و نوبت به تیم بعدی رسید.':'کلمه رد شد و نوبت به تیم بعدی رسید.','warning');
            }
            $elapsed=$this->recordTurnTime($state,true);
            $this->resetCurrentStreak($state);
            $state['history'][]=['turn'=>$state['turn_no'],'round'=>$state['round_no'],'performer'=>$state['performer'],'guesser'=>$state['guesser'],'team'=>$state['active_team'],'word'=>$state['word'],'result'=>'turn_end','elapsed'=>$elapsed,'at'=>time()];
            return $this->advanceToNextTurn($state,$ids,$content,'نوبت پایان یافت و تیم بعدی وارد بازی شد.','round_end');
        }
        if($action==='timeout'){
            $this->requireHost($room,$actor);
            if(($state['phase']??'')!=='playing') throw new RuntimeException('این مرحله تایمر فعالی ندارد.');
            $elapsed=$this->recordTurnTime($state,true);
            $this->resetCurrentStreak($state);
            $state['history'][]=['turn'=>$state['turn_no'],'round'=>$state['round_no'],'performer'=>$state['performer'],'guesser'=>$state['guesser'],'team'=>$state['active_team'],'word'=>$state['word'],'result'=>'timeout','elapsed'=>$elapsed,'at'=>time()];
            return $this->advanceToNextTurn($state,$ids,$content,'زمان تمام شد و نوبت به تیم بعدی رسید.','round_end');
        }
        if($action==='finish_game'){
            $this->requireHost($room,$actor);$state['phase']='finished';$state['deadline']=0;$state['sound_event']='game_end';$state['result_ranking']=$this->buildRanking($state,array_map('intval',$state['players']??$ids));
            return ['state'=>$state,'message'=>'بازی دور پایان یافت.'];
        }
        throw new RuntimeException('عملیات نامعتبر است.');
    }

    private function advanceToNextTurn(array $state,array $ids,ContentService $content,string $message,string $transitionSound='round_start',bool $skipAbsent=false): array
    {
        while(($state['mode']??'individual')==='team'&&(int)$state['turn_no']<(int)$state['max_turns']){
            $teamIds=$state['team_ids'];$nextTeam=$teamIds[(int)$state['turn_no']%count($teamIds)];
            $connected=array_filter($ids,fn($id)=>(string)($state['teams'][(string)$id]??'')===(string)$nextTeam);
            if(count($connected)===2)break;
            if(!$skipAbsent){
                $state['phase']='result';$state['deadline']=0;$state['word']='';$state['waiting_team']=$nextTeam;
                return ['state'=>$state,'message'=>'نوبت قبلی ثبت شد؛ تیم بعدی ناقص است. میزبان می‌تواند منتظر بماند یا نوبت تیم غایب را رد کند.'];
            }
            $state['turn_no']++;
            $state['history'][]=['turn'=>$state['turn_no'],'team'=>$nextTeam,'result'=>'absent','at'=>time()];
        }
        unset($state['waiting_team']);
        if((int)($state['turn_no']??0)>=(int)($state['max_turns']??1)){
            $state['phase']='finished';
            $state['deadline']=0;
            $state['sound_event']='game_end';
            $state['result_ranking']=$this->buildRanking($state,array_map('intval',$state['players']??$ids));
            return ['state'=>$state,'message'=>'آخرین نوبت تمام شد؛ بازی دور پایان یافت.'];
        }

        $state['turn_no']=(int)($state['turn_no']??0)+1;
        $state['round_no']=(int)ceil($state['turn_no']/max(1,(int)($state['players_per_round']??count($ids)?:1)));
        [$performer,$team,$guesser]=$this->pickPerformer($state,$ids);
        $state['performer']=$performer;
        $state['guesser']=$guesser;
        $state['active_team']=$team;
        if($team!==''){
            $state['team_turn_counts'][$team]=(int)($state['team_turn_counts'][$team]??0)+1;
        }
        $state['player_turn_counts'][(string)$performer]=(int)($state['player_turn_counts'][(string)$performer]??0)+1;
        $state['turn_correct']=0;
        $state['turn_passed']=0;
        $state['streak']=$team!==''?(int)($state['team_streak'][$team]??0):(int)($state['player_streak'][(string)$performer]??0);
        $this->nextWord($state,$content);
        $state['phase']='playing';
        $state['turn_started_at']=time();
        $state['deadline']=$state['turn_started_at']+(int)$state['turn_time'];
        $state['sound_event']=$transitionSound;
        $state['sound_nonce']=random_int(1,PHP_INT_MAX);
        return ['state'=>$state,'message'=>$message];
    }

    public function afterDeparture(array &$state,int $userId): void
    {
        if(($state['phase']??'')!=='playing'||!in_array($userId,[(int)($state['performer']??0),(int)($state['guesser']??0)],true))return;
        $elapsed=$this->recordTurnTime($state,true);$this->resetCurrentStreak($state);
        $state['history'][]=['turn'=>$state['turn_no'],'team'=>$state['active_team'],'result'=>'disconnected','elapsed'=>$elapsed,'at'=>time()];
        $state['phase']='result';$state['deadline']=0;$state['word']='';
    }

    private function recordTurnTime(array &$state,bool $penalizeIncomplete=false): int
    {
        $limit=max(1,(int)($state['turn_time']??90));
        $started=(int)($state['turn_started_at']??time());
        $elapsed=max(0,min($limit,time()-$started));
        // A pass/timeout/manual early end must never become a shortcut to a better time.
        if($penalizeIncomplete)$elapsed=$limit;
        $uid=(string)(int)($state['performer']??0);
        if($uid!=='0')$state['player_times'][$uid]=(int)($state['player_times'][$uid]??0)+$elapsed;
        $team=(string)($state['active_team']??'');
        if($team!=='')$state['team_times'][$team]=(int)($state['team_times'][$team]??0)+$elapsed;
        return $elapsed;
    }

    private function recordDowrStats(array &$state,string $result): void
    {
        $team=(string)($state['active_team']??'');
        if($team==='')return;
        if($result==='correct'){
            $state['team_correct'][$team]=(int)($state['team_correct'][$team]??0)+1;
            $state['team_best_streak'][$team]=max((int)($state['team_best_streak'][$team]??0),(int)($state['streak']??0));
        }elseif($result==='pass'){
            $state['team_passes'][$team]=(int)($state['team_passes'][$team]??0)+1;
        }
    }

    private function buildRanking(array $state,array $ids): array
    {
        $rows=[];
        if(($state['mode']??'individual')==='team'){
            foreach($state['team_ids']??[] as $team){
                $team=(string)$team;
                $turns=(int)($state['team_turn_counts'][$team]??0);
                $expected=max(1,(int)($state['rounds_per_unit']??1)*2);
                $rawTime=(int)($state['team_times'][$team]??0);
                $time=$rawTime+max(0,$expected-$turns)*max(1,(int)($state['turn_time']??90));
                $rows[]=['type'=>'team','id'=>$team,'time'=>$time,'raw_time'=>$rawTime,'turns'=>$turns,'correct'=>(int)($state['team_correct'][$team]??0),'passes'=>(int)($state['team_passes'][$team]??0),'best_streak'=>(int)($state['team_best_streak'][$team]??0),'score'=>(int)($state['team_scores'][$team]??0)];
            }
        }else{
            $correct=[];$passes=[];$best=[];
            foreach($state['history']??[] as $h){$u=(string)(int)($h['performer']??0);if($u==='0')continue;if(($h['result']??'')==='correct'){$correct[$u]=($correct[$u]??0)+1;$best[$u]=max($best[$u]??0,(int)($h['streak']??0));}elseif(($h['result']??'')==='pass')$passes[$u]=($passes[$u]??0)+1;}
            foreach($ids as $id){
                $u=(string)$id;$turns=(int)($state['player_turn_counts'][$u]??0);$expected=max(1,(int)($state['rounds_per_unit']??1));
                $rawTime=(int)($state['player_times'][$u]??0);$time=$rawTime+max(0,$expected-$turns)*max(1,(int)($state['turn_time']??90));
                $rows[]=['type'=>'player','id'=>(int)$id,'time'=>$time,'raw_time'=>$rawTime,'turns'=>$turns,'correct'=>(int)($correct[$u]??0),'passes'=>(int)($passes[$u]??0),'best_streak'=>(int)($best[$u]??0),'score'=>(int)($state['scores'][$u]??0)];
            }
        }
        $compare = static function(array $a,array $b):int{
            return ($a['time']<=>$b['time']) ?: ($b['correct']<=>$a['correct']) ?: ($a['passes']<=>$b['passes']) ?: ($b['best_streak']<=>$a['best_streak']) ?: ($b['score']<=>$a['score']);
        };
        usort($rows, $compare);
        foreach ($rows as $i => $row) {
            $tied = $i > 0 && $compare($rows[$i-1], $row) === 0;
            $rows[$i]['rank'] = $tied ? $rows[$i-1]['rank'] : $i+1;
        }
        return $rows;
    }

    private function parseWords(string $raw): array
    {
        $parts=preg_split('/[\r\n،,]+/u',$raw)?:[];
        return array_values(array_unique(array_filter(array_map(static fn($x)=>clean_text(trim((string)$x),120),$parts))));
    }

    private function pickPerformer(array $state,array $ids): array
    {
        if(!$ids)return [0,''];
        $turn=(int)($state['turn_no']??1);
        if(($state['mode']??'individual')==='team'){
            $teamIds=$state['team_ids']??[];
            if(!$teamIds)$teamIds=['team_1'];
            $teamCount=count($teamIds);
            $teamIndex=($turn-1)%$teamCount;
            $team=$teamIds[$teamIndex];
            $members=array_values(array_filter($ids,fn($id)=>(string)($state['teams'][(string)$id]??'')===(string)$team));
            if(count($members)!==2) throw new RuntimeException('ترکیب تیم دور معتبر نیست؛ هر تیم باید دقیقاً دو بازیکن داشته باشد.');

            // Strict presenter order for any number of teams:
            // member #1 of team 1..N, then member #2 of team 1..N, then repeat.
            // Example for 3 teams: T1-A, T2-A, T3-A, T1-B, T2-B, T3-B.
            $teamCycle=(int)floor(($turn-1)/$teamCount);
            $memberIndex=$teamCycle%2;
            $performer=(int)$members[$memberIndex];
            $guesser=(int)$members[1-$memberIndex];
            return [$performer,(string)$team,$guesser];
        }
        if(($state['turn_order']??'ordered')==='random'){
            $scheduled=(int)($state['turn_schedule'][$turn-1]??0);
            return [in_array($scheduled,$ids,true)?$scheduled:$ids[($turn-1)%count($ids)],'',0];
        }
        return [$ids[($turn-1)%count($ids)],'',0];
    }

    private function canOperateTurn(array $room,array $actor,array $state): bool
    {
        return $this->isHost($room,$actor) || (int)$actor['id']===(int)($state['performer']??0);
    }

    private function applyPoints(array &$state,int $points): void
    {
        $performer=(int)($state['performer']??0);
        if(($state['mode']??'individual')==='team' && ($team=(string)($state['active_team']??''))!==''){
            $state['team_scores'][$team]=(int)($state['team_scores'][$team]??0)+$points;
            foreach(array_values(array_unique([$performer,(int)($state['guesser']??0)])) as $id){
                if($id>0)$this->addScore($state,$id,$points);
            }
        }elseif($performer>0){$this->addScore($state,$performer,$points);}
    }

    private function nextWord(array &$state,ContentService $content): void
    {
        $mode=(string)($state['content_mode']??'bank');$word='';$id=0;
        if(in_array($mode,['custom','mixed'],true) && !empty($state['custom_words']) && ($mode==='custom' || random_int(0,1)===1)){
            $usedWords=[];foreach($state['history']??[] as $h)if(!empty($h['word']))$usedWords[]=(string)$h['word'];
            $available=array_values(array_diff($state['custom_words'],$usedWords));
            if(!$available)$available=$state['custom_words'];
            $word=(string)$available[array_rand($available)];
        } else {
            $level=(string)($state['difficulty']??'normal');
            $category=(string)($state['category']??'all');
            $used=array_map('intval',$state['used']??[]);
            $row=$content->randomSafeByCategory('dowr','word',$level,$category,$used);
            if(!$row){$state['used']=[];$row=$content->randomSafeByCategory('dowr','word',$level,$category,[]);}
            if($row){$word=(string)$row['title'];$id=(int)$row['id'];$state['used'][]=$id;}
        }
        if($word==='')$word='دورهمی';
        $state['word']=$word;$state['word_id']=$id;
    }

    private function finishTurn(array $state,string $message): array
    {
        $state['phase']='result';$state['deadline']=0;$state['sound_event']='round_end';
        $state['history'][]=['turn'=>$state['turn_no'],'performer'=>$state['performer'],'team'=>$state['active_team'],'result'=>'turn_end','correct'=>$state['turn_correct'],'passed'=>$state['turn_passed'],'at'=>time()];
        if((int)$state['turn_no']>=(int)$state['max_turns']){$state['phase']='finished';$state['sound_event']='game_end';$message='آخرین نوبت تمام شد؛ بازی دور پایان یافت.';}
        return ['state'=>$state,'message'=>$message];
    }

    /** @param list<int> $ids */
    private function validateTeamConnections(array $state,array $ids): void
    {
        foreach($state['team_ids']??[] as $team){
            $connected=array_values(array_filter($ids,fn($id)=>(string)($state['teams'][(string)$id]??'')===(string)$team));
            if(count($connected)!==2){
                throw new RuntimeException('برای ادامه بازی دور، هر تیم باید هر دو بازیکن متصل را داشته باشد؛ منتظر اتصال مجدد بمانید.');
            }
        }
    }

    private function resetCurrentStreak(array &$state): void
    {
        $state['streak']=0;
        $team=(string)($state['active_team']??'');
        if($team!=='')$state['team_streak'][$team]=0;
        else $state['player_streak'][(string)(int)($state['performer']??0)]=0;
    }
}
