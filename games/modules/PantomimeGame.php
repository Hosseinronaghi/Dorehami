<?php
declare(strict_types=1);

final class PantomimeGame extends AbstractGameModule
{
    public function __construct(string $slug = 'pantomime') {}
    public function start(array $room,array $players,array $settings,ContentService $content): array
    {
        $ids=$this->playerIds($players);$scores=array_fill_keys(array_map('strval',$ids),0);
        $mode=(string)($settings['mode']??'individual');
        $teams=array_column($players,'team_id','user_id');
        if($mode==='team'){
            $composition=[];
            foreach($ids as $id){$team=(string)($teams[(string)$id]??'');if($team==='')throw new RuntimeException('در حالت تیمی پانتومیم، همه بازیکنان باید تیم داشته باشند.');$composition[$team]=($composition[$team]??0)+1;}
            if(count($composition)<2)throw new RuntimeException('برای پانتومیم تیمی حداقل دو تیم لازم است.');
            foreach($composition as $count)if($count<2)throw new RuntimeException('هر تیم پانتومیم باید حداقل دو بازیکن داشته باشد.');
        }
        $customWords=array_values(array_unique(array_filter(array_map(static fn($word)=>clean_text(trim((string)$word),120),preg_split('/[،,\r\n]+/u',(string)($settings['custom_words']??''))?:[]))));
        if(($settings['content_mode']??'bank')==='custom'&&!$customWords)throw new RuntimeException('برای منبع دستی پانتومیم، حداقل یک کلمه وارد کنید.');
        return ['phase'=>'between','turn_no'=>0,'max_turns'=>(int)($settings['rounds_count']??2)*max(1,count($ids)),'mode'=>$mode,'teams'=>$teams,'turn_time'=>(int)($settings['turn_time']??90),'difficulty'=>$settings['difficulty']??'normal','content_mode'=>$settings['content_mode']??'bank','custom_words'=>$customWords,'performer'=>$ids[0]??0,'word'=>'','deadline'=>0,'guesses'=>[],'guess_attempts'=>[],'scores'=>$scores,'history'=>[],'used'=>[],'round_no'=>0,'max_rounds'=>(int)($settings['rounds_count']??2)*max(1,count($ids))];
    }
    public function view(array $state,array $room,array $players,array $viewer): array
    {
        $out=$state;$uid=(string)(int)$viewer['id'];unset($out['custom_words'],$out['used']);if((int)$viewer['id']!==(int)($state['performer']??0) && !in_array($state['phase']??'',['result','finished'],true))unset($out['word']);if(($state['phase']??'')==='acting'){$out['guess_count']=count($state['guesses']??[]);$out['viewer_attempts']=(int)($state['guess_attempts'][$uid]??0);}unset($out['guesses'],$out['guess_attempts']);return $out;
    }
    public function action(string $action,array $payload,array $state,array $room,array $players,array $actor,ContentService $content): array
    {
        $uid=(int)$actor['id'];$ids=$this->playerIds($players);
        if($action==='timeout'){$this->requireHost($room,$actor);if(($state['phase']??'')!=='acting')throw new RuntimeException('این مرحله پایان خودکار ندارد.');$action='pass';}
        if($action==='start_turn'){$this->requireHost($room,$actor);if(count($ids)<2)throw new RuntimeException('برای پانتومیم حداقل دو بازیکن متصل لازم است.');if(($state['mode']??'individual')==='team')$this->validateActiveTeams($state,$ids);if((int)$state['turn_no']>=(int)$state['max_turns']){$state['phase']='finished';$state['deadline']=0;return ['state'=>$state,'message'=>'بازی پایان یافت.'];}$state['turn_no']++;$state['round_no']=$state['turn_no'];if($state['turn_no']>1 || !in_array((int)$state['performer'],$ids,true))$state['performer']=$this->nextPlayer($ids,(int)$state['performer']);$word='';if(($state['content_mode']??'bank')==='custom'&&$state['custom_words'])$word=$state['custom_words'][array_rand($state['custom_words'])];else{$row=$content->randomSafe('pantomime','word',(string)$state['difficulty'],$state['used']??[],false);if(!$row){$state['used']=[];$row=$content->randomSafe('pantomime','word',(string)$state['difficulty'],[],false);}$word=$row['title']??'هواپیما';if($row)$state['used'][]=(int)$row['id'];}$state['word']=$word;$state['phase']='acting';$state['deadline']=time()+(int)$state['turn_time'];$state['guesses']=[];$state['guess_attempts']=[];return ['state'=>$state,'message'=>'نوبت جدید شروع شد.'];}
        if($action==='guess'){$this->requirePlayer($players,$uid);if(($state['phase']??'')!=='acting')throw new RuntimeException('نوبت فعالی وجود ندارد.');if($uid===(int)$state['performer'])throw new RuntimeException('اجراکننده نمی‌تواند حدس بزند.');if(($state['mode']??'individual')==='team'){$performerTeam=(string)($state['teams'][(string)$state['performer']]??'');$guesserTeam=(string)($state['teams'][(string)$uid]??'');if($performerTeam===''||$guesserTeam===''||$guesserTeam!==$performerTeam)throw new RuntimeException('در حالت تیمی فقط هم‌تیمی اجراکننده می‌تواند حدس بزند.');}$guess=clean_text((string)($payload['guess']??''),80);if($guess==='')throw new RuntimeException('حدس خالی پذیرفته نمی‌شود.');$attempts=(int)($state['guess_attempts'][(string)$uid]??0);if($attempts>=5)throw new RuntimeException('در هر نوبت حداکثر پنج حدس مجاز است.');$state['guess_attempts'][(string)$uid]=$attempts+1;$state['guesses'][]=['user_id'=>$uid,'text'=>$guess];if(normalize_answer($guess)===normalize_answer((string)$state['word'])){if(($state['mode']??'individual')==='team'&&($team=(string)($state['teams'][(string)$uid]??''))!==''){foreach($ids as $pid)if((string)($state['teams'][(string)$pid]??'')===$team)$this->addScore($state,$pid,10);}else{$this->addScore($state,$uid,10);$this->addScore($state,(int)$state['performer'],5);}$state['phase']='result';$state['deadline']=0;$state['history'][]=['performer'=>$state['performer'],'word'=>$state['word'],'guesser'=>$uid];return ['state'=>$state,'message'=>'حدس درست بود!'];}return ['state'=>$state,'message'=>'حدس ثبت شد.'];}
        if($action==='mark_correct'){$this->requireHost($room,$actor);if(($state['phase']??'')!=='acting')throw new RuntimeException('نوبت فعال نیست.');$target=(int)($payload['target']??0);if(!in_array($target,$ids,true)||$target===(int)$state['performer'])throw new RuntimeException('بازیکن نامعتبر است.');if(($state['mode']??'individual')==='team'){$performerTeam=(string)($state['teams'][(string)$state['performer']]??'');$targetTeam=(string)($state['teams'][(string)$target]??'');if($performerTeam===''||$targetTeam!==$performerTeam)throw new RuntimeException('در حالت تیمی، حدس‌زن باید هم‌تیمی اجراکننده باشد.');foreach($ids as $pid)if((string)($state['teams'][(string)$pid]??'')===$performerTeam)$this->addScore($state,$pid,10);}else{$this->addScore($state,$target,10);$this->addScore($state,(int)$state['performer'],5);}$state['phase']='result';$state['deadline']=0;$state['history'][]=['performer'=>$state['performer'],'word'=>$state['word'],'guesser'=>$target];return ['state'=>$state,'message'=>'پاسخ درست ثبت شد.'];}
        if($action==='pass'){$this->requireHost($room,$actor);$state['phase']='result';$state['deadline']=0;$state['history'][]=['performer'=>$state['performer'],'word'=>$state['word'],'guesser'=>0];return ['state'=>$state,'message'=>'کلمه رد شد.'];}
        if($action==='finish_game'){$this->requireHost($room,$actor);$state['phase']='finished';return ['state'=>$state,'message'=>'بازی پایان یافت.'];}
        throw new RuntimeException('عملیات نامعتبر است.');
    }

    /** @param list<int> $ids */
    private function validateActiveTeams(array $state,array $ids): void
    {
        $composition=[];
        foreach($ids as $id){$team=(string)($state['teams'][(string)$id]??'');if($team!=='')$composition[$team]=($composition[$team]??0)+1;}
        if(count($composition)<2)throw new RuntimeException('برای ادامه پانتومیم تیمی، حداقل دو تیم متصل لازم است.');
        foreach($composition as $count)if($count<2)throw new RuntimeException('هر تیم باید دست‌کم دو بازیکن متصل داشته باشد؛ منتظر اتصال مجدد هم‌تیمی بمانید.');
    }
}
