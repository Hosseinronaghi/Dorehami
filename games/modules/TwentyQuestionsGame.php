<?php
declare(strict_types=1);

final class TwentyQuestionsGame extends AbstractGameModule
{
    public function __construct(string $slug = 'twenty_questions') {}

    public function start(array $room,array $players,array $settings,ContentService $content): array
    {
        $ids=$this->playerIds($players);
        return [
            'phase'=>'setup','chooser'=>$ids[0]??0,'chooser_mode'=>$settings['chooser_mode']??'ordered',
            'max_questions'=>(int)($settings['max_questions']??20),'round_time'=>(int)($settings['round_time']??300),
            'max_rounds'=>(int)($settings['rounds_count']??5),'round_no'=>1,'secret'=>'','hint'=>'',
            'questions'=>[],'question_queue'=>[],'pending_question'=>null,'guess_attempts'=>[],
            'winner'=>0,'deadline'=>0,'scores'=>array_fill_keys(array_map('strval',$ids),0),'history'=>[],
        ];
    }

    public function view(array $state,array $room,array $players,array $viewer): array
    {
        $out=$state;
        $uid=(int)$viewer['id'];
        if($uid!==(int)$state['chooser']&&!in_array($state['phase']??'',['result','finished'],true))unset($out['secret']);
        $out['questions']=array_map(static fn(array $item):array=>[
            'text'=>(string)($item['text']??''),'answer'=>(string)($item['answer']??'maybe'),
        ],array_values(array_filter($state['questions']??[],'is_array')));
        if(is_array($state['pending_question']??null)){
            $out['pending_question']=[
                'qid'=>(string)($state['pending_question']['qid']??hash('sha256',json_encode_db($state['pending_question']))),
                'text'=>(string)($state['pending_question']['text']??''),
                'is_own'=>(int)($state['pending_question']['user_id']??0)===$uid,
            ];
        }
        $out['queued_question_count']=count($state['question_queue']??[]);
        $out['viewer_has_queued_question']=$this->hasOutstandingQuestion($state,$uid);
        $out['viewer_guess_attempts']=(int)($state['guess_attempts'][(string)$uid]??0);
        unset($out['question_queue'],$out['guess_attempts']);
        return $out;
    }

    public function action(string $action,array $payload,array $state,array $room,array $players,array $actor,ContentService $content): array
    {
        $uid=(int)$actor['id'];
        $ids=$this->playerIds($players);

        if($action==='timeout'){
            $this->requireHost($room,$actor);
            if(($state['phase']??'')!=='questions')throw new RuntimeException('این مرحله پایان خودکار ندارد.');
            $chooser=(int)$state['chooser'];
            $this->addScore($state,$chooser,10);
            $state['phase']='result';
            $state['deadline']=0;
            $state['winner']=$chooser;
            $state['history'][]=$this->roundHistory($state,'timeout');
            return ['state'=>$state,'message'=>'فرصت سؤال‌ها تمام شد؛ طراح دور امتیاز گرفت.'];
        }

        if($action==='set_word'){
            $this->requirePlayer($players,$uid);
            if(($state['phase']??'')!=='setup')throw new RuntimeException('مرحله انتخاب کلمه فعال نیست.');
            if($uid!==(int)$state['chooser'])throw new RuntimeException('فقط طراح این دور می‌تواند کلمه را ثبت کند.');
            $secret=clean_text((string)($payload['secret']??''),80);
            if($secret==='')throw new RuntimeException('کلمه را وارد کنید.');
            $state['secret']=$secret;
            $state['hint']=clean_text((string)($payload['hint']??''),120);
            $state['phase']='questions';
            $state['questions']=[];
            $state['question_queue']=[];
            $state['pending_question']=null;
            $state['guess_attempts']=[];
            $state['winner']=0;
            $state['deadline']=time()+(int)$state['round_time'];
            return ['state'=>$state,'message'=>'کلمه مخفی ثبت شد.'];
        }

        if($action==='ask'){
            $this->requirePlayer($players,$uid);
            if($uid===(int)$state['chooser'])throw new RuntimeException('طراح نمی‌تواند سؤال بپرسد.');
            if(($state['phase']??'')!=='questions')throw new RuntimeException('اکنون زمان سؤال نیست.');
            $used=count($state['questions']??[])+($state['pending_question']?1:0)+count($state['question_queue']??[]);
            if($used>=(int)$state['max_questions'])throw new RuntimeException('تعداد سؤال‌ها به پایان رسیده است.');
            if($this->hasOutstandingQuestion($state,$uid))throw new RuntimeException('ابتدا منتظر پاسخ سؤال قبلی خود بمانید.');
            $question=clean_text((string)($payload['question']??''),180);
            if($question==='')throw new RuntimeException('سؤال خالی است.');
            $item=['qid'=>bin2hex(random_bytes(12)),'user_id'=>$uid,'text'=>$question];
            if(!$state['pending_question'])$state['pending_question']=$item;
            else{
                if(count($state['question_queue'])>=10)throw new RuntimeException('صف سؤال‌ها پر است.');
                $state['question_queue'][]=$item;
            }
            return ['state'=>$state,'message'=>'سؤال در صف ثبت شد.'];
        }

        if($action==='answer'){
            if($uid!==(int)$state['chooser'])throw new RuntimeException('فقط طراح پاسخ می‌دهد.');
            if(($state['phase']??'')!=='questions')throw new RuntimeException('مرحله سؤال فعال نیست.');
            if(!is_array($state['pending_question']??null))throw new RuntimeException('سؤالی در انتظار نیست.');
            $qid=(string)($state['pending_question']['qid']??hash('sha256',json_encode_db($state['pending_question'])));
            if(!hash_equals($qid,(string)($payload['qid']??'')))throw new RuntimeException('سؤال در انتظار تغییر کرده است؛ وضعیت را تازه کنید.');
            $answer=in_array(($payload['answer']??''),['yes','no','maybe'],true)?(string)$payload['answer']:'maybe';
            $item=$state['pending_question'];
            $item['answer']=$answer;
            $state['questions'][]=$item;
            $state['pending_question']=array_shift($state['question_queue']);
            if(count($state['questions'])>=(int)$state['max_questions']){
                $this->addScore($state,(int)$state['chooser'],10);
                $state['phase']='result';
                $state['deadline']=0;
                $state['winner']=(int)$state['chooser'];
                $state['question_queue']=[];
                $state['pending_question']=null;
                $state['history'][]=$this->roundHistory($state,'question_limit');
                return ['state'=>$state,'message'=>'سقف سؤال‌ها تمام شد؛ طراح دور امتیاز گرفت.'];
            }
            return ['state'=>$state,'message'=>'پاسخ ثبت شد.'];
        }

        if($action==='guess'){
            $this->requirePlayer($players,$uid);
            if(($state['phase']??'')!=='questions')throw new RuntimeException('اکنون زمان حدس نیست.');
            if($uid===(int)$state['chooser'])throw new RuntimeException('طراح نمی‌تواند حدس بزند.');
            $guess=clean_text((string)($payload['guess']??''),80);
            if($guess==='')throw new RuntimeException('حدس خالی پذیرفته نمی‌شود.');
            $attempts=(int)($state['guess_attempts'][(string)$uid]??0);
            if($attempts>=3)throw new RuntimeException('حداکثر سه حدس در هر دور مجاز است.');
            $state['guess_attempts'][(string)$uid]=$attempts+1;
            if(normalize_answer($guess)===normalize_answer((string)$state['secret'])){
                $this->addScore($state,$uid,10);
                $state['phase']='result';
                $state['deadline']=0;
                $state['winner']=$uid;
                $state['history'][]=$this->roundHistory($state,'correct_guess',$uid);
                return ['state'=>$state,'message'=>'حدس درست بود!'];
            }
            return ['state'=>$state,'message'=>'حدس نادرست بود.'];
        }

        if($action==='next_round'){
            $this->requireHost($room,$actor);
            if((int)$state['round_no']>=(int)$state['max_rounds']){
                $state['phase']='finished';
                $state['deadline']=0;
                return ['state'=>$state,'message'=>'بازی پایان یافت.'];
            }
            if(count($ids)<2)throw new RuntimeException('برای دور بعد حداقل دو بازیکن متصل لازم است.');
            $previous=(int)$state['chooser'];
            $state['round_no']++;
            if(($state['chooser_mode']??'ordered')==='random'){
                $eligible=array_values(array_filter($ids,static fn($id)=>(int)$id!==$previous));
                $state['chooser']=$eligible[array_rand($eligible)];
            }else{
                $state['chooser']=$this->nextPlayer($ids,$previous);
            }
            $state['phase']='setup';
            $state['secret']='';
            $state['hint']='';
            $state['questions']=[];
            $state['question_queue']=[];
            $state['pending_question']=null;
            $state['guess_attempts']=[];
            $state['winner']=0;
            $state['deadline']=0;
            return ['state'=>$state,'message'=>'دور بعد شروع شد.'];
        }

        if($action==='finish_game'){
            $this->requireHost($room,$actor);
            $state['phase']='finished';
            $state['deadline']=0;
            return ['state'=>$state,'message'=>'بازی پایان یافت.'];
        }
        throw new RuntimeException('عملیات نامعتبر است.');
    }

    private function hasOutstandingQuestion(array $state,int $userId): bool
    {
        if((int)($state['pending_question']['user_id']??0)===$userId)return true;
        foreach($state['question_queue']??[] as $item){
            if((int)($item['user_id']??0)===$userId)return true;
        }
        return false;
    }

    private function roundHistory(array $state,string $reason,int $guesser=0): array
    {
        return [
            'round'=>(int)$state['round_no'],'chooser'=>(int)$state['chooser'],'secret'=>(string)$state['secret'],
            'question_count'=>count($state['questions']??[]),'winner'=>(int)($state['winner']??0),
            'guesser'=>$guesser,'reason'=>$reason,
        ];
    }
}
