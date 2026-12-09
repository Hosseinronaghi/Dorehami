<?php
declare(strict_types=1);

// Fallbackهای سبک برای هاست‌هایی که افزونه mbstring را موقتاً فعال نکرده‌اند.
if (!function_exists('mb_substr')) { function mb_substr(string $s,int $start,?int $length=null,?string $encoding=null): string { return $length===null?substr($s,$start):substr($s,$start,$length); } }
if (!function_exists('mb_strlen')) { function mb_strlen(string $s,?string $encoding=null): int { return strlen($s); } }
if (!function_exists('mb_strtolower')) { function mb_strtolower(string $s,?string $encoding=null): string { return strtolower($s); } }

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_url(): string
{
    if (defined('APP_BASE_URL') && APP_BASE_URL !== '') {
        $configured = rtrim((string)APP_BASE_URL, '/');
        $parts = parse_url($configured);
        if (is_array($parts) && in_array(strtolower((string)($parts['scheme'] ?? '')),['http','https'],true) && !empty($parts['host'])) {
            return $configured;
        }
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    if (!preg_match('/^(?:\[[0-9a-fA-F:]+\]|[A-Za-z0-9](?:[A-Za-z0-9.-]{0,251}[A-Za-z0-9])?)(?::[0-9]{1,5})?$/',$host)) {
        $host = 'localhost';
    }
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');
    $dir = rtrim(dirname($script), '/.');
    if (in_array(basename($dir), ['admin', 'api', 'install'], true)) {
        $dir = rtrim(dirname($dir), '/.');
    }
    return $scheme . '://' . $host . ($dir ? '/' . ltrim($dir, '/') : '');
}

function url(string $path = ''): string
{
    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }
    return base_url() . ($path !== '' ? '/' . ltrim($path, '/') : '');
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function redirect(string $path): never
{
    if (preg_match('/[\x00-\x1F\x7F]/',$path) || preg_match('~^(?:https?:)?//~i',trim($path))) {
        $path = '';
    }
    header('Location: ' . url($path), true, ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? 303 : 302);
    exit;
}

function safe_next_path(string $candidate): string
{
    if(preg_match('/[\x00-\x20\x7F\\\\]/',$candidate)||str_starts_with($candidate,'//'))return 'dashboard.php';
    $parts=parse_url($candidate);
    if($parts===false||isset($parts['scheme'])||isset($parts['host']))return 'dashboard.php';
    $path=(string)($parts['path']??'');
    $base=rtrim((string)(parse_url(base_url(),PHP_URL_PATH)??''),'/');
    if($base!==''&&str_starts_with($path,$base.'/'))$path=substr($path,strlen($base)+1);
    $path=ltrim($path,'/');
    if(!preg_match('/^(?:join|room|dashboard|games|rooms|create_room|friends|messages|records)\.php$/D',$path))return 'dashboard.php';
    return $path.(isset($parts['query'])?'?'.$parts['query']:'');
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    if(defined('APP_QUERY_PROFILE')&&APP_QUERY_PROFILE&&function_exists('db')){try{$connection=db();if($connection instanceof ProfiledPDO)header('X-OPG-Query-Count: '.$connection->queryCount);}catch(Throwable){}}
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function input_json(): array
{
    // Bound request memory/CPU; never decode attacker-controlled multi-MB JSON.
    $max = 65536; // room/game/client-error API requests never require large JSON
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) {
        throw new RuntimeException('حجم درخواست بیش از حد مجاز است.');
    }
    $handle = fopen('php://input', 'rb');
    $raw = $handle ? stream_get_contents($handle, $max + 1) : false;
    if (is_resource($handle)) fclose($handle);
    if (!is_string($raw) || strlen($raw) > $max) {
        throw new RuntimeException('حجم درخواست بیش از حد مجاز است.');
    }
    if (trim($raw) === '') return $_POST;
    try { $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { throw new RuntimeException('ساختار JSON درخواست معتبر نیست.', 0, $e); }
    // JSON object {} decodes to the same empty PHP array as JSON []; distinguish by syntax.
    if (!str_starts_with(ltrim($raw), '{') || !is_array($data)) throw new RuntimeException('ساختار درخواست معتبر نیست.');
    return $data;
}

function fa_digits(mixed $value): string
{
    return strtr((string)$value, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
}

function fa_number(int|float|string $value): string
{
    return fa_digits(number_format((float)$value));
}

function now_sql(): string
{
    return date('Y-m-d H:i:s');
}

function random_token(int $bytes = 24): string
{
    return bin2hex(random_bytes($bytes));
}

function random_code(int $length = 6): string
{
    $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}

function client_ip(): string
{
    // Forwarded headers are trusted only when explicitly enabled for a known proxy/CDN.
    $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    $trustProxy = defined('APP_TRUST_PROXY') && APP_TRUST_PROXY && (string)setting('trusted_proxy_headers','0') === '1';
    if ($trustProxy) {
        foreach (['HTTP_CF_CONNECTING_IP','HTTP_X_FORWARDED_FOR'] as $key) {
            if (!empty($_SERVER[$key])) {
                $candidate = trim(explode(',', (string)$_SERVER[$key])[0]);
                if (filter_var($candidate, FILTER_VALIDATE_IP)) return $candidate;
            }
        }
    }
    return filter_var($remote,FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
}

function latin_digits(string $value): string
{
    return strtr($value,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
}

function request_id(): string
{
    static $cached = null;
    if (is_string($cached) && $cached !== '') return $cached;
    $id = (string)($_SERVER['HTTP_X_REQUEST_ID'] ?? '');
    $cached = preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$id) ? $id : random_token(12);
    return $cached;
}

function redact_diagnostic(string $text): string
{
    foreach(['DB_PASS','APP_SECRET'] as $name){if(defined($name)&&strlen((string)constant($name))>=8)$text=str_replace((string)constant($name),'[REDACTED]',$text);}
    return preg_replace('/(?:sk-(?:proj-)?|gsk_|AIza)[A-Za-z0-9_\\-]{12,}|Bearer\s+[^\s"\\\\]+/i','[REDACTED]',$text)??'[REDACTED]';
}

function diagnostic_allow(): bool
{
    static $count=0;if(++$count>4)return false;
    $dir=__DIR__.'/../storage/logs';if(!is_dir($dir)&&!@mkdir($dir,0750,true))return false;
    $h=@fopen($dir.'/budget.json','c+');if(!$h)return false;
    try{
        if(!flock($h,LOCK_EX|LOCK_NB))return false;
        $v=json_decode(stream_get_contents($h,4096)?:'{}',true)?:[];
        $day=gmdate('Y-m-d');$minute=(int)floor(time()/60);
        $daily=($v['day']??'')===$day?(int)($v['daily']??0):0;
        $recent=($v['minute']??0)===$minute?(int)($v['recent']??0):0;
        if($daily>=2000||$recent>=120)return false;
        rewind($h);ftruncate($h,0);fwrite($h,json_encode(['day'=>$day,'daily'=>$daily+1,'minute'=>$minute,'recent'=>$recent+1]));fflush($h);
        return true;
    }finally{flock($h,LOCK_UN);fclose($h);}
}

function diagnostic_database_available(): bool
{
    // A bounded scan prevents a disabled Cron from allowing indefinite DB growth.
    return (int)db()->query('SELECT COUNT(*) FROM (SELECT id FROM debug_events LIMIT 10000) diagnostic_rows')->fetchColumn()<10000;
}

function append_bounded_log(string $file,string $line,int $maximum=8388608): void
{
    $h=@fopen($file,'c+');if(!$h)return;
    try{if(!flock($h,LOCK_EX|LOCK_NB))return;$size=fstat($h)['size']??$maximum;
        $line=str_replace(["\r","\n","\t","\x1B"],['\\r','\\n','\\t',''],redact_diagnostic($line)).PHP_EOL;
        if($size+strlen($line)>$maximum)return;fseek($h,0,SEEK_END);fwrite($h,$line);
    }finally{flock($h,LOCK_UN);fclose($h);}
}

function app_log(Throwable|string $e, string $context=''): void
{
    static $inside=false;
    if($inside||!diagnostic_allow())return;
    $inside=true;
    try{
        $message=redact_diagnostic(mb_substr($e instanceof Throwable?$e::class.': '.$e->getMessage():$e,0,4000));
        $request=request_id();$context=clean_text($context,80);
        append_bounded_log(__DIR__.'/../storage/logs/app-'.date('Y-m-d').'.log','['.date(DATE_ATOM).'] request='.$request.' '.$context.' '.$message);
        if(!function_exists('db')||!diagnostic_database_available())return;
        $stack=$e instanceof Throwable?implode("\n",array_map(static fn(array $f):string=>($f['file']??'').':'.($f['line']??0).' '.($f['class']??'').($f['function']??''),$e->getTrace())):null;if($stack!==null)$stack=mb_substr($stack,0,4000);
        $u=function_exists('current_user')?current_user():null;
        $st=db()->prepare('INSERT INTO debug_events(event_type,request_id,user_id,room_id,route,message,context_json,stack_trace,created_at) VALUES("server_error",?,?,?,?,?,?,?,NOW())');
        // Paths only: query strings can contain invite tokens or cron keys.
        $route=substr((string)(parse_url((string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH)?:''),0,500);
        $st->execute([$request,is_array($u)?(int)$u['id']:null,isset($_REQUEST['room_id'])?(int)$_REQUEST['room_id']:null,$route,$message,json_encode_db(['context'=>$context]),$stack]);
    }catch(Throwable){}finally{$inside=false;}
}

function debug_client_event(array $data, ?int $userId=null): bool
{
    if(!diagnostic_allow())return false;
    foreach($data as $key=>$value)if(is_string($value))$data[$key]=redact_diagnostic($value);
    $message=clean_text((string)($data['message']??'JavaScript error'),1200);
    $context='client_js';$source=clean_text((string)($data['source']??''),300);$stack=clean_text((string)($data['stack']??''),5000);
    $page=mb_substr((string)(parse_url((string)($data['page']??''),PHP_URL_PATH)?:''),0,500);$room=(int)($data['room_id']??0);$request=request_id();
    $full=trim($message.($stack!==''?"\n".$stack:''));
    $ok=false;
    try{
        $pdo=db();if(!diagnostic_database_available())return false;
        // Coalesce the same client-side report emitted twice by bootstrap/global handlers.
        $dupe=$pdo->prepare('SELECT id FROM debug_events WHERE event_type="client_error" AND COALESCE(user_id,0)=? AND COALESCE(room_id,0)=? AND message=? AND created_at>=DATE_SUB(NOW(),INTERVAL 15 SECOND) ORDER BY id DESC LIMIT 1');
        $dupe->execute([(int)$userId,$room,$message]);
        if($dupe->fetchColumn()) return true;
        $st=$pdo->prepare('INSERT INTO debug_events(event_type,request_id,user_id,room_id,route,message,context_json,stack_trace,created_at) VALUES("client_error",?,?,?,?,?,?,?,NOW())');
        $ok=$st->execute([$request,$userId?:null,$room?:null,$page,$message,json_encode_db(['context'=>$context,'source'=>$source]),$stack!==''?$stack:null]);
    }catch(Throwable $e){app_log($e,'debug_client_db');}
    // File fallback is useful, but do not create a second DB row through app_log().
    $line='user='.(int)$userId.' room='.$room.' page='.$page.' source='.$source.' message='.$full;
    $dir=__DIR__.'/../storage/logs';if(!is_dir($dir))@mkdir($dir,0750,true);
    $clientFile=$dir.'/client-'.date('Y-m-d').'.log';
    append_bounded_log($clientFile,'['.date(DATE_ATOM).'] request='.$request.' '.$line,4*1024*1024);
    return $ok;
}

function public_error(Throwable $e): string
{
    if ($e instanceof PDOException) {
        app_log($e,'database');
        return 'خطای داخلی پایگاه داده رخ داد. کد پیگیری: '.request_id();
    }
    if ($e instanceof RuntimeException) return clean_text($e->getMessage(),240);
    app_log($e,'api');
    return 'خطای داخلی رخ داد. دوباره تلاش کنید.';
}


function user_agent(): string
{
    return mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
}

function &settings_cache(): array
{
    static $cache=[];return $cache;
}
function setting(string $key, mixed $default = null): mixed
{
    $cache=&settings_cache();
    if(!isset($cache['loaded'])){
        try{$rows=db()->query('SELECT setting_key,setting_value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);$cache=['loaded'=>true,'values'=>$rows];}
        catch(Throwable){return $default;}
    }
    return array_key_exists($key,$cache['values'])?$cache['values'][$key]:$default;
}
function save_setting(string $key, string $value): void
{
    $stmt=db()->prepare('INSERT INTO settings(setting_key,setting_value,updated_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()');
    $stmt->execute([$key,$value]);$cache=&settings_cache();if(isset($cache['loaded']))$cache['values'][$key]=$value;
}

function clean_text(string $value, int $max = 500): string
{
    $value = trim(strip_tags($value));
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    return mb_substr($value, 0, $max, 'UTF-8');
}

function normalize_answer(string $text): string
{
    $text = trim(mb_strtolower($text, 'UTF-8'));
    $text = strtr($text, ['ي'=>'ی','ى'=>'ی','ك'=>'ک','ة'=>'ه','ۀ'=>'ه','ؤ'=>'و','إ'=>'ا','أ'=>'ا','آ'=>'ا','ٱ'=>'ا']);
    $text = preg_replace('/[\s‌\-_.،,:؛!?؟«»"\'\(\)]+/u', '', $text) ?? '';
    return $text;
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $value;
}

function game_title(string $slug): string
{
    $map = [
        'name_family'=>'اسم و فامیل', 'spy'=>'جاسوس', 'pantomime'=>'پانتومیم',
        'truth_dare'=>'جرأت و حقیقت', 'mafia'=>'مافیا', 'twenty_questions'=>'بیست سؤال',
        'lip_reading'=>'لب‌خوانی', 'complete_sentence'=>'جمله را کامل کن',
        'guess_image'=>'حدس تصویر', 'guess_song'=>'حدس آهنگ', 'guess_movie'=>'حدس فیلم',
        'quiz'=>'کوییز', 'dowr'=>'دور'
    ];
    return $map[$slug] ?? $slug;
}

function role_title(string $role): string
{
    return [
        'host'=>'میزبان', 'judge'=>'داور', 'assistant'=>'دستیار',
        'player'=>'بازیکن', 'spectator'=>'تماشاگر'
    ][$role] ?? $role;
}

function room_status_title(string $status): string
{
    return ['waiting'=>'در انتظار', 'playing'=>'در حال بازی', 'paused'=>'متوقف', 'ended'=>'پایان‌یافته', 'closed'=>'بسته'][$status] ?? $status;
}

function json_decode_array(?string $json): array
{
    $data = json_decode($json ?: '{}', true);
    return is_array($data) ? $data : [];
}

function json_encode_db(array $data): string
{
    return (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}


function random_numeric_code(int $length = 6): string
{
    $first = (string)random_int(1, 9);
    $rest = '';
    for ($i = 1; $i < $length; $i++) $rest .= (string)random_int(0, 9);
    return $first . $rest;
}

function avatar_presets(): array
{
    // Unified modern vector collection, self-hosted and including eight uncovered hairstyles.
    return [
        ['id'=>'woman_sunrise','title'=>'زن آفتاب','path'=>'assets/avatars/v3/woman_sunrise.svg','group'=>'human'],
        ['id'=>'woman_lilac','title'=>'زن یاسی','path'=>'assets/avatars/v3/woman_lilac.svg','group'=>'human'],
        ['id'=>'woman_curly','title'=>'زن فرفری','path'=>'assets/avatars/v3/woman_curly.svg','group'=>'human'],
        ['id'=>'woman_ponytail','title'=>'زن دم‌اسبی','path'=>'assets/avatars/v3/woman_ponytail.svg','group'=>'human'],
        ['id'=>'woman_waves','title'=>'زن موج‌دار','path'=>'assets/avatars/v3/woman_waves.svg','group'=>'human'],
        ['id'=>'woman_bun','title'=>'زن با موی جمع‌شده','path'=>'assets/avatars/v3/woman_bun.svg','group'=>'human'],
        ['id'=>'woman_short','title'=>'زن با فر کوتاه','path'=>'assets/avatars/v3/woman_short.svg','group'=>'human'],
        ['id'=>'woman_side','title'=>'زن با فرق کج','path'=>'assets/avatars/v3/woman_side.svg','group'=>'human'],
        ['id'=>'man_ocean','title'=>'مرد اقیانوس','path'=>'assets/avatars/v3/man_ocean.svg','group'=>'human'],
        ['id'=>'man_amber','title'=>'مرد کهربا','path'=>'assets/avatars/v3/man_amber.svg','group'=>'human'],
        ['id'=>'man_curly','title'=>'مرد فرفری','path'=>'assets/avatars/v3/man_curly.svg','group'=>'human'],
        ['id'=>'man_glasses','title'=>'مرد عینکی','path'=>'assets/avatars/v3/man_glasses.svg','group'=>'human'],
        ['id'=>'man_wave','title'=>'مرد موج‌دار','path'=>'assets/avatars/v3/man_wave.svg','group'=>'human'],
        ['id'=>'man_shaved','title'=>'مرد با موهای تراشیده','path'=>'assets/avatars/v3/man_shaved.svg','group'=>'human'],
        ['id'=>'man_mustache','title'=>'مرد سبیل‌دار','path'=>'assets/avatars/v3/man_mustache.svg','group'=>'human'],
        ['id'=>'man_mustache_classic','title'=>'مرد با سبیل کلاسیک','path'=>'assets/avatars/v3/man_mustache_classic.svg','group'=>'human'],
        ['id'=>'man_swept','title'=>'مرد با موهای یک‌طرفه','path'=>'assets/avatars/v3/man_swept.svg','group'=>'human'],
        ['id'=>'robot_orbit','title'=>'ربات مدار','path'=>'assets/avatars/v3/robot_orbit.svg','group'=>'character'],
        ['id'=>'cat_mint','title'=>'گربه نعنایی','path'=>'assets/avatars/v3/cat_mint.svg','group'=>'character'],
        ['id'=>'fox_coral','title'=>'روباه مرجانی','path'=>'assets/avatars/v3/fox_coral.svg','group'=>'character'],
        ['id'=>'panda_cloud','title'=>'پاندای ابری','path'=>'assets/avatars/v3/panda_cloud.svg','group'=>'character'],
        ['id'=>'alien_neon','title'=>'فضایی نئون','path'=>'assets/avatars/v3/alien_neon.svg','group'=>'character'],
        ['id'=>'astronaut_nova','title'=>'فضانورد نوا','path'=>'assets/avatars/v3/astronaut_nova.svg','group'=>'character'],
    ];
}

function avatar_preset_path(string $id): ?string
{
    foreach (avatar_presets() as $preset) if ($preset['id'] === $id) return $preset['path'];
    return null;
}

function room_icon_catalog(): array
{
    // Room decoration icons must stay game-agnostic. Showing the names/icons of
    // unrelated games on another game's create screen is confusing and can make
    // it look as if the selected game changed.
    return [
        'gamepad'=>'دسته بازی',
        'crown'=>'تاج',
        'star'=>'ستاره',
        'moon'=>'ماه شبانه',
        'fire'=>'آتش',
        'heart'=>'قلب',
        'trophy'=>'جام',
    ];
}

function room_icon_catalog_for_game(string $gameSlug): array
{
    $meta = game_meta($gameSlug);
    $selectedGameIcon = 'game_' . $gameSlug;
    $label = $meta ? ('آیکون ' . (string)$meta['title']) : 'آیکون بازی';

    // The selected game's own icon is the only game-specific option displayed.
    // Existing rooms using older cross-game icons continue to render because the
    // SVG files are left intact; we only prevent creating new confusing choices.
    return [$selectedGameIcon => $label] + room_icon_catalog();
}

function is_installed(): bool
{
    return is_file(__DIR__ . '/../storage/installed.lock') && is_file(__DIR__ . '/../config/local.php');
}

function time_ago(?string $date): string
{
    if (!$date) return 'نامشخص';
    $diff = time() - strtotime($date);
    if ($diff < 60) return 'همین حالا';
    if ($diff < 3600) return fa_digits((int)($diff / 60)) . ' دقیقه پیش';
    if ($diff < 86400) return fa_digits((int)($diff / 3600)) . ' ساعت پیش';
    return fa_digits((int)($diff / 86400)) . ' روز پیش';
}

/** Only local, non-executable media under designated asset roots may be imported. */
function validate_content_data(array $data): array
{
    if(isset($data['media_path'])){
        if(!is_string($data['media_path']))throw new RuntimeException('مسیر رسانه نامعتبر است.');
        $path=$data['media_path'];
        if($path!=='' && (!preg_match('~^assets/content/(?:audio|images)/[a-zA-Z0-9_/-]+\.(?:mp3|ogg|wav|webp|png|jpe?g|svg)$~D',$path)||str_contains($path,'..')))throw new RuntimeException('رسانه باید فایل محلی مجاز در assets/content باشد.');
    }
    if(strlen(json_encode_db($data))>32000)throw new RuntimeException('JSON محتوای تکمیلی بیش از حد بزرگ است.');
    return $data;
}
