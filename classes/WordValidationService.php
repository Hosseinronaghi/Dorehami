<?php
declare(strict_types=1);

final class WordValidationService
{
    public function fingerprint(string $letter, array $categories, array $submissions): string
    {
        return hash('sha256', json_encode(
            ['letter'=>$letter, 'categories'=>array_values($categories), 'submissions'=>$submissions],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));
    }

    public function validateBatch(string $letter,array $categories,array $submissions,string $mode='local'): array
    {
        $result=[];
        foreach($submissions as $playerId=>$answers){
            foreach($categories as $category){
                $answer=trim((string)($answers[$category]??''));
                $valid=$answer!=='' && str_starts_with(normalize_answer($answer),normalize_answer($letter));
                $result[(string)$playerId][$category]=['valid'=>$valid,'source'=>'local','note'=>$valid?'':'خالی است یا با حرف دور آغاز نمی‌شود.'];
            }
        }
        if($mode!=='ai_assist'||setting('ai_enabled','0')!=='1'||setting('ai_word_validation_enabled','0')!=='1')return $result;
        $items=[];
        foreach($submissions as $playerId=>$answers)foreach($categories as $category){$answer=trim((string)($answers[$category]??''));if($answer!=='')$items[]=['player_id'=>(int)$playerId,'category'=>$category,'answer'=>$answer];}
        if(!$items)return $result;
        try{
            $ai=new AIManager();
            $data=$ai->json(
                'تو کمک‌داور بازی فارسی اسم و فامیل هستی. فقط JSON معتبر برگردان. سخت‌گیر ولی منصف باش. تفاوت ی/ي و ک/ك و نیم‌فاصله را نادیده بگیر. اگر درباره واژه‌ای مطمئن نیستی note را با «نیازمند داوری» شروع کن.',
                json_encode(['task'=>'validate_persian_name_family_answers','language'=>'fa','letter'=>$letter,'items'=>$items,'output'=>['validations'=>[['player_id'=>'int','category'=>'string','valid'=>'boolean','note'=>'string']]]],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                6,
                'name_family_validation',
                true
            );
            foreach(($data['validations']??[]) as $v){$pid=(string)(int)($v['player_id']??0);$cat=(string)($v['category']??'');if(isset($result[$pid][$cat]))$result[$pid][$cat]=['valid'=>!empty($result[$pid][$cat]['valid'])&&($v['valid']??false)===true,'source'=>'ai','note'=>clean_text((string)($v['note']??''),180)];}
        }catch(Throwable $e){app_log($e,'ai_word_validation');return $result;}
        return $result;
    }
}
