<?php
declare(strict_types=1);

final class LipReadingGame extends AbstractGameModule
{
    public function __construct(string $slug = 'lip_reading') {}

    public function start(array $room,array $players,array $settings,ContentService $content): array
    {
        $ids=$this->playerIds($players);
        $turns=(int)($settings['rounds_count']??10);
        return [
            'phase'=>'between','performer'=>$ids[0]??0,'turn_no'=>0,'max_turns'=>$turns,
            'turn_time'=>(int)($settings['turn_time']??90),'difficulty'=>$settings['difficulty']??'normal',
            'phrase'=>'','deadline'=>0,'guesses'=>[],'guess_attempts'=>[],
            'scores'=>array_fill_keys(array_map('strval',$ids),0),'round_no'=>0,'max_rounds'=>$turns,
            'history'=>[],'used'=>[],
        ];
    }

    public function view(array $state,array $room,array $players,array $viewer): array
    {
        $out=$state;
        $uid=(string)(int)$viewer['id'];
        $out['guess_count']=count($state['guesses']??[]);
        $out['viewer_attempts']=(int)($state['guess_attempts'][$uid]??0);
        unset($out['used'],$out['guesses'],$out['guess_attempts']);
        if((int)$viewer['id']!==(int)$state['performer']&&!in_array($state['phase']??'',['result','finished'],true)){
            unset($out['phrase']);
        }
        return $out;
    }

    public function action(string $action,array $payload,array $state,array $room,array $players,array $actor,ContentService $content): array
    {
        $uid=(int)$actor['id'];
        $ids=$this->playerIds($players);
        if($action==='timeout'){
            $this->requireHost($room,$actor);
            if(($state['phase']??'')!=='guessing')throw new RuntimeException('این مرحله پایان خودکار ندارد.');
            $action='pass';
        }
        if($action==='start_turn'){
            $this->requireHost($room,$actor);
            if(count($ids)<2)throw new RuntimeException('برای لب‌خوانی حداقل دو بازیکن متصل لازم است.');
            if((int)$state['turn_no']>=(int)$state['max_turns']){
                $state['phase']='finished';$state['deadline']=0;
                return ['state'=>$state,'message'=>'بازی پایان یافت.'];
            }
            $state['turn_no']++;
            $state['round_no']=$state['turn_no'];
            if($state['turn_no']>1 || !in_array((int)$state['performer'],$ids,true))$state['performer']=$this->nextPlayer($ids,(int)$state['performer']);
            $row=$content->randomSafe('lip_reading','phrase',(string)$state['difficulty'],$state['used']??[],false);
            if(!$row){
                $state['used']=[];
                $row=$content->randomSafe('lip_reading','phrase',(string)$state['difficulty'],[],false);
            }
            $state['phrase']=$row['title']??'امشب همه با هم بازی می‌کنیم';
            if($row)$state['used'][]=(int)$row['id'];
            $state['phase']='guessing';
            $state['deadline']=time()+(int)$state['turn_time'];
            $state['guesses']=[];
            $state['guess_attempts']=[];
            return ['state'=>$state,'message'=>'نوبت لب‌خوانی شروع شد.'];
        }
        if($action==='guess'){
            $this->requirePlayer($players,$uid);
            if(($state['phase']??'')!=='guessing')throw new RuntimeException('اکنون زمان حدس نیست.');
            if($uid===(int)$state['performer'])throw new RuntimeException('اجراکننده نمی‌تواند حدس بزند.');
            $guess=clean_text((string)($payload['guess']??''),150);
            if($guess==='')throw new RuntimeException('حدس خالی پذیرفته نمی‌شود.');
            $attempts=(int)($state['guess_attempts'][(string)$uid]??0);
            if($attempts>=5)throw new RuntimeException('در هر نوبت حداکثر پنج حدس مجاز است.');
            $state['guess_attempts'][(string)$uid]=$attempts+1;
            $state['guesses'][]=['user_id'=>$uid,'text'=>$guess];
            if(normalize_answer($guess)===normalize_answer((string)$state['phrase'])){
                return $this->markCorrect($state,$uid,$guess);
            }
            return ['state'=>$state,'message'=>'حدس ثبت شد.'];
        }
        if($action==='mark_correct'){
            $this->requireHost($room,$actor);
            if(($state['phase']??'')!=='guessing')throw new RuntimeException('نوبت فعالی وجود ندارد.');
            $target=(int)($payload['target']??0);
            if(!in_array($target,$ids,true)||$target===(int)$state['performer'])throw new RuntimeException('بازیکن انتخاب‌شده معتبر نیست.');
            return $this->markCorrect($state,$target,'تأیید شفاهی میزبان');
        }
        if($action==='pass'){
            $this->requireHost($room,$actor);
            if(($state['phase']??'')!=='guessing')throw new RuntimeException('نوبت فعالی وجود ندارد.');
            $state['phase']='result';
            $state['deadline']=0;
            $state['history'][]=['performer'=>$state['performer'],'phrase'=>$state['phrase'],'guesser'=>0,'correct'=>0];
            return ['state'=>$state,'message'=>'جمله رد شد.'];
        }
        if($action==='finish_game'){
            $this->requireHost($room,$actor);
            $state['phase']='finished';$state['deadline']=0;
            return ['state'=>$state,'message'=>'بازی پایان یافت.'];
        }
        throw new RuntimeException('عملیات نامعتبر است.');
    }

    private function markCorrect(array $state,int $guesser,string $guess): array
    {
        $this->addScore($state,$guesser,10);
        $this->addScore($state,(int)$state['performer'],5);
        $state['phase']='result';
        $state['deadline']=0;
        $state['history'][]=[
            'performer'=>$state['performer'],'phrase'=>$state['phrase'],'guesser'=>$guesser,
            'guess'=>$guess,'correct'=>1,
        ];
        return ['state'=>$state,'message'=>'جمله درست ثبت شد.'];
    }
}
