<?php
declare(strict_types=1);

final class NameFamilyGame extends AbstractGameModule
{
    public function __construct(string $slug = 'name_family') {}

    public function start(array $room, array $players, array $settings, ContentService $content): array
    {
        $ids = $this->playerIds($players);
        $scores = array_fill_keys(array_map('strval',$ids),0);
        $categories = $this->parseCategories((string)($settings['categories'] ?? ''));
        $letters=['ا','ب','پ','ت','ج','چ','ح','خ','د','ر','ز','س','ش','ص','ط','ع','ف','ق','ک','گ','ل','م','ن','و','ه','ی'];
        $roundTime=max(15,(int)($settings['round_time'] ?? 90));
        $letter=$letters[array_rand($letters)];
        return [
            // v2.2.4: starting the room must start round one immediately.  The old
            // intermediate `between` state made the UI look as if the game had
            // started while no playable round existed yet.
            'phase'=>'playing','round_no'=>1,'max_rounds'=>(int)($settings['rounds_count'] ?? 5),
            'round_time'=>$roundTime,'categories'=>$categories,'letter'=>$letter,'deadline'=>time()+$roundTime,
            'finish_enabled'=>(int)($settings['finish_enabled']??1),'finish_grace'=>(int)($settings['finish_grace']??10),
            'first_finisher_bonus'=>(int)($settings['first_finisher_bonus']??5),'scoring_mode'=>$settings['scoring_mode']??'auto','word_validation_mode'=>$settings['word_validation_mode']??'local',
            'first_finisher'=>0,'first_bonus_applied'=>0,'pending_first_bonus'=>0,'submissions'=>[],'round_scores'=>[],'validation'=>[],
            'scores'=>$scores,'history'=>[],'sound_event'=>'round_start','sound_nonce'=>time()
        ];
    }

    public function view(array $state, array $room, array $players, array $viewer): array
    {
        $uid=(string)$viewer['id'];$out=$state;
        if (($state['phase'] ?? '') === 'playing') $out['submissions'] = isset($state['submissions'][$uid]) ? [$uid=>$state['submissions'][$uid]] : [];
        return $out;
    }

    public function action(string $action, array $payload, array $state, array $room, array $players, array $actor, ContentService $content): array
    {
        $uid=(int)$actor['id'];
        if ($action==='start_round') {
            $this->requireHost($room,$actor);
            if ($this->finishIfRounds($state)) return ['state'=>$state,'message'=>'بازی پایان یافت.'];
            $letters=['ا','ب','پ','ت','ج','چ','ح','خ','د','ر','ز','س','ش','ص','ط','ع','ف','ق','ک','گ','ل','م','ن','و','ه','ی'];
            $letter=clean_text((string)($payload['letter'] ?? ''),3);
            if ($letter==='' || !in_array($letter,$letters,true)) $letter=$letters[array_rand($letters)];
            $state['round_no']=(int)$state['round_no']+1;$state['letter']=$letter;$state['phase']='playing';
            $state['deadline']=time()+(int)$state['round_time'];$state['submissions']=[];$state['round_scores']=[];$state['validation']=[];
            $state['first_finisher']=0;$state['first_bonus_applied']=0;$state['pending_first_bonus']=0;
            return ['state'=>$state,'message'=>'دور جدید با حرف «'.$letter.'» شروع شد.'];
        }
        if ($action==='submit') {
            $this->requirePlayer($players,$uid);if (($state['phase'] ?? '')!=='playing') throw new RuntimeException('زمان ثبت پاسخ نیست.');
            $answers=[];foreach ($state['categories'] as $cat) $answers[$cat]=clean_text((string)($payload['answers'][$cat] ?? ''),80);
            $state['submissions'][(string)$uid]=$answers;return ['state'=>$state,'message'=>'پاسخ‌ها ذخیره شد.'];
        }
        if($action==='finish_signal'){
            $this->requirePlayer($players,$uid);if(($state['phase']??'')!=='playing')throw new RuntimeException('دور فعالی وجود ندارد.');if(!(int)$state['finish_enabled'])throw new RuntimeException('گزینه «تمام کردم» در این اتاق غیرفعال است.');
            $saved=$state['submissions'][(string)$uid]??[];$filled=count(array_filter($saved,static fn($v)=>trim((string)$v)!==''));$min=max(1,min(count($state['categories']),(int)ceil(count($state['categories'])/2)));if($filled<$min)throw new RuntimeException('برای «تمام کردم» حداقل '.fa_digits($min).' پاسخ را کامل کنید.');
            if(!(int)$state['first_finisher']){
                $state['first_finisher']=$uid;$grace=max(0,(int)$state['finish_grace']);$state['deadline']=min((int)$state['deadline'],time()+$grace);
                $bonus=max(0,(int)$state['first_finisher_bonus']);$state['pending_first_bonus']=$bonus;
                return ['state'=>$state,'message'=>$this->playerName($players,$uid).' تمام کرد؛ '.fa_digits($grace).' ثانیه فرصت اضافه باقی مانده است.'];
            }
            return ['state'=>$state,'message'=>'درخواست پایان قبلاً ثبت شده است.'];
        }
        if ($action==='finish_round'||$action==='timeout') {
            if($action==='finish_round')$this->requireHost($room,$actor);
            if (($state['phase'] ?? '')!=='playing') throw new RuntimeException('دور فعالی وجود ندارد.');
            $validator=new WordValidationService();
            $validation=$validator->validateBatch((string)$state['letter'],$state['categories'],$state['submissions'],'local');
            $serverValidation=is_array($payload['_server_validation']??null)?$payload['_server_validation']:[];
            $expectedFingerprint=$validator->fingerprint((string)$state['letter'],$state['categories'],$state['submissions']);
            if(($state['word_validation_mode']??'local')==='ai_assist'
                && isset($serverValidation['fingerprint'],$serverValidation['result'])
                && is_string($serverValidation['fingerprint'])
                && hash_equals($expectedFingerprint,$serverValidation['fingerprint'])
                && is_array($serverValidation['result'])){
                $validation=$serverValidation['result'];
            }
            $scores=[];$manual=($state['scoring_mode']??'auto')==='manual';
            foreach ($state['submissions'] as $playerId=>$answers) {
                $total=0;$breakdown=[];
                foreach ($state['categories'] as $cat) {
                    $answer=trim((string)($answers[$cat] ?? ''));$norm=normalize_answer($answer);$valid=!empty($validation[(string)$playerId][$cat]['valid']);
                    if($manual){$pts=0;} elseif (!$valid) {$pts=0;} else {
                        $duplicates=0;foreach ($state['submissions'] as $oid=>$oa) if ((string)$oid!==(string)$playerId && normalize_answer((string)($oa[$cat] ?? ''))===$norm) $duplicates++;
                        $pts=$duplicates>0?5:10;
                    }
                    $breakdown[$cat]=$pts;$total+=$pts;
                }
                $scores[(string)$playerId]=['total'=>$total,'breakdown'=>$breakdown];$this->addScore($state,(int)$playerId,$total);
            }
            $ff=(int)($state['first_finisher']??0);$bonus=(int)($state['pending_first_bonus']??0);if($ff&&$bonus&&((int)($scores[(string)$ff]['total']??0)>0)){$this->addScore($state,$ff,$bonus);$scores[(string)$ff]['total']+=$bonus;$scores[(string)$ff]['first_finisher_bonus']=$bonus;$state['first_bonus_applied']=$bonus;}
            $state['validation']=$validation;$state['round_scores']=$scores;$state['history'][]=['round'=>$state['round_no'],'letter'=>$state['letter'],'scores'=>$scores,'first_finisher'=>$ff,'first_bonus'=>$state['first_bonus_applied']??0];
            $state['phase']='review';$state['deadline']=0;return ['state'=>$state,'message'=>'امتیازهای دور محاسبه شد؛ میزبان یا داور می‌تواند آن‌ها را اصلاح کند.'];
        }
        if($action==='adjust_round_score'){
            $this->requireHost($room,$actor);if(($state['phase']??'')!=='review')throw new RuntimeException('اصلاح امتیاز فقط در مرحله بررسی ممکن است.');
            $target=(string)(int)($payload['target']??0);$category=(string)($payload['category']??'');$points=(int)($payload['points']??0);
            if(!isset($state['round_scores'][$target]['breakdown'][$category])||!in_array($points,[0,5,10],true))throw new RuntimeException('اطلاعات امتیاز نامعتبر است.');
            $old=(int)$state['round_scores'][$target]['breakdown'][$category];$delta=$points-$old;$state['round_scores'][$target]['breakdown'][$category]=$points;$state['round_scores'][$target]['total']+=$delta;$this->addScore($state,(int)$target,$delta);
            $last=count($state['history'])-1;if($last>=0)$state['history'][$last]['scores']=$state['round_scores'];
            return ['state'=>$state,'message'=>'امتیاز پاسخ اصلاح شد.'];
        }
        if ($action==='next_round') {
            $this->requireHost($room,$actor);if (($state['phase'] ?? '')!=='review') throw new RuntimeException('ابتدا دور فعلی را تمام کنید.');
            if ($this->finishIfRounds($state)) return ['state'=>$state,'message'=>'بازی پایان یافت.'];$state['phase']='between';return ['state'=>$state,'message'=>'برای دور بعد آماده شوید.'];
        }
        if ($action==='finish_game') {$this->requireHost($room,$actor);$state['phase']='finished';return ['state'=>$state,'message'=>'بازی پایان یافت.'];}
        throw new RuntimeException('عملیات نامعتبر است.');
    }

    /** @return list<string> */
    private function parseCategories(string $raw): array
    {
        $fallback=['اسم','فامیل','شهر','کشور','غذا','حیوان','رنگ','اشیا'];
        $parts=preg_split('/[،,\r\n]+/u',$raw)?:[];
        $seen=[];$categories=[];
        foreach($parts as $part){
            $name=clean_text(trim((string)$part),40);
            $key=normalize_answer($name);
            if($name===''||isset($seen[$key]))continue;
            $seen[$key]=true;$categories[]=$name;
            if(count($categories)>=16)break;
        }
        return $categories?:$fallback;
    }
}
