<?php
declare(strict_types=1);

/** Optional assistance only. Local scores and human corrections always remain usable. */
final class AIJudgingQueue
{
    public static function enqueue(int $sessionId,int $roomId,int $revision,array $state): int
    {
        $payload=['session_id'=>$sessionId,'room_id'=>$roomId,'expected_revision'=>$revision,
            'letter'=>$state['letter'],'categories'=>$state['categories'],'submissions'=>$state['submissions'],
            'fingerprint'=>(new WordValidationService())->fingerprint($state['letter'],$state['categories'],$state['submissions'])];
        db()->prepare('INSERT INTO ai_jobs(task,payload_json,status,available_at,created_at,updated_at) VALUES("name_family_review",?,"queued",NOW(),NOW(),NOW())')->execute([encrypt_secret(json_encode_db($payload))]);
        return (int)db()->lastInsertId();
    }

    public static function process(int $maximum=3): array
    {
        $pdo=db();$done=0;$discarded=0;$failed=0;
        $pdo->exec('UPDATE ai_jobs SET status="failed",payload_json="{}",last_error="worker lease expired",updated_at=NOW() WHERE task="name_family_review" AND status="processing" AND locked_at<DATE_SUB(NOW(),INTERVAL 5 MINUTE)');
        for($i=0;$i<max(0,min(5,$maximum));$i++){
            $job=null;
            try{
                $pdo->beginTransaction();
                $st=$pdo->query('SELECT id,payload_json FROM ai_jobs WHERE task="name_family_review" AND status="queued" AND available_at<=NOW() ORDER BY id LIMIT 1 FOR UPDATE');
                $job=$st->fetch();
                if(!$job){$pdo->commit();break;}
                $pdo->prepare('UPDATE ai_jobs SET status="processing",attempts=attempts+1,locked_at=NOW(),updated_at=NOW() WHERE id=?')->execute([$job['id']]);
                $pdo->commit();
                $payload=json_decode(decrypt_secret($job['payload_json']),true,32,JSON_THROW_ON_ERROR);
                if(!is_array($payload)||empty($payload['session_id']))throw new RuntimeException('Invalid review job');
                // Check relevance before paying for an external request. The locked apply checks it again.
                $st=$pdo->prepare('SELECT revision,state_json,status FROM game_sessions WHERE id=?');$st->execute([$payload['session_id']]);$session=$st->fetch();
                $state=$session?json_decode_array($session['state_json']):[];
                $relevant=time()-(int)($state['validation_queued_at']??0)<=120&&$session&&$session['status']==='active'&&(int)$session['revision']===(int)$payload['expected_revision']&&($state['phase']??'')==='review'&&(int)($state['validation_job_id']??0)===(int)$job['id'];
                if($relevant&&setting('ai_judging_queue_enabled','0')==='1'){
                    $result=(new WordValidationService())->validateBatch($payload['letter'],$payload['categories'],$payload['submissions'],'ai_assist');
                    $applied=(new GameEngine())->applyQueuedValidation($payload,$result,(int)$job['id']);
                    if($applied)$done++;else $discarded++;
                }else $discarded++;
                $pdo->prepare('UPDATE ai_jobs SET status="done",payload_json="{}",result_json=NULL,updated_at=NOW() WHERE id=?')->execute([$job['id']]);
            }catch(Throwable $e){
                if($pdo->inTransaction())$pdo->rollBack();$failed++;
                if($job)$pdo->prepare('UPDATE ai_jobs SET status="failed",payload_json="{}",last_error=?,updated_at=NOW() WHERE id=?')->execute([$e::class,$job['id']]);
                app_log($e::class,'ai_review_worker');
            }
        }
        return compact('done','discarded','failed');
    }
}
