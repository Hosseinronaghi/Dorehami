<?php
declare(strict_types=1);

final class GuessMediaGame extends AbstractGameModule
{
    public function __construct(private string $slug = 'guess_image') {}
    public function start(array $room,array $players,array $settings,ContentService $content): array
    {
        $ids=$this->playerIds($players);$clueTypes=array_values(array_intersect(['emoji','description','quote','image'],array_filter(array_map('trim',explode(',',(string)($settings['clue_types']??'emoji,description,quote,image'))))));return ['phase'=>'between','round_no'=>0,'max_rounds'=>(int)($settings['rounds_count']??10),'round_time'=>(int)($settings['round_time']??45),'difficulty'=>$settings['difficulty']??($this->slug==='guess_movie'?'mixed':'normal'),'clue_types'=>$clueTypes?:['emoji','description','quote','image'],'answer_mode'=>$settings['answer_mode']??'title','content'=>[],'answer'=>'','accepted'=>[],'deadline'=>0,'guesses'=>[],'guess_attempts'=>[],'scores'=>array_fill_keys(array_map('strval',$ids),0),'used'=>[],'history'=>[]];
    }
    public function view(array $state,array $room,array $players,array $viewer): array
    {
        $out=$state;
        $out['guess_count']=count($state['guesses']??[]);
        $out['viewer_attempts']=(int)($state['guess_attempts'][(string)(int)$viewer['id']]??0);
        unset($out['guesses'],$out['guess_attempts'],$out['used']);
        if(!in_array($state['phase']??'',['result','finished'],true)){
            unset($out['answer'],$out['accepted'],$out['content']['artist'],$out['content']['title']);
        }
        return $out;
    }
    public function action(string $action,array $payload,array $state,array $room,array $players,array $actor,ContentService $content): array
    {
        $uid=(int)$actor['id'];
        if($action==='timeout'){$this->requireHost($room,$actor);if(($state['phase']??'')!=='guessing')throw new RuntimeException('این مرحله پایان خودکار ندارد.');$action='reveal';}
        if($action==='start_round'){$this->requireHost($room,$actor);if((int)$state['round_no']>=(int)$state['max_rounds']){$state['phase']='finished';return ['state'=>$state,'message'=>'بازی پایان یافت.'];}$row=$this->pickContent($content,$state);if(!$row){$state['used']=[];$row=$this->pickContent($content,$state);}if(!$row)throw new RuntimeException('برای فیلتر انتخاب‌شده محتوایی ثبت نشده است.');$data=$row['data'];$state['used'][]=(int)$row['id'];$state['round_no']++;$state['content']=['title'=>$data['display_title']??'','media_path'=>$data['media_path']??'','clue'=>$data['clue']??$row['body'],'clue_type'=>$data['clue_type']??'text','artist'=>$data['artist']??''];$state['answer']=$data['answer']??$row['title'];$titleAnswers=array_values(array_filter(array_merge([$state['answer']],is_array($data['accepted']??null)?$data['accepted']:[])));$artist=trim((string)($data['artist']??''));if($this->slug==='guess_song'&&($state['answer_mode']??'title')==='artist')$state['accepted']=$artist!==''?[$artist]:$titleAnswers;elseif($this->slug==='guess_song'&&($state['answer_mode']??'title')==='either')$state['accepted']=array_values(array_unique(array_merge($titleAnswers,$artist!==''?[$artist]:[])));else$state['accepted']=$titleAnswers;$state['phase']='guessing';$state['deadline']=time()+(int)$state['round_time'];$state['guesses']=[];$state['guess_attempts']=[];$state['winner']=0;return ['state'=>$state,'message'=>'مرحله جدید شروع شد.'];}
        if($action==='guess'){$this->requirePlayer($players,$uid);if(($state['phase']??'')!=='guessing')throw new RuntimeException('اکنون زمان حدس نیست.');$guess=clean_text((string)($payload['guess']??''),120);if($guess==='')throw new RuntimeException('حدس خالی پذیرفته نمی‌شود.');$n=(int)($state['guess_attempts'][(string)$uid]??0);if($n>=5)throw new RuntimeException('حداکثر پنج حدس در هر مرحله مجاز است.');$state['guess_attempts'][(string)$uid]=$n+1;$state['guesses'][]=['user_id'=>$uid,'text'=>$guess];$correct=false;foreach($state['accepted'] as $accepted)if(normalize_answer($guess)===normalize_answer((string)$accepted)){$correct=true;break;}if($correct){$bonus=max(0,(int)(($state['deadline']-time())/5));$points=10+$bonus;$this->addScore($state,$uid,$points);$state['winner']=$uid;$state['phase']='result';$state['deadline']=0;$state['history'][]=['round'=>$state['round_no'],'answer'=>$state['answer'],'winner'=>$uid,'points'=>$points];return ['state'=>$state,'message'=>'پاسخ درست بود!'];}return ['state'=>$state,'message'=>'حدس ثبت شد.'];}
        if($action==='reveal'){$this->requireHost($room,$actor);if(($state['phase']??'')!=='guessing')throw new RuntimeException('مرحله حدس فعال نیست.');$state['phase']='result';$state['deadline']=0;$state['history'][]=['round'=>$state['round_no'],'answer'=>$state['answer'],'winner'=>0,'points'=>0];return ['state'=>$state,'message'=>'پاسخ نمایش داده شد.'];}
        if($action==='finish_game'){$this->requireHost($room,$actor);$state['phase']='finished';return ['state'=>$state,'message'=>'بازی پایان یافت.'];}
        throw new RuntimeException('عملیات نامعتبر است.');
    }

    private function pickContent(ContentService $content,array $state): ?array
    {
        if($this->slug!=='guess_movie')return $content->randomSafe($this->slug,'challenge',(string)($state['difficulty']??'normal'),$state['used']??[],false);
        $allowed=(array)($state['clue_types']??[]);$used=array_map('intval',$state['used']??[]);$difficulty=(string)($state['difficulty']??'mixed');$candidates=[];
        foreach($content->list('guess_movie','challenge') as $row){$data=json_decode_array((string)($row['content_json']??'{}'));if((int)($row['is_active']??0)!==1||(int)($row['is_adult']??0)===1||in_array((int)$row['id'],$used,true))continue;if($difficulty!=='mixed'&&$difficulty!==''&&(string)($row['level']??'')!==$difficulty)continue;if($allowed&&!in_array((string)($data['clue_type']??'text'),$allowed,true))continue;$row['data']=$data;$candidates[]=$row;}
        return $candidates?$candidates[array_rand($candidates)]:null;
    }
}
