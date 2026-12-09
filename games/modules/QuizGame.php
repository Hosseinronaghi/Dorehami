<?php
declare(strict_types=1);

final class QuizGame extends AbstractGameModule
{
    public function __construct(string $slug = 'quiz') {}
    public function start(array $room,array $players,array $settings,ContentService $content): array
    {
        $ids=$this->playerIds($players);return ['phase'=>'between','round_no'=>0,'max_rounds'=>(int)($settings['rounds_count']??10),'question_time'=>(int)($settings['question_time']??30),'category'=>$settings['category']??'general','speed_bonus'=>(int)($settings['speed_bonus']??1),'question'=>'','options'=>[],'correct'=>'','answers'=>[],'deadline'=>0,'scores'=>array_fill_keys(array_map('strval',$ids),0),'used'=>[],'history'=>[]];
    }
    public function view(array $state,array $room,array $players,array $viewer): array
    {
        $out=$state;$uid=(string)(int)$viewer['id'];
        $out['answer_count']=count($state['answers']??[]);
        $out['viewer_answer']=$state['answers'][$uid]['option']??null;
        unset($out['answers'],$out['used']);
        if(isset($out['history'])&&is_array($out['history']))foreach($out['history'] as &$historyRow)if(is_array($historyRow))unset($historyRow['answers']);unset($historyRow);
        if(!in_array($state['phase']??'',['result','finished'],true))unset($out['correct']);
        return $out;
    }
    public function action(string $action,array $payload,array $state,array $room,array $players,array $actor,ContentService $content): array
    {
        $uid=(int)$actor['id'];
        if($action==='timeout'){$this->requireHost($room,$actor);if(($state['phase']??'')!=='question')throw new RuntimeException('این مرحله پایان خودکار ندارد.');$action='reveal';}
        if($action==='start_question'){$this->requireHost($room,$actor);if((int)$state['round_no']>=(int)$state['max_rounds']){$state['phase']='finished';$state['deadline']=0;return ['state'=>$state,'message'=>'کوییز پایان یافت.'];}$row=$content->randomSafe('quiz','question',(string)$state['category'],$state['used']??[],false);if(!$row){$state['used']=[];$row=$content->randomSafe('quiz','question',(string)$state['category'],[],false);}if(!$row)throw new RuntimeException('برای دسته انتخاب‌شده سؤالی ثبت نشده است.');$data=$row['data'];$options=is_array($data['options']??null)?$data['options']:[];$correct=(string)($data['correct']??'');if(count($options)<2||!array_key_exists($correct,$options))throw new RuntimeException('ساختار سؤال انتخاب‌شده ناقص است؛ آن را در مدیریت محتوا اصلاح کنید.');$state['used'][]=(int)$row['id'];$state['round_no']++;$state['question']=$row['title'];$state['options']=$options;$state['correct']=$correct;$state['answers']=[];$state['option_counts']=[];$state['phase']='question';$state['deadline']=time()+(int)$state['question_time'];return ['state'=>$state,'message'=>'سؤال جدید نمایش داده شد.'];}
        if($action==='answer'){$this->requirePlayer($players,$uid);if(($state['phase']??'')!=='question')throw new RuntimeException('سؤال فعالی وجود ندارد.');if(isset($state['answers'][(string)$uid]))throw new RuntimeException('قبلاً پاسخ داده‌اید.');$key=(string)($payload['option']??'');if(!array_key_exists($key,$state['options']))throw new RuntimeException('گزینه نامعتبر است.');$state['answers'][(string)$uid]=['option'=>$key,'time_ms'=>(int)floor(microtime(true)*1000)];return ['state'=>$state,'message'=>'پاسخ ثبت شد.'];}
        if($action==='reveal'){$this->requireHost($room,$actor);if(($state['phase']??'')!=='question')throw new RuntimeException('سؤال فعالی وجود ندارد.');$optionCounts=[];foreach($state['answers'] as $pid=>$ans){$option=(string)($ans['option']??'');$optionCounts[$option]=($optionCounts[$option]??0)+1;if($option===(string)$state['correct']){$points=10;if((int)$state['speed_bonus']){$remaining=max(0,($state['deadline']*1000)-(int)($ans['time_ms']??$state['deadline']*1000));$points+=min(10,(int)ceil(10*$remaining/max(1000,(int)$state['question_time']*1000)));}$this->addScore($state,(int)$pid,$points);}}$state['phase']='result';$state['deadline']=0;$state['option_counts']=$optionCounts;$state['history'][]=['question'=>$state['question'],'correct'=>$state['correct'],'answers'=>$state['answers'],'option_counts'=>$optionCounts];return ['state'=>$state,'message'=>'پاسخ درست نمایش داده شد.'];}
        if($action==='finish_game'){$this->requireHost($room,$actor);$state['phase']='finished';return ['state'=>$state,'message'=>'کوییز پایان یافت.'];}
        throw new RuntimeException('عملیات نامعتبر است.');
    }
}
