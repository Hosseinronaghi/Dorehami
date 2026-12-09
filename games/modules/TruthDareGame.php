<?php
declare(strict_types=1);

final class TruthDareGame extends AbstractGameModule
{
    public function __construct(string $slug = 'truth_dare') {}

    /** @return list<string> */
    private function parseCustom(string $text): array
    {
        $parts=preg_split('/[\r\n،,]+/u',$text)?:[];
        return array_values(array_unique(array_filter(array_map(
            static fn($item)=>clean_text(trim((string)$item),300),
            $parts
        ))));
    }

    public function start(array $room,array $players,array $settings,ContentService $content): array
    {
        $ids=$this->playerIds($players);
        $truths=$this->parseCustom((string)($settings['custom_truths']??''));
        $dares=$this->parseCustom((string)($settings['custom_dares']??''));
        if(($settings['content_mode']??'bank')==='custom'&&(!$truths||!$dares)){
            throw new RuntimeException('در حالت «فقط دستی»، دست‌کم یک حقیقت و یک جرأت وارد کنید.');
        }
        return [
            'phase'=>'ready','selection_mode'=>$settings['selection_mode']??'wheel',
            'level'=>$settings['level']??'normal','adult_enabled'=>(int)($settings['adult_enabled']??0),
            'content_mode'=>$settings['content_mode']??'bank','custom_truths'=>$truths,'custom_dares'=>$dares,
            'skip_penalty'=>(int)($settings['skip_penalty']??2),'turn_time'=>(int)($settings['turn_time']??120),
            'current_player'=>0,'last_players'=>[],'selection_queue'=>[],'type'=>'','challenge'=>'',
            'deadline'=>0,'scores'=>array_fill_keys(array_map('strval',$ids),0),'turn_no'=>0,'round_no'=>0,
            'max_rounds'=>(int)($settings['rounds_count']??10),'history'=>[],'used_content'=>[],
        ];
    }

    public function view(array $state,array $room,array $players,array $viewer): array
    {
        $out=$state;
        unset($out['custom_truths'],$out['custom_dares'],$out['used_content'],$out['selection_queue']);
        return $out;
    }

    public function action(string $action,array $payload,array $state,array $room,array $players,array $actor,ContentService $content): array
    {
        $ids=$this->playerIds($players);
        $uid=(int)$actor['id'];
        if($action==='timeout'){
            $this->requireHost($room,$actor);
            if(($state['phase']??'')!=='challenge')throw new RuntimeException('این مرحله پایان خودکار ندارد.');
            $action='skip';
        }
        if($action==='spin'){
            $this->requireHost($room,$actor);
            if(!in_array($state['phase']??'',['ready','result'],true))throw new RuntimeException('ابتدا چالش فعلی را تمام کنید.');
            if(count($ids)<2)throw new RuntimeException('برای ادامه حداقل دو بازیکن متصل لازم است.');
            if((int)$state['turn_no']>=(int)$state['max_rounds']){
                $state['phase']='finished';$state['deadline']=0;
                return ['state'=>$state,'message'=>'بازی پایان یافت.'];
            }
            $state['turn_no']++;
            $state['round_no']=$state['turn_no'];
            $state['current_player']=$this->pickPlayer($state,$ids);
            $state['last_players'][]=$state['current_player'];
            $state['last_players']=array_slice(array_values($state['last_players']),-2);
            $type=in_array(($payload['type']??''),['truth','dare'],true)?(string)$payload['type']:(random_int(0,1)?'truth':'dare');
            $state['type']=$type;
            $level=$state['adult_enabled']?($state['level']??'normal'):(($state['level']??'normal')==='adult'?'normal':$state['level']);
            $customPool=$type==='truth'?($state['custom_truths']??[]):($state['custom_dares']??[]);
            $mode=(string)($state['content_mode']??'bank');
            $useCustom=(bool)$customPool&&($mode==='custom'||($mode==='mixed'&&random_int(0,1)===1));
            $row=null;
            if(!$useCustom){
                $row=$content->randomSafe('truth_dare',$type,(string)$level,$state['used_content']??[],(bool)$state['adult_enabled']);
                if(!$row){
                    $state['used_content']=[];
                    $row=$content->randomSafe('truth_dare',$type,(string)$level,[],(bool)$state['adult_enabled']);
                }
            }
            if($row)$state['used_content'][]=(int)$row['id'];
            $fallback=$type==='truth'
                ?'آخرین باری که از ته دل خندیدی چه زمانی بود؟'
                :'برای ده ثانیه ادای یک مجری تلویزیونی را دربیاور.';
            $state['challenge']=$useCustom
                ?(string)$customPool[array_rand($customPool)]
                :(string)($row['title']??($customPool?$customPool[array_rand($customPool)]:$fallback));
            $state['phase']='challenge';
            $state['deadline']=time()+(int)$state['turn_time'];
            return ['state'=>$state,'message'=>'بازیکن و چالش انتخاب شدند.'];
        }
        if($action==='complete'){
            if($uid!==(int)$state['current_player']&&!$this->isHost($room,$actor))throw new RuntimeException('فقط بازیکن انتخاب‌شده می‌تواند نتیجه را ثبت کند.');
            $this->addScore($state,(int)$state['current_player'],5);
            $state['history'][]=['player'=>$state['current_player'],'type'=>$state['type'],'challenge'=>$state['challenge'],'result'=>'completed'];
            $state['phase']='result';$state['deadline']=0;
            return ['state'=>$state,'message'=>'انجام چالش ثبت شد.'];
        }
        if($action==='skip'){
            if($uid!==(int)$state['current_player']&&!$this->isHost($room,$actor))throw new RuntimeException('دسترسی ندارید.');
            $this->addScore($state,(int)$state['current_player'],-abs((int)$state['skip_penalty']));
            $state['history'][]=['player'=>$state['current_player'],'type'=>$state['type'],'challenge'=>$state['challenge'],'result'=>'skipped'];
            $state['phase']='result';$state['deadline']=0;
            return ['state'=>$state,'message'=>'چالش رد شد و جریمه اعمال شد.'];
        }
        if($action==='reset'){
            $this->requireHost($room,$actor);
            $state['phase']='ready';$state['challenge']='';$state['current_player']=0;$state['deadline']=0;
            return ['state'=>$state,'message'=>'برای انتخاب بعدی آماده است.'];
        }
        if($action==='finish_game'){
            $this->requireHost($room,$actor);
            $state['phase']='finished';$state['deadline']=0;
            return ['state'=>$state,'message'=>'بازی پایان یافت.'];
        }
        throw new RuntimeException('عملیات نامعتبر است.');
    }

    /** @param list<int> $ids */
    private function pickPlayer(array &$state,array $ids): int
    {
        if(($state['selection_mode']??'wheel')==='wheel'){
            $queue=array_values(array_filter(
                array_map('intval',$state['selection_queue']??[]),
                static fn($id)=>in_array($id,$ids,true)
            ));
            if(!$queue){
                $queue=$this->shuffled($ids);
                $last=(int)($state['last_players'][count($state['last_players'])-1]??0);
                if(count($queue)>1&&$queue[0]===$last){
                    [$queue[0],$queue[1]]=[$queue[1],$queue[0]];
                }
            }
            $chosen=(int)array_shift($queue);
            $state['selection_queue']=$queue;
            return $chosen;
        }
        $last=(int)($state['last_players'][count($state['last_players'])-1]??0);
        $pool=array_values(array_filter($ids,static fn($id)=>(int)$id!==$last));
        if(!$pool)$pool=$ids;
        return (int)$pool[array_rand($pool)];
    }
}
