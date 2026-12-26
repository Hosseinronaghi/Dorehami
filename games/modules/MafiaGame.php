<?php
declare(strict_types=1);

final class MafiaGame extends AbstractGameModule
{
    public function __construct(string $slug = 'mafia') {}

    public function start(array $room,array $players,array $settings,ContentService $content): array
    {
        $ids=$this->playerIds($players);
        $roles=$this->assignRoles($ids,(string)($settings['mode']??'simple'));
        $systemNarrator=($settings['narrator_mode']??'system')==='system';
        return [
            'phase'=>'roles','day'=>0,'round_no'=>1,'max_rounds'=>999,
            'mode'=>$settings['mode']??'simple','narrator_mode'=>$settings['narrator_mode']??'system',
            'vote_mode'=>$settings['vote_mode']??'automatic','day_time'=>(int)($settings['day_time']??180),
            'night_time'=>(int)($settings['night_time']??60),'vote_time'=>(int)($settings['vote_time']??60),
            'mafia_chat'=>(int)($settings['mafia_chat']??1),'roles'=>$roles,'alive'=>$ids,'dead'=>[],
            'night_actions'=>[],'day_votes'=>[],'deadline'=>$systemNarrator?time()+10:0,
            'last_event'=>'نقش‌ها تقسیم شدند.','winner'=>'','investigations'=>[],
            'scores'=>array_fill_keys(array_map('strval',$ids),0),'history'=>[],
        ];
    }

    /** @param list<int> $ids */
    private function assignRoles(array $ids,string $mode): array
    {
        $n=count($ids);
        $mafia=max(1,(int)floor($n/3));
        $pool=array_fill(0,$mafia,'mafia');
        $pool[]='doctor';
        if($n>=5)$pool[]='detective';
        if($mode==='professional'&&$n>=7)$pool[]='sniper';
        if($mode==='professional'&&$n>=8)$pool[]='bodyguard';
        while(count($pool)<$n)$pool[]='citizen';
        shuffle($pool);
        $roles=[];
        foreach($ids as $index=>$id)$roles[(string)$id]=$pool[$index];
        return $roles;
    }

    public function view(array $state,array $room,array $players,array $viewer): array
    {
        $out=$state;
        $uid=(int)$viewer['id'];
        $role=(string)($state['roles'][(string)$uid]??'spectator');
        $out['private_role']=$role;
        $out['private_investigations']=$state['investigations'][(string)$uid]??[];
        $out['viewer_investigated'] = $role === 'detective' && isset($state['night_actions']['detective'][(string)$uid]);
        unset($out['night_actions'],$out['investigations']);

        if(isset($out['history'])&&is_array($out['history'])){
            foreach($out['history'] as &$row){
                if(is_array($row))unset($row['votes']);
            }
            unset($row);
        }

        if(($state['phase']??'')!=='finished'){
            unset($out['roles']);
            if(($state['phase']??'')==='day_vote'){
                $out['day_vote_count']=count($state['day_votes']??[]);
                $out['viewer_day_voted']=isset($state['day_votes'][(string)$uid]);
            }
            unset($out['day_votes']);
            // Mafia must know teammates to avoid an impossible/invalid target,
            // even when the optional night chat itself is disabled.
            if($role==='mafia'){
                $out['private_mafia_ids']=array_values(array_map(
                    'intval',
                    array_keys(array_filter($state['roles']??[],static fn($item)=>$item==='mafia'))
                ));
            }
        }else{
            unset($out['day_votes']);
        }
        return $out;
    }

    public function action(string $action,array $payload,array $state,array $room,array $players,array $actor,ContentService $content): array
    {
        $uid=(int)$actor['id'];
        $alive=array_values(array_map('intval',$state['alive']??[]));
        $role=(string)($state['roles'][(string)$uid]??'');

        if($action==='timeout'){
            $this->requireHost($room,$actor);
            $phase=(string)($state['phase']??'');
            if(in_array($phase,['roles','day_result','night_result','day'],true))$action='advance';
            elseif($phase==='night')$action='resolve_night';
            elseif($phase==='day_vote')$action='resolve_day';
            else throw new RuntimeException('این مرحله پایان خودکار ندارد.');
        }

        if($action==='advance'){
            $this->requireHost($room,$actor);
            $phase=(string)($state['phase']??'');
            $systemNarrator=($state['narrator_mode']??'system')==='system';
            if($phase==='roles'||$phase==='day_result'){
                $state['day']=(int)$state['day']+1;
                $state['phase']='night';
                $state['night_actions']=[];
                $state['deadline']=$systemNarrator?time()+(int)$state['night_time']:0;
                $state['last_event']='شب فرا رسید.';
            }elseif($phase==='night_result'){
                $state['phase']='day';
                $state['day_votes']=[];
                $state['deadline']=$systemNarrator?time()+(int)$state['day_time']:0;
                $state['last_event']='روز آغاز شد؛ گفت‌وگو کنید.';
            }elseif($phase==='day'){
                if(($state['vote_mode']??'automatic')==='manual'){
                    $state['phase']='day_manual';
                    $state['deadline']=0;
                    $state['last_event']='گرداننده باید نتیجه رأی‌گیری را ثبت کند.';
                }else{
                    $state['phase']='day_vote';
                    $state['day_votes']=[];
                    $state['deadline']=$systemNarrator?time()+(int)$state['vote_time']:0;
                    $state['last_event']='رأی‌گیری روز شروع شد.';
                }
            }else{
                throw new RuntimeException('در این مرحله امکان رفتن به مرحله بعد نیست.');
            }
            return ['state'=>$state,'message'=>$state['last_event']];
        }

        if($action==='night_action'){
            if(($state['phase']??'')!=='night')throw new RuntimeException('اکنون شب نیست.');
            if(!in_array($uid,$alive,true))throw new RuntimeException('بازیکن حذف‌شده نمی‌تواند اقدام کند.');
            $target=(int)($payload['target']??0);
            if(!in_array($target,$alive,true))throw new RuntimeException('هدف نامعتبر است.');
            if($role==='mafia'){
                if(($state['roles'][(string)$target]??'')==='mafia')throw new RuntimeException('مافیا نمی‌تواند هم‌تیمی خود را هدف بگیرد.');
                $state['night_actions']['mafia'][(string)$uid]=$target;
            }elseif($role==='doctor'){
                $state['night_actions']['doctor']=$target;
            }elseif($role==='detective'){
                if($target===$uid)throw new RuntimeException('کارآگاه نمی‌تواند خودش را استعلام کند.');
                if(isset($state['night_actions']['detective'][(string)$uid]))throw new RuntimeException('استعلام این شب قبلاً ثبت شده است.');
                $state['night_actions']['detective'][(string)$uid]=$target;
                $isMafia=($state['roles'][(string)$target]??'')==='mafia';
                $state['investigations'][(string)$uid][]=[
                    'day'=>$state['day'],'target'=>$target,'result'=>$isMafia?'mafia':'not_mafia',
                ];
            }elseif($role==='sniper'){
                if($target===$uid)throw new RuntimeException('تک‌تیرانداز نمی‌تواند خودش را هدف بگیرد.');
                $state['night_actions']['sniper']=$target;
            }elseif($role==='bodyguard'){
                if($target===$uid)throw new RuntimeException('محافظ نمی‌تواند خودش را هدف بگیرد.');
                $state['night_actions']['bodyguard']=$target;
            }else{
                throw new RuntimeException('نقش شما اقدام شبانه ندارد.');
            }
            return ['state'=>$state,'message'=>'اقدام شبانه ثبت شد.'];
        }

        if($action==='resolve_night'){
            $this->requireHost($room,$actor);
            if(($state['phase']??'')!=='night')throw new RuntimeException('اکنون شب نیست.');
            $mafiaVotes=[];
            foreach($state['night_actions']['mafia']??[] as $voter=>$target){
                $voter=(int)$voter;$target=(int)$target;
                if(in_array($voter,$alive,true)&&($state['roles'][(string)$voter]??'')==='mafia'
                    &&in_array($target,$alive,true)&&($state['roles'][(string)$target]??'')!=='mafia'){
                    $mafiaVotes[]=$target;
                }
            }
            $kill=0;
            if($mafiaVotes){
                $counts=array_count_values($mafiaVotes);
                arsort($counts);
                $max=max($counts);
                $top=array_keys(array_filter($counts,static fn($value)=>$value===$max));
                if(count($top)===1)$kill=(int)$top[0];
            }
            $doctor=$this->livingRoleHolder($state,'doctor');
            $bodyguard=$this->livingRoleHolder($state,'bodyguard');
            $sniperId=$this->livingRoleHolder($state,'sniper');
            $saved=$doctor>0&&(in_array((int)($state['night_actions']['doctor']??0),$alive,true))?(int)$state['night_actions']['doctor']:0;
            $guarded=$bodyguard>0&&(in_array((int)($state['night_actions']['bodyguard']??0),$alive,true))?(int)$state['night_actions']['bodyguard']:0;
            $deaths=[];
            if($kill&&$kill!==$saved&&$kill!==$guarded)$deaths[]=$kill;
            $sniperTarget=$sniperId>0&&(in_array((int)($state['night_actions']['sniper']??0),$alive,true))?(int)$state['night_actions']['sniper']:0;
            if($sniperTarget){
                if(($state['roles'][(string)$sniperTarget]??'')==='mafia')$deaths[]=$sniperTarget;
                elseif($sniperId!==$saved)$deaths[]=$sniperId;
            }
            $deaths=array_values(array_unique(array_filter($deaths,static fn($id)=>in_array((int)$id,$alive,true))));
            foreach($deaths as $id){
                $state['alive']=array_values(array_filter($state['alive'],static fn($item)=>(int)$item!==(int)$id));
                $state['dead'][]=(int)$id;
            }
            $state['dead']=array_values(array_unique(array_map('intval',$state['dead'])));
            $state['night_actions']=[];
            $state['history'][]=['phase'=>'night','day'=>$state['day'],'deaths'=>$deaths];
            $state['last_event']=$deaths?'در شب '.count($deaths).' نفر از بازی خارج شدند.':'شب بدون تلفات گذشت.';
            if($this->checkWinner($state))return ['state'=>$state,'message'=>'بازی پایان یافت.'];
            $state['phase']='night_result';
            $state['deadline']=($state['narrator_mode']==='system'?time()+6:0);
            return ['state'=>$state,'message'=>$state['last_event']];
        }

        if($action==='day_vote'){
            if(($state['phase']??'')!=='day_vote')throw new RuntimeException('رأی‌گیری فعال نیست.');
            if(!in_array($uid,$alive,true))throw new RuntimeException('شما در بازی فعال نیستید.');
            if(isset($state['day_votes'][(string)$uid]))throw new RuntimeException('رأی شما قبلاً ثبت شده است.');
            $target=(int)($payload['target']??0);
            if(!in_array($target,$alive,true)||$target===$uid)throw new RuntimeException('رأی نامعتبر است.');
            $state['day_votes'][(string)$uid]=$target;
            return ['state'=>$state,'message'=>'رأی ثبت شد.'];
        }

        if($action==='resolve_day'){
            $this->requireHost($room,$actor);
            if(($state['phase']??'')!=='day_vote')throw new RuntimeException('رأی‌گیری فعال نیست.');
            $validVotes=[];
            foreach($state['day_votes']??[] as $voter=>$target){
                $voter=(int)$voter;$target=(int)$target;
                if(in_array($voter,$alive,true)&&in_array($target,$alive,true)&&$voter!==$target)$validVotes[(string)$voter]=$target;
            }
            $state['day_votes']=$validVotes;
            $votes=array_values($validVotes);
            $target=0;
            if($votes){
                $counts=array_count_values($votes);
                arsort($counts);
                $max=max($counts);
                $top=array_map('intval',array_keys(array_filter($counts,static fn($value)=>$value===$max)));
                if(count($top)>1){
                    $state['day_votes']=[];
                    $state['deadline']=($state['narrator_mode']==='system')?time()+max(20,min(45,(int)$state['vote_time'])):0;
                    $state['last_event']='رأی مساوی شد؛ رأی‌گیری مجدد آغاز شد.';
                    return ['state'=>$state,'message'=>$state['last_event']];
                }
                $target=$top[0];
            }
            if($target){
                $state['alive']=array_values(array_filter($state['alive'],static fn($item)=>(int)$item!==$target));
                $state['dead']=array_values(array_unique(array_merge(array_map('intval',$state['dead']??[]),[$target])));
                $state['last_event']=$this->playerName($players,$target).' با رأی جمع حذف شد.';
            }else{
                $state['last_event']='کسی حذف نشد.';
            }
            $state['history'][]=['phase'=>'day_vote','day'=>$state['day'],'eliminated'=>$target,'votes'=>$validVotes];
            if($this->checkWinner($state))return ['state'=>$state,'message'=>'بازی پایان یافت.'];
            $state['phase']='day_result';
            $state['deadline']=($state['narrator_mode']==='system'?time()+6:0);
            return ['state'=>$state,'message'=>$state['last_event']];
        }

        if($action==='manual_eliminate'){
            $this->requireHost($room,$actor);
            if(($state['phase']??'')!=='day_manual')throw new RuntimeException('ثبت دستی نتیجه در این مرحله فعال نیست.');
            $target=(int)($payload['target']??0);
            if($target&&!in_array($target,$alive,true))throw new RuntimeException('بازیکن نامعتبر است.');
            if($target){
                $state['alive']=array_values(array_filter($state['alive'],static fn($item)=>(int)$item!==$target));
                $state['dead']=array_values(array_unique(array_merge(array_map('intval',$state['dead']??[]),[$target])));
                $state['last_event']=$this->playerName($players,$target).' با تصمیم گرداننده حذف شد.';
            }else{
                $state['last_event']='گرداننده اعلام کرد کسی حذف نشد.';
            }
            $state['history'][]=['phase'=>'day_manual','day'=>$state['day'],'eliminated'=>$target];
            if($this->checkWinner($state))return ['state'=>$state,'message'=>'بازی پایان یافت.'];
            $state['phase']='day_result';
            $state['deadline']=($state['narrator_mode']==='system'?time()+6:0);
            return ['state'=>$state,'message'=>$state['last_event']];
        }

        if($action==='finish_game'){
            $this->requireHost($room,$actor);
            $state['phase']='finished';
            $state['deadline']=0;
            $state['winner']='manual';
            return ['state'=>$state,'message'=>'بازی توسط میزبان پایان یافت.'];
        }
        throw new RuntimeException('عملیات نامعتبر است.');
    }

    private function livingRoleHolder(array $state,string $role): int
    {
        $alive=array_map('intval',$state['alive']??[]);
        foreach($state['roles']??[] as $id=>$assigned){
            if($assigned===$role&&in_array((int)$id,$alive,true))return (int)$id;
        }
        return 0;
    }

    private function checkWinner(array &$state): bool
    {
        $mafia=0;$citizens=0;
        foreach($state['alive']??[] as $id){
            if(($state['roles'][(string)$id]??'')==='mafia')$mafia++;
            else $citizens++;
        }
        if($mafia===0){
            $state['winner']='citizens';
            foreach($state['roles']??[] as $id=>$role)if($role!=='mafia')$this->addScore($state,(int)$id,10);
            $state['phase']='finished';$state['deadline']=0;
            return true;
        }
        if($mafia>=$citizens){
            $state['winner']='mafia';
            foreach($state['roles']??[] as $id=>$role)if($role==='mafia')$this->addScore($state,(int)$id,10);
            $state['phase']='finished';$state['deadline']=0;
            return true;
        }
        return false;
    }

    public function afterDeparture(array &$state,int $userId=0): void
    {
        if($userId>0){
            unset($state['day_votes'][(string)$userId]);
            $state['day_votes']=array_filter($state['day_votes']??[],static fn($target)=>(int)$target!==$userId);
            unset($state['night_actions']['mafia'][(string)$userId]);
            if(isset($state['night_actions']['mafia'])){
                $state['night_actions']['mafia']=array_filter($state['night_actions']['mafia'],static fn($target)=>(int)$target!==$userId);
            }
            $role=(string)($state['roles'][(string)$userId]??'');
            if(in_array($role,['doctor','sniper','bodyguard'],true))unset($state['night_actions'][$role]);
            foreach(['doctor','sniper','bodyguard'] as $action){
                if((int)($state['night_actions'][$action]??0)===$userId)unset($state['night_actions'][$action]);
            }
            unset($state['night_actions']['detective'][(string)$userId]);
            if(isset($state['night_actions']['detective'])){
                $state['night_actions']['detective']=array_filter($state['night_actions']['detective'],static fn($target)=>(int)$target!==$userId);
            }
        }
        if(($state['phase']??'')!=='finished')$this->checkWinner($state);
    }
}
