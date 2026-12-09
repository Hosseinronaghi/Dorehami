<?php
declare(strict_types=1);

final class GameActionGuard
{
    public static function independent(string $action): bool
    {
        return in_array($action,['submit','answer','vote','ask','guess','night_action','day_vote','spy_guess'],true);
    }

    public static function scope(array $session,array $state): string
    {
        return (string)($state['_action_scope']??hash('sha256',json_encode([(int)$session['id'],$state['phase']??'',(int)($state['round_no']??0),(int)($state['turn_no']??0)])));
    }

    public static function validate(array $session,array $state,array $payload,string $action): void
    {
        if((int)($payload['_session_id']??0)!==(int)$session['id'])throw new RuntimeException('جلسه بازی تغییر کرده است؛ وضعیت را تازه کنید.');
        $sameScope=isset($payload['_action_scope'])&&hash_equals(self::scope($session,$state),(string)$payload['_action_scope']);
        if(!isset($payload['_expected_revision'])||((int)$payload['_expected_revision']!==(int)$session['revision']&&(!self::independent($action)||!$sameScope)))throw new RuntimeException('وضعیت بازی تغییر کرده است؛ دوباره تلاش کنید.');
        if($action==='timeout'&&((int)($state['deadline']??0)<=0||(int)$state['deadline']>time()))throw new RuntimeException('زمان مرحله فعلی هنوز تمام نشده است.');
    }

    public static function duplicate(PDO $pdo,int $session,int $actor,string $request,string $action): bool
    {
        if(!preg_match('/^[A-Za-z0-9_-]{8,100}$/D',$request))throw new RuntimeException('شناسه درخواست معتبر نیست؛ صفحه را تازه کنید.');
        $stmt=$pdo->prepare('SELECT action_name FROM game_action_requests WHERE session_id=? AND actor_user_id=? AND request_id=? LIMIT 1');
        $stmt->execute([$session,$actor,$request]);$previous=$stmt->fetchColumn();
        if($previous!==false&&$previous!==$action)throw new RuntimeException('شناسه درخواست برای عملیات دیگری استفاده شده است.');
        return $previous!==false;
    }

    public static function record(PDO $pdo,int $session,int $actor,string $request,string $action): void
    {
        $pdo->prepare('INSERT INTO game_action_requests(session_id,actor_user_id,request_id,action_name,created_at) VALUES(?,?,?,?,NOW())')->execute([$session,$actor,$request,$action]);
    }
}
