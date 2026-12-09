<?php
declare(strict_types=1);

final class AuthService
{
    public function register(string $displayName, string $username, string $password, ?array $avatarFile = null, string $avatarPreset = ''): array
    {
        $displayName = clean_text($displayName, 80);
        $username = mb_strtolower(trim($username), 'UTF-8');
        if (mb_strlen($displayName) < 2) throw new RuntimeException('نام نمایشی باید حداقل دو حرف باشد.');
        if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) throw new RuntimeException('نام کاربری باید ۳ تا ۳۰ کاراکتر و فقط شامل حروف انگلیسی، عدد و خط زیر باشد.');
        if (strlen($password) < PASSWORD_MIN_LENGTH) throw new RuntimeException('رمز عبور باید حداقل '.fa_digits(PASSWORD_MIN_LENGTH).' کاراکتر باشد.');

        $stmt = db()->prepare('SELECT id FROM users WHERE username=? LIMIT 1');
        $stmt->execute([$username]);
        if ($stmt->fetch()) throw new RuntimeException('این نام کاربری قبلاً ثبت شده است.');

        $avatar = '';
        if ($avatarFile && (($avatarFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE)) {
            $avatar = safe_uploaded_image($avatarFile);
        } elseif ($avatarPreset !== '') {
            $avatar = avatar_preset_path($avatarPreset) ?? '';
        }
        if ($avatar === '') $avatar = 'assets/avatars/v3/woman_sunrise.svg';

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = db()->prepare('INSERT INTO users(display_name,username,password_hash,avatar_path,role,is_guest,status,record_visibility,guest_records_visible,last_login_at,created_at,updated_at) VALUES(?,?,?,?,"user",0,"active","friends",1,NOW(),NOW(),NOW())');
        $stmt->execute([$displayName, $username, $hash, $avatar]);
        $id = (int)db()->lastInsertId();
        $_SESSION['user_id']=$id;$_SESSION['auth_version']=1;session_regenerate_id(true);
        unset($_SESSION['flash']['error']);
        return (new UserService())->find($id) ?? throw new RuntimeException('ایجاد حساب ناموفق بود.');
    }

    public function login(string $username, string $password): array
    {
        $username = mb_strtolower(trim($username), 'UTF-8');
        if (!throttle('login_ip', 40, 600) || !throttle('login', 8, 600, 0, $username)) throw new RuntimeException('تعداد تلاش ورود بیش از حد است. چند دقیقه دیگر دوباره امتحان کنید.');
        $stmt = db()->prepare('SELECT * FROM users WHERE username=? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if (!$user || !$user['password_hash'] || !password_verify($password, $user['password_hash'])) {
            throw new RuntimeException('نام کاربری یا رمز عبور نادرست است.');
        }
        if ($user['status'] !== 'active') throw new RuntimeException('حساب شما غیرفعال شده است.');
        $_SESSION['user_id']=(int)$user['id'];$_SESSION['auth_version']=(int)($user['auth_version']??1);session_regenerate_id(true);
        unset($_SESSION['flash']['error']);
        db()->prepare('UPDATE users SET last_login_at=NOW(), updated_at=NOW() WHERE id=?')->execute([$user['id']]);
        return $user;
    }

    public function guest(string $displayName): array
    {
        if (!throttle('guest_login', 5, 900)) throw new RuntimeException('تعداد ورود مهمان بیش از حد است. کمی بعد دوباره تلاش کنید.');
        if ((string)setting('guest_login_enabled', '1') !== '1') throw new RuntimeException('ورود مهمان در حال حاضر غیرفعال است.');
        $displayName = clean_text($displayName, 80);
        if (mb_strlen($displayName) < 2) throw new RuntimeException('یک نام نمایشی مناسب وارد کنید.');
        $username = 'guest_' . random_numeric_code(8);
        $presets = array_values(array_filter(avatar_presets(), static fn($p) => $p['group'] === 'human'));
        $avatar = $presets ? $presets[array_rand($presets)]['path'] : 'assets/avatars/v3/man_ocean.svg';
        $stmt = db()->prepare('INSERT INTO users(display_name,username,password_hash,avatar_path,role,is_guest,status,record_visibility,guest_records_visible,last_login_at,created_at,updated_at) VALUES(?,?,NULL,?,"user",1,"active","private",?,NOW(),NOW(),NOW())');
        $stmt->execute([$displayName, $username, $avatar, (int)setting('guest_records_default_visible', '0')]);
        $id = (int)db()->lastInsertId();
        $_SESSION['user_id']=$id;$_SESSION['auth_version']=1;session_regenerate_id(true);
        unset($_SESSION['flash']['error']);
        return (new UserService())->find($id) ?? throw new RuntimeException('ورود مهمان ناموفق بود.');
    }
}
