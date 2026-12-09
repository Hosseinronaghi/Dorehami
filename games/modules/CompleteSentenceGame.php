<?php
declare(strict_types=1);

final class CompleteSentenceGame extends AbstractGameModule
{
    public function __construct(string $slug = 'complete_sentence') {}

    public function start(array $room,array $players,array $settings,ContentService $content): array
    {
        $ids=$this->playerIds($players);
        return [
            'phase'=>'between','round_no'=>0,'max_rounds'=>(int)($settings['rounds_count']??5),
            'write_time'=>(int)($settings['write_time']??90),'vote_time'=>(int)($settings['vote_time']??45),
            'prompt'=>'','deadline'=>0,'submissions'=>[],'vote_tokens'=>[],'vote_order'=>[],
            'votes'=>[],'winner'=>0,'tie_candidates'=>[],'round_outcome'=>'',
            'scores'=>array_fill_keys(array_map('strval',$ids),0),'history'=>[],'used'=>[],
        ];
    }

    public function view(array $state,array $room,array $players,array $viewer): array
    {
        $out=$state;
        $uid=(string)(int)$viewer['id'];
        $phase=(string)($state['phase']??'');

        if($phase==='writing'){
            $out['submissions']=isset($state['submissions'][$uid])?[$uid=>$state['submissions'][$uid]]:[];
        }elseif($phase==='voting'){
            $out['anonymous_submissions']=[];
            $own='';
            foreach($state['vote_order']??[] as $token){
                $owner=(string)($state['vote_tokens'][$token]??'');
                if($owner===''||!isset($state['submissions'][$owner]))continue;
                $out['anonymous_submissions'][]=[
                    'token'=>(string)$token,
                    'text'=>(string)$state['submissions'][$owner],
                    'is_own'=>$owner===$uid,
                ];
                if($owner===$uid)$own=(string)$token;
            }
            $out['own_submission_token']=$own;
            $out['viewer_voted']=isset($state['votes'][$uid]);
            unset($out['submissions'],$out['votes']);
        }elseif($phase==='result'){
            $counts=array_count_values(array_map('intval',$state['votes']??[]));
            $winner=(int)($state['winner']??0);
            $out['round_results']=[];
            foreach($state['vote_order']??[] as $token){
                $owner=(int)($state['vote_tokens'][$token]??0);
                if($owner<1||!isset($state['submissions'][(string)$owner]))continue;
                $out['round_results'][]=[
                    'text'=>(string)$state['submissions'][(string)$owner],
                    'votes'=>(int)($counts[$owner]??0),
                    'is_winner'=>$owner===$winner,
                    'is_own'=>$owner===(int)$viewer['id'],
                ];
            }
            usort($out['round_results'],static fn(array $a,array $b):int=>($b['votes']<=>$a['votes']));
            $out['winning_submission']=$winner>0?(string)($state['submissions'][(string)$winner]??''):'';
            $out['is_tie']=$winner===0&&count($state['tie_candidates']??[])>1;
            unset($out['submissions'],$out['votes'],$out['winner'],$out['tie_candidates']);
        }

        unset($out['vote_tokens'],$out['vote_order'],$out['used']);
        if(isset($out['history'])&&is_array($out['history'])){
            foreach($out['history'] as &$row){
                if(is_array($row))unset($row['submissions'],$row['winner']);
            }
            unset($row);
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
            if($phase==='writing'){
                $state['submissions']=array_intersect_key($state['submissions']??[],array_fill_keys(array_map('strval',$ids),true));
                if(count($state['submissions'])<2){
                    return $this->finishWithoutVote($state,'زمان نوشتن تمام شد، اما پاسخ کافی برای رأی‌گیری ثبت نشد.');
                }
                $action='start_vote';
            }elseif($phase==='voting'){
                $action='resolve';
            }else{
                throw new RuntimeException('این مرحله پایان خودکار ندارد.');
            }
        }

        if($action==='start_round'){
            $this->requireHost($room,$actor);
            if((int)$state['round_no']>=(int)$state['max_rounds']){
                $state['phase']='finished';
                $state['deadline']=0;
                return ['state'=>$state,'message'=>'بازی پایان یافت.'];
            }
            $state['round_no']++;
            $row=$content->randomSafe('complete_sentence','prompt','',$state['used']??[],false);
            if(!$row){
                $state['used']=[];
                $row=$content->randomSafe('complete_sentence','prompt','',[],false);
            }
            $state['prompt']=$row['title']??'اگر امروز رئیس دنیا بودم...';
            if($row)$state['used'][]=(int)$row['id'];
            $state['phase']='writing';
            $state['deadline']=time()+(int)$state['write_time'];
            $state['submissions']=[];
            $state['vote_tokens']=[];
            $state['vote_order']=[];
            $state['votes']=[];
            $state['winner']=0;
            $state['tie_candidates']=[];
            $state['round_outcome']='';
            return ['state'=>$state,'message'=>'جمله جدید نمایش داده شد.'];
        }

        if($action==='submit'){
            $this->requirePlayer($players,$uid);
            if(($state['phase']??'')!=='writing')throw new RuntimeException('زمان نوشتن نیست.');
            $text=clean_text((string)($payload['text']??''),240);
            if($text==='')throw new RuntimeException('پاسخ خالی است.');
            $state['submissions'][(string)$uid]=$text;
            return ['state'=>$state,'message'=>'پاسخ شما ثبت شد.'];
        }

        if($action==='start_vote'){
            $this->requireHost($room,$actor);
            if(($state['phase']??'')!=='writing')throw new RuntimeException('مرحله نوشتن فعال نیست.');
            $state['submissions']=array_intersect_key($state['submissions']??[],array_fill_keys(array_map('strval',$ids),true));
            if(count($state['submissions'])<2){
                if((int)($state['deadline']??0)>0&&(int)$state['deadline']<=time()){
                    return $this->finishWithoutVote($state,'پاسخ کافی برای رأی‌گیری ثبت نشد.');
                }
                throw new RuntimeException('برای رأی‌گیری حداقل دو پاسخ لازم است.');
            }
            $state['phase']='voting';
            $state['deadline']=time()+(int)$state['vote_time'];
            $state['vote_tokens']=[];
            foreach(array_keys($state['submissions']) as $owner){
                do{$token=random_token(8);}while(isset($state['vote_tokens'][$token]));
                $state['vote_tokens'][$token]=(int)$owner;
            }
            $state['vote_order']=array_keys($state['vote_tokens']);
            shuffle($state['vote_order']);
            return ['state'=>$state,'message'=>'رأی‌گیری ناشناس شروع شد.'];
        }

        if($action==='vote'){
            $this->requirePlayer($players,$uid);
            if(($state['phase']??'')!=='voting')throw new RuntimeException('رأی‌گیری فعال نیست.');
            if(isset($state['votes'][(string)$uid]))throw new RuntimeException('رأی شما قبلاً ثبت شده است.');
            $token=clean_text((string)($payload['token']??''),40);
            $target=(int)($state['vote_tokens'][$token]??0);
            if(!$target||$target===$uid||!isset($state['submissions'][(string)$target]))throw new RuntimeException('انتخاب نامعتبر است.');
            $state['votes'][(string)$uid]=$target;
            return ['state'=>$state,'message'=>'رأی ثبت شد.'];
        }

        if($action==='resolve'){
            $this->requireHost($room,$actor);
            $active=array_fill_keys(array_map('strval',$ids),true);
            $validVotes=[];
            foreach($state['votes']??[] as $voter=>$target){
                $target=(int)$target;
                if(isset($active[(string)$voter],$active[(string)$target],$state['submissions'][(string)$target])&&(int)$voter!==$target){
                    $validVotes[(string)$voter]=$target;
                }
            }
            $state['votes']=$validVotes;
            $counts=array_count_values(array_values($validVotes));
            arsort($counts);
            $winner=0;
            $ties=[];
            if($counts){
                $max=max($counts);
                $ties=array_map('intval',array_keys(array_filter($counts,static fn($v)=>$v===$max)));
                if(count($ties)===1)$winner=$ties[0];
            }
            if($winner)$this->addScore($state,$winner,10);
            foreach($counts as $pid=>$count)$this->addScore($state,(int)$pid,(int)$count);
            $state['phase']='result';
            $state['deadline']=0;
            $state['winner']=$winner;
            $state['tie_candidates']=$ties;
            $state['round_outcome']=$winner>0?'winner':($ties?'tie':'no_votes');
            $state['history'][]=[
                'prompt'=>$state['prompt'],'winner'=>$winner,'submissions'=>$state['submissions'],
                'submission_count'=>count($state['submissions']),'vote_count'=>count($validVotes),
            ];
            return ['state'=>$state,'message'=>$winner?'نتیجه رأی‌گیری مشخص شد.':($ties?'رأی‌ها مساوی شد؛ این دور برنده قطعی ندارد.':'رأی معتبری ثبت نشد.')];
        }

        if($action==='finish_game'){
            $this->requireHost($room,$actor);
            $state['phase']='finished';
            $state['deadline']=0;
            return ['state'=>$state,'message'=>'بازی پایان یافت.'];
        }
        throw new RuntimeException('عملیات نامعتبر است.');
    }

    private function finishWithoutVote(array $state,string $message): array
    {
        $state['phase']='result';
        $state['deadline']=0;
        $state['winner']=0;
        $state['tie_candidates']=[];
        $state['round_outcome']='not_enough_submissions';
        $state['history'][]=[
            'prompt'=>$state['prompt'],'winner'=>0,'submissions'=>$state['submissions']??[],
            'submission_count'=>count($state['submissions']??[]),'vote_count'=>0,
        ];
        return ['state'=>$state,'message'=>$message];
    }
}
