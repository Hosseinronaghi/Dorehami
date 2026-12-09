<?php
declare(strict_types=1);
final class AIRateLimiter
{
    /** @return array{available:bool,fail_count:int,circuit_open_until:?string} */
    public function status(string $provider): array
    {
        try{
            $st=db()->prepare('SELECT fail_count,circuit_open_until FROM ai_provider_state WHERE provider=? LIMIT 1');
            $st->execute([$provider]);$row=$st->fetch(PDO::FETCH_ASSOC);
            if(!$row)return ['available'=>true,'fail_count'=>0,'circuit_open_until'=>null];
            $until=$row['circuit_open_until']!==null?(string)$row['circuit_open_until']:null;
            return ['available'=>$until===null||strtotime($until)<=time(),'fail_count'=>(int)$row['fail_count'],'circuit_open_until'=>$until];
        }catch(Throwable){return ['available'=>true,'fail_count'=>0,'circuit_open_until'=>null];}
    }
    public function available(string $provider): bool{return $this->status($provider)['available'];}
    public function success(string $provider): void
    {try{$st=db()->prepare('INSERT INTO ai_provider_state(provider,fail_count,circuit_open_until,updated_at) VALUES(?,0,NULL,NOW()) ON DUPLICATE KEY UPDATE fail_count=0,circuit_open_until=NULL,updated_at=NOW()');$st->execute([$provider]);}catch(Throwable){}}
    public function failure(string $provider,int $httpStatus=0,int $retryAfter=0): void
    {
        try{
            $st=db()->prepare('SELECT fail_count FROM ai_provider_state WHERE provider=? LIMIT 1');$st->execute([$provider]);$n=(int)($st->fetchColumn()?:0)+1;
            // 401/403 are normally configuration/account restrictions. Keep them out of live fallback briefly,
            // but manual admin tests are allowed to bypass this circuit in AIManager::test().
            if(in_array($httpStatus,[401,403],true))$seconds=300;
            elseif($httpStatus===429)$seconds=max(30,min(600,$retryAfter>0?$retryAfter:60));
            else $seconds=$n>=3?120:0;
            $until=$seconds>0?date('Y-m-d H:i:s',time()+$seconds):null;
            $sql='INSERT INTO ai_provider_state(provider,fail_count,circuit_open_until,updated_at) VALUES(?,?,?,NOW()) ON DUPLICATE KEY UPDATE fail_count=VALUES(fail_count),circuit_open_until=VALUES(circuit_open_until),updated_at=NOW()';
            $q=db()->prepare($sql);$q->execute([$provider,$n,$until]);
        }catch(Throwable $e){app_log($e,'ai_rate_limiter');}
    }
    public function reset(?string $provider=null): void
    {
        try{
            if($provider!==null&&$provider!==''){$st=db()->prepare('DELETE FROM ai_provider_state WHERE provider=?');$st->execute([$provider]);}
            else db()->exec('DELETE FROM ai_provider_state');
        }catch(Throwable $e){app_log($e,'ai_rate_limiter_reset');throw $e;}
    }
}
