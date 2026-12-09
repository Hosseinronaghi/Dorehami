<?php
declare(strict_types=1);

function bad_words(): array
{
    static $words;
    if ($words !== null) return $words;
    try {
        $words = db()->query('SELECT word FROM bad_words WHERE is_active=1')->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable) {
        $words = [];
    }
    return $words;
}

function filter_bad_words(string $message): string
{
    foreach (bad_words() as $word) {
        $word = trim((string)$word);
        if ($word === '') continue;
        $replacement = str_repeat('•', max(3, mb_strlen($word, 'UTF-8')));
        $message = str_ireplace($word, $replacement, $message);
    }
    return $message;
}

function throttle(string $bucket, int $limit, int $seconds, int $userId=0, string $identityExtra=''): bool
{
    $bucket=substr(preg_replace('/[^a-zA-Z0-9_.:-]/','_', $bucket) ?? 'request',0,80);
    $limit=max(1,$limit);$seconds=max(1,$seconds);
    $identity = hash('sha256', client_ip().'|'.$userId.'|'.mb_strtolower(trim($identityExtra),'UTF-8'));
    try {
        $pdo=db();
        if(random_int(1,100)===1)$pdo->exec('DELETE FROM rate_limits WHERE expires_at < NOW() LIMIT 500');
        $expires=date('Y-m-d H:i:s',time()+$seconds);
        $pdo->beginTransaction();
        $insert=$pdo->prepare('INSERT IGNORE INTO rate_limits(bucket,identity_hash,hits,window_started_at,expires_at) VALUES(?,?,1,NOW(),?)');
        $insert->execute([$bucket,$identity,$expires]);
        if($insert->rowCount()===1){$pdo->commit();return true;}
        $stmt=$pdo->prepare('SELECT id,hits,expires_at FROM rate_limits WHERE bucket=? AND identity_hash=? LIMIT 1 FOR UPDATE');
        $stmt->execute([$bucket,$identity]);$row=$stmt->fetch();
        if(!$row){$pdo->rollBack();return false;}
        if(strtotime((string)$row['expires_at'])<=time()){
            $pdo->prepare('UPDATE rate_limits SET hits=1,window_started_at=NOW(),expires_at=? WHERE id=?')->execute([$expires,$row['id']]);
            $pdo->commit();return true;
        }
        if((int)$row['hits'] >= $limit){$pdo->rollBack();return false;}
        $pdo->prepare('UPDATE rate_limits SET hits=hits+1 WHERE id=?')->execute([$row['id']]);
        $pdo->commit();return true;
    } catch(Throwable $e) {
        if(isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction())$pdo->rollBack();
        // Session fallback supports first-run/legacy databases. It is intentionally conservative.
        $key='throttle_'.hash('sha256',$bucket.'|'.$identity);$now=time();$list=array_values(array_filter($_SESSION[$key]??[],static fn($t)=>$t>$now-$seconds));
        if(count($list)>=$limit)return false;
        if(session_status()===PHP_SESSION_ACTIVE){$list[]=$now;$_SESSION[$key]=$list;}
        return session_status()===PHP_SESSION_ACTIVE;
    }
}

/**
 * Read-only polling must not write a rate-limit row on every request. APCu is
 * used when available; otherwise an atomic database counter enforces limits.
 */
function poll_throttle(string $bucket, int $limit, int $seconds, int $userId=0): bool
{
    if(!function_exists('apcu_add') || !filter_var(ini_get('apc.enabled'),FILTER_VALIDATE_BOOL)){
        $seconds=max(1,$seconds);$bucket=substr('poll:'.$bucket,0,80);
        $hash=hash('sha256',client_ip().'|'.$userId.'|'.floor(time()/$seconds));
        $expires=date('Y-m-d H:i:s',time()+$seconds+2);
        try{
            $pdo=db();
            $pdo->prepare('INSERT INTO rate_limits(bucket,identity_hash,hits,window_started_at,expires_at) VALUES(?,?,1,NOW(),?) ON DUPLICATE KEY UPDATE hits=hits+1')->execute([$bucket,$hash,$expires]);
            $st=$pdo->prepare('SELECT hits FROM rate_limits WHERE bucket=? AND identity_hash=?');$st->execute([$bucket,$hash]);
            return (int)$st->fetchColumn()<=max(1,$limit);
        }catch(Throwable $error){error_log('[OPG] poll rate limiter unavailable');return false;}
    }
    $key='opg_poll_'.hash('sha256',$bucket.'|'.client_ip().'|'.$userId.'|'.floor(time()/max(1,$seconds)));
    if(apcu_add($key,1,max(1,$seconds)+2))return true;
    $hits=apcu_inc($key,1,$ok);
    return !$ok || (int)$hits<=max(1,$limit);
}

function users_blocked(int $a,int $b): bool
{
    if(!$a||!$b)return false;
    try{$st=db()->prepare('SELECT 1 FROM user_blocks WHERE (blocker_user_id=? AND blocked_user_id=?) OR (blocker_user_id=? AND blocked_user_id=?) LIMIT 1');$st->execute([$a,$b,$b,$a]);return (bool)$st->fetchColumn();}catch(Throwable){return false;}
}


function encrypt_secret(string $plain): string
{
    if($plain==='')return '';
    $key=hash('sha256',(string)APP_SECRET,true);$iv=random_bytes(12);$tag='';
    $cipher=openssl_encrypt($plain,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag);
    if($cipher===false)throw new RuntimeException('رمزنگاری مقدار حساس ناموفق بود.');
    return 'enc:'.base64_encode($iv.$tag.$cipher);
}

function decrypt_secret(string $stored): string
{
    if($stored===''||!str_starts_with($stored,'enc:'))return $stored;
    $raw=base64_decode(substr($stored,4),true);if($raw===false||strlen($raw)<28)return '';
    $iv=substr($raw,0,12);$tag=substr($raw,12,16);$cipher=substr($raw,28);$key=hash('sha256',(string)APP_SECRET,true);
    $plain=openssl_decrypt($cipher,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag);return $plain===false?'':$plain;
}

function ai_moderate_text(string $message): string
{
    if(setting('ai_enabled','0')!=='1'||setting('ai_moderation_enabled','0')!=='1')return $message;
    try{
        $ai=new AIManager();
        $data=$ai->json(
            'تو پالایشگر چت فارسی یک پلتفرم بازی خانوادگی هستی. فقط JSON معتبر با کلید sanitized_text برگردان. توهین، تهدید، آزار و محتوای جنسی صریح را خنثی کن؛ متن عادی را دست‌نخورده بگذار.',
            json_encode(['task'=>'moderate_persian_chat','text'=>$message],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            6,
            'chat_moderation',
            true
        );
        $clean=clean_text((string)($data['sanitized_text']??$message),500);
        return $clean!==''?$clean:$message;
    }catch(Throwable $e){app_log($e,'ai_moderation');return $message;}
}
function safe_uploaded_image(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) throw new RuntimeException('آپلود تصویر ناموفق بود.');
    $max = (int)setting('avatar_max_bytes', '2097152');
    if ((int)($file['size'] ?? 0) < 1 || (int)($file['size'] ?? 0) > $max) throw new RuntimeException('حجم تصویر نامعتبر یا بیش از حد مجاز است.');

    $tmp = (string)$file['tmp_name'];
    if ($tmp === '' || !is_uploaded_file($tmp)) throw new RuntimeException('منبع فایل بارگذاری‌شده معتبر نیست.');
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    $allowed = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];
    if (!isset($allowed[$mime])) throw new RuntimeException('فرمت تصویر مجاز نیست.');

    $info = getimagesize($tmp);
    if (!$info || $info[0] < 40 || $info[1] < 40) throw new RuntimeException('ابعاد تصویر مناسب نیست.');
    $maxPixels=(int)setting('avatar_max_pixels','16000000');
    if ((int)$info[0] > 6000 || (int)$info[1] > 6000 || ((int)$info[0]*(int)$info[1]) > $maxPixels) throw new RuntimeException('ابعاد یا تعداد پیکسل‌های تصویر بیش از حد مجاز است.');
    if (!extension_loaded('gd')) throw new RuntimeException('افزونه GD روی سرور فعال نیست.');

    $src = match ($mime) {
        'image/jpeg' => imagecreatefromjpeg($tmp),
        'image/png' => imagecreatefrompng($tmp),
        'image/webp' => imagecreatefromwebp($tmp),
        default => false,
    };
    if (!$src) throw new RuntimeException('خواندن تصویر ممکن نیست.');

    $size = 160;
    $dst = imagecreatetruecolor($size, $size);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefill($dst, 0, 0, $transparent);

    [$w, $h] = [$info[0], $info[1]];
    $side = min($w, $h);
    $sx = (int)(($w - $side) / 2);
    $sy = (int)(($h - $side) / 2);
    imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $size, $size, $side, $side);

    $name = date('Ym') . '/' . random_token(16) . '.webp';
    $target = __DIR__ . '/../uploads/profiles/' . $name;
    $directory=dirname($target);
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        imagedestroy($src);imagedestroy($dst);throw new RuntimeException('ساخت پوشه آواتار ممکن نیست.');
    }
    if (!imagewebp($dst, $target, 86)) {
        imagedestroy($src);imagedestroy($dst);throw new RuntimeException('ذخیره تصویر ممکن نیست.');
    }
    @chmod($target,0644);
    imagedestroy($src);
    imagedestroy($dst);
    return 'uploads/profiles/' . $name;
}
