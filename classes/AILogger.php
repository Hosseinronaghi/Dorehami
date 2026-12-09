<?php
declare(strict_types=1);
final class AILogger
{
    public function write(string $provider,string $model,string $task,string $status,int $latencyMs=0,string $error=''): void
    {
        try{$st=db()->prepare('INSERT INTO ai_logs(provider,model,task,status,latency_ms,error_message,created_at) VALUES(?,?,?,?,?,?,NOW())');$st->execute([clean_text($provider,30),clean_text($model,120),clean_text($task,80),clean_text($status,20),max(0,$latencyMs),$error!==''?clean_text(redact_diagnostic($error),500):null]);}catch(Throwable $e){app_log($e,'ai_log');}
    }
}
