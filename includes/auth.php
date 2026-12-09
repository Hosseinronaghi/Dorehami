<?php
declare(strict_types=1);

function current_user(bool $refresh = false): ?array
{
    static $cache = null;
    static $loaded = false;
    if ($refresh) { $cache = null; $loaded = false; }
    if ($loaded) return $cache;
    $loaded = true;
    $id = (int)($_SESSION['user_id'] ?? 0);
    if (!$id) return null;
    $now=time();$started=(int)($_SESSION['auth_started_at']??$now);$last=(int)($_SESSION['auth_last_activity']??$now);
    if($now-$last>APP_SESSION_IDLE_TTL||$now-$started>APP_SESSION_MAX_TTL){$_SESSION=[];session_regenerate_id(true);return null;}
    $_SESSION['auth_started_at']=$started;$_SESSION['auth_last_activity']=$now;
    try {
        $stmt = db()->prepare('SELECT * FROM users WHERE id=? AND status="active" LIMIT 1');
        $stmt->execute([$id]);
        $cache=$stmt->fetch()?:null;if($cache && isset($_SESSION['auth_version']) && (int)$_SESSION['auth_version']!==(int)($cache['auth_version']??1)){$cache=null;$_SESSION=[];}
    } catch (Throwable) {
        $cache = null;
    }
    return $cache;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        if(str_contains((string)($_SERVER['SCRIPT_NAME']??''),'/api/'))json_response(['ok'=>false,'message'=>'برای ادامه وارد حساب شوید.'],401);
        flash('error', 'برای ادامه وارد حساب خود شوید.');
        $next=safe_next_path((string)($_SERVER['REQUEST_URI']??''));
        redirect('login.php?next='.rawurlencode($next));
    }
    return $user;
}

function is_admin(?array $user = null): bool
{
    $user ??= current_user();
    return $user && in_array($user['role'], ['admin', 'super_admin'], true);
}

function require_admin(): array
{
    $user = require_login();
    if (!is_admin($user)) {
        http_response_code(403);
        exit('دسترسی غیرمجاز');
    }
    return $user;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function admin_assignment(?array $user=null): array
{
    $user ??= current_user();
    if(!$user || !is_admin($user)) return ['level'=>'none','games'=>[]];
    if(($user['role']??'')==='super_admin') return ['level'=>'super_admin','games'=>[]];
    try{
        $st=db()->prepare('SELECT admin_level,game_slugs_json FROM admin_assignments WHERE user_id=? LIMIT 1');
        $st->execute([(int)$user['id']]);$row=$st->fetch();
        if(!$row) return ['level'=>'games_all','games'=>[]];
        $games=json_decode_array((string)($row['game_slugs_json']??'[]'));
        return ['level'=>(string)$row['admin_level'],'games'=>array_values(array_filter(array_map('strval',$games)))];
    }catch(Throwable){return ['level'=>'none','games'=>[]];}
}

function admin_can_area(string $area,?array $user=null): bool
{
    $user ??= current_user(); if(!$user||!is_admin($user))return false;
    if(($user['role']??'')==='super_admin')return true;
    $level=admin_assignment($user)['level'];
    if($level==='deputy') return !in_array($area,['update'],true);
    $gameAreas=['index','rooms','games','contents'];
    return in_array($area,$gameAreas,true);
}

function admin_allowed_games(?array $user=null): ?array
{
    $user ??= current_user(); if(!$user||!is_admin($user))return [];
    if(($user['role']??'')==='super_admin')return null;
    $a=admin_assignment($user);
    if(in_array($a['level'],['deputy','games_all'],true))return null;
    return $a['games'];
}
