<?php
declare(strict_types=1);

final class SpyGame extends AbstractGameModule
{
    public function __construct(string $slug = 'spy') {}

    public function start(array $room,array $players,array $settings,ContentService $content): array
    {
        $ids=$this->playerIds($players);
        $customWord=clean_text((string)($settings['custom_word']??''),80);
        if(($settings['topic_mode']??'bank')==='custom'&&$customWord===''){
            throw new RuntimeException('برای منبع دستی جاسوس، یک کلمه وارد کنید.');
        }
        return [
            'phase'=>'between','round_no'=>0,'max_rounds'=>(($settings['topic_mode']??'bank')==='custom'?1:(int)($settings['rounds_count']??5)),
            'discussion_time'=>(int)($settings['discussion_time']??300),'vote_time'=>(int)($settings['vote_time']??60),
            'spy_count_mode'=>$settings['spy_count_mode']??'auto','spy_count'=>(int)($settings['spy_count']??1),
            'topic_mode'=>$settings['topic_mode']??'bank','custom_word'=>$customWord,'custom_word_author'=>(int)$room['host_user_id'],'used_words'=>[],
            'rotation'=>$settings['game_master_rotation']??'ordered','game_master'=>$ids[0]??0,
            'word'=>'','topic'=>'','spies'=>[],'deadline'=>0,'votes'=>[],'guess'=>'',
            'winner'=>'','tie_candidates'=>[],'scores'=>array_fill_keys(array_map('strval',$ids),0),'history'=>[],
        ];
    }

    public function view(array $state,array $room,array $players,array $viewer): array
    {
        $out=$state;
        $uid=(int)$viewer['id'];
        $isSpy=in_array($uid,array_map('intval',$state['spies']??[]),true);
        $phase=(string)($state['phase']??'');
        unset($out['custom_word'],$out['custom_word_author'],$out['used_words']);

        if(!in_array($phase,['result','finished'],true)){
            unset($out['spies'],$out['word'],$out['guess']);
            $participant=array_key_exists((string)$uid,$state['scores']??[]);
            $out['private_role']=$participant?($isSpy?'spy':'citizen'):'spectator';
            $out['private_word']=(!$participant||$isSpy)?'':(string)($state['word']??'');
            $out['vote_count']=count($state['votes']??[]);
            $out['viewer_voted']=isset($state['votes'][(string)$uid]);
            $out['eligible_vote_ids']=array_values(array_map('intval',$state['tie_candidates']??[]));
            unset($out['votes'],$out['tie_candidates']);
        }else{
            $out['private_role']=$isSpy?'spy':'citizen';
            $out['private_word']=(string)($state['word']??'');
            unset($out['votes'],$out['tie_candidates']);
        }
        return $out;
    }

    public function action(string $action,array $payload,array $state,array $room,array $players,array $actor,ContentService $content): array
    {
        $uid=(int)$actor['id'];
        $ids=$this->playerIds($players);

        if($action==='timeout'){
            $this->requireHost($room,$actor);
            $phase=(string)($state['phase']??'');
            if($phase==='roles')$action='start_discussion';
            elseif($phase==='discussion')$action='start_vote';
            elseif($phase==='voting')$action='resolve_vote';
            else throw new RuntimeException('این مرحله پایان خودکار ندارد.');
        }

        if($action==='start_round'){
            $this->requireHost($room,$actor);
            if(count($ids)<3)throw new RuntimeException('برای دور جدید جاسوس حداقل سه بازیکن متصل لازم است.');
            if($this->finishIfRounds($state))return ['state'=>$state,'message'=>'بازی پایان یافت.'];
            $state['round_no']++;
            if(($state['topic_mode']??'bank')==='custom'){
                $word=clean_text((string)($state['custom_word']??''),80);
                if($word==='')throw new RuntimeException('کلمه دستی جاسوس خالی است.');
                $topic='دستی';
            }else{
                $row=$content->randomSafe('spy','location','',$state['used_words']??[],false);
                if(!$row){$state['used_words']=[];$row=$content->randomSafe('spy','location','',[],false);}
                if($row)$state['used_words'][]=(int)$row['id'];
                $word=(string)($row['title']??'کتابخانه');
                $topic=(string)($row['level']??'مکان‌ها');
            }
            $count=($state['spy_count_mode']??'auto')==='auto'?max(1,(int)floor(count($ids)/7)):(int)$state['spy_count'];
            $count=min(max(1,$count),count($ids)-1);
            $eligibleSpies=($state['topic_mode']??'bank')==='custom'?array_values(array_diff($ids,[(int)($state['custom_word_author']??$room['host_user_id'])])):$ids;
            if(!$eligibleSpies)throw new RuntimeException('برای جاسوس بازیکن مجاز کافی نیست.');
            $state['spies']=array_slice($this->shuffled($eligibleSpies),0,min($count,count($eligibleSpies)));
            $state['word']=$word;
            $state['topic']=$topic;
            $state['phase']='roles';
            $state['votes']=[];
            $state['guess']='';
            $state['winner']='';
            $state['deadline']=0;
            $state['tie_candidates']=[];
            $eligible=array_values(array_diff($ids,array_map('intval',$state['spies'])));
            if(($state['rotation']??'ordered')==='random'){
                $state['game_master']=$eligible[array_rand($eligible)];
            }elseif((int)$state['round_no']>1){
                $candidate=$this->nextPlayer($ids,(int)$state['game_master']);
                $guard=0;
                while(in_array($candidate,array_map('intval',$state['spies']),true)&&$guard++<count($ids)){
                    $candidate=$this->nextPlayer($ids,$candidate);
                }
                $state['game_master']=$candidate;
            }elseif(!in_array((int)$state['game_master'],$eligible,true)){
                $state['game_master']=$eligible[0];
            }
            return ['state'=>$state,'message'=>'نقش‌ها به‌صورت مخفی تقسیم شد.'];
        }

        if($action==='start_discussion'){
            if(!$this->isHost($room,$actor)&&$uid!==(int)$state['game_master'])throw new RuntimeException('فقط میزبان یا مدیر بازی دسترسی دارد.');
            $state['phase']='discussion';
            $state['deadline']=time()+(int)$state['discussion_time'];
            return ['state'=>$state,'message'=>'گفت‌وگو شروع شد.'];
        }

        if($action==='spy_guess'){
            if(!in_array($uid,array_map('intval',$state['spies']??[]),true))throw new RuntimeException('فقط جاسوس می‌تواند کلمه را حدس بزند.');
            if(($state['phase']??'')!=='discussion')throw new RuntimeException('اکنون امکان حدس وجود ندارد.');
            $guess=clean_text((string)($payload['guess']??''),80);
            if($guess==='')throw new RuntimeException('حدس خالی پذیرفته نمی‌شود.');
            $state['guess']=$guess;
            if(normalize_answer($guess)===normalize_answer((string)$state['word'])){
                $state['winner']='spies';
                foreach($state['spies'] as $sid)$this->addScore($state,(int)$sid,10);
                $state['phase']='result';
                $state['deadline']=0;
                $state['history'][]=['round'=>$state['round_no'],'word'=>$state['word'],'spies'=>$state['spies'],'winner'=>'spies','reason'=>'correct_guess'];
                return ['state'=>$state,'message'=>'جاسوس کلمه را درست حدس زد و برنده شد.'];
            }
            $state['phase']='voting';
            $state['votes']=[];
            $state['tie_candidates']=[];
            $state['deadline']=time()+(int)$state['vote_time'];
            return ['state'=>$state,'message'=>'حدس اشتباه بود؛ رأی‌گیری آغاز شد.'];
        }

        if($action==='start_vote'){
            if(!$this->isHost($room,$actor)&&$uid!==(int)$state['game_master'])throw new RuntimeException('دسترسی ندارید.');
            $state['phase']='voting';
            $state['votes']=[];
            $state['tie_candidates']=[];
            $state['deadline']=time()+(int)$state['vote_time'];
            return ['state'=>$state,'message'=>'رأی‌گیری شروع شد.'];
        }

        if($action==='vote'){
            $this->requirePlayer($players,$uid);
            if(($state['phase']??'')!=='voting')throw new RuntimeException('رأی‌گیری فعال نیست.');
            if(isset($state['votes'][(string)$uid]))throw new RuntimeException('رأی شما قبلاً ثبت شده است.');
            $target=(int)($payload['target']??0);
            if(!in_array($target,$ids,true)||$target===$uid)throw new RuntimeException('نمی‌توانید به خودتان رأی بدهید.');
            if(!empty($state['tie_candidates'])&&!in_array($target,array_map('intval',$state['tie_candidates']),true)){
                throw new RuntimeException('در رأی‌گیری مجدد فقط نامزدهای مساوی قابل انتخاب‌اند.');
            }
            $state['votes'][(string)$uid]=$target;
            return ['state'=>$state,'message'=>'رأی شما ثبت شد.'];
        }

        if($action==='resolve_vote'){
            if(!$this->isHost($room,$actor)&&$uid!==(int)$state['game_master'])throw new RuntimeException('دسترسی ندارید.');
            $valid=[];
            foreach($state['votes']??[] as $voter=>$target){
                $voter=(int)$voter;$target=(int)$target;
                if(in_array($voter,$ids,true)&&in_array($target,$ids,true)&&$voter!==$target)$valid[(string)$voter]=$target;
            }
            $state['votes']=$valid;
            $counts=array_count_values(array_values($valid));
            if(!$counts){
                $state['winner']='none';$state['phase']='result';$state['deadline']=0;$state['tie_candidates']=[];
                $state['history'][]=['round'=>$state['round_no'],'word'=>$state['word'],'spies'=>$state['spies'],'winner'=>'none','reason'=>'no_votes'];
                return ['state'=>$state,'message'=>'هیچ رأی معتبری ثبت نشد؛ این دور بدون برنده و بدون امتیاز پایان یافت.'];
            }
            arsort($counts);
            $target=0;
            if($counts){
                $max=max($counts);
                $top=array_map('intval',array_keys(array_filter($counts,static fn($v)=>$v===$max)));
                if(count($top)>1){
                    $state['votes']=[];
                    $state['deadline']=time()+max(20,min(45,(int)$state['vote_time']));
                    $state['tie_candidates']=$top;
                    return ['state'=>$state,'message'=>'رأی مساوی شد؛ دور دوم رأی‌گیری آغاز شد.'];
                }
                $target=$top[0];
            }
            if($target&&in_array($target,array_map('intval',$state['spies']),true)){
                $state['winner']='citizens';
                foreach($ids as $pid)if(!in_array($pid,array_map('intval',$state['spies']),true))$this->addScore($state,$pid,5);
                $message='جاسوس پیدا شد؛ بازیکنان برنده شدند.';
            }else{
                $state['winner']='spies';
                foreach($state['spies'] as $sid)$this->addScore($state,(int)$sid,5);
                $message='رأی اشتباه بود؛ جاسوس برنده شد.';
            }
            $state['phase']='result';
            $state['deadline']=0;
            $state['tie_candidates']=[];
            $state['history'][]=['round'=>$state['round_no'],'word'=>$state['word'],'spies'=>$state['spies'],'winner'=>$state['winner'],'reason'=>'vote'];
            return ['state'=>$state,'message'=>$message];
        }

        if($action==='next_round'){
            $this->requireHost($room,$actor);
            if($this->finishIfRounds($state))return ['state'=>$state,'message'=>'بازی پایان یافت.'];
            $state['phase']='between';
            $state['deadline']=0;
            return ['state'=>$state,'message'=>'دور بعد آماده است.'];
        }
        if($action==='finish_game'){
            $this->requireHost($room,$actor);
            $state['phase']='finished';
            $state['deadline']=0;
            return ['state'=>$state,'message'=>'بازی پایان یافت.'];
        }
        throw new RuntimeException('عملیات نامعتبر است.');
    }

    /** @param list<int> $connectedIds */
    public function afterDeparture(array &$state,int $userId,array $connectedIds): void
    {
        unset($state['votes'][(string)$userId]);
        $state['votes']=array_filter($state['votes']??[],static fn($target)=>(int)$target!==$userId);
        $state['tie_candidates']=array_values(array_filter($state['tie_candidates']??[],static fn($id)=>(int)$id!==$userId));
        $connectedIds=array_values(array_unique(array_map('intval',$connectedIds)));
        if((int)($state['game_master']??0)===$userId){
            $citizens=array_values(array_diff($connectedIds,array_map('intval',$state['spies']??[])));
            $state['game_master']=$citizens[0]??($connectedIds[0]??0);
        }
        if(in_array($state['phase']??'',['between','result','finished'],true))return;
        $activeSpies=array_values(array_intersect($connectedIds,array_map('intval',$state['spies']??[])));
        $activeCitizens=array_values(array_diff($connectedIds,array_map('intval',$state['spies']??[])));
        if(!$activeSpies||!$activeCitizens){
            $state['winner']=$activeSpies?'spies':'citizens';
            $winners=$activeSpies?:$activeCitizens;
            foreach($winners as $id)$this->addScore($state,(int)$id,5);
            $state['phase']='result';
            $state['deadline']=0;
            $state['history'][]=['round'=>$state['round_no'],'word'=>$state['word'],'spies'=>$state['spies'],'winner'=>$state['winner'],'reason'=>'disconnect'];
        }
    }
}
