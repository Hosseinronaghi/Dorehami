<?php
declare(strict_types=1);
final class AICache
{
    public function key(string $system,string $user,string $provider='',string $model='',string $task='generic',string $schemaVersion=''): string
    {return hash('sha256',json_encode([$provider,$model,$task,$schemaVersion,$system,$user], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));}
    public function get(string $key): ?array
    {
        try{$st=db()->prepare('SELECT response_json FROM ai_cache WHERE cache_key=? AND expires_at>NOW() LIMIT 1');$st->execute([$key]);$raw=$st->fetchColumn();if($raw===false)return null;$data=json_decode((string)$raw,true);return is_array($data)?$data:null;}catch(Throwable){return null;}
    }
    public function put(string $key,array $data,int $ttl): void
    {
        try{$ttl=max(60,min(86400,$ttl));$expires=date('Y-m-d H:i:s',time()+$ttl);$st=db()->prepare('INSERT INTO ai_cache(cache_key,response_json,expires_at,created_at,updated_at) VALUES(?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE response_json=VALUES(response_json),expires_at=VALUES(expires_at),updated_at=NOW()');$st->execute([$key,json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$expires]);}catch(Throwable $e){app_log($e,'ai_cache');}
    }
    public function cleanup(): void{try{db()->exec('DELETE FROM ai_cache WHERE expires_at<=NOW()');}catch(Throwable){}}
}
