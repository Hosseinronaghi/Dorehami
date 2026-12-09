<?php
declare(strict_types=1);

final class RecoveryService
{
    public function generate(int $userId): string
    {
        if (!throttle('recovery_generate', 3, 86400, $userId)) throw new RuntimeException('تعداد ایجاد کد بازیابی بیش از حد است. فردا دوباره تلاش کنید.');
        $raw = strtoupper(bin2hex(random_bytes(8)));
        $hash = hash('sha256', $raw);
        db()->prepare('DELETE FROM account_recovery_codes WHERE user_id=? OR expires_at<NOW()')->execute([$userId]);
        db()->prepare('INSERT INTO account_recovery_codes(user_id,code_hash,created_at,expires_at) VALUES(?,?,NOW(),DATE_ADD(NOW(),INTERVAL 180 DAY))')->execute([$userId,$hash]);
        return implode('-',str_split($raw,4));
    }

    public function reset(string $username, string $code, string $password): void
    {
        $username=mb_strtolower(trim($username),'UTF-8');
        if (!throttle('password_recovery', 6, 1800, 0, $username)) throw new RuntimeException('تعداد تلاش بازیابی بیش از حد است. کمی بعد دوباره تلاش کنید.');
        $normalized=strtoupper(preg_replace('/[^A-F0-9]/i','',$code) ?? '');
        if(strlen($normalized)!==16 || strlen($password)<PASSWORD_MIN_LENGTH) throw new RuntimeException('اطلاعات بازیابی نامعتبر است.');
        $stmt=db()->prepare('SELECT u.id,u.status,rc.id recovery_id,rc.code_hash FROM users u JOIN account_recovery_codes rc ON rc.user_id=u.id WHERE u.username=? AND u.is_guest=0 AND rc.used_at IS NULL AND rc.expires_at>=NOW() ORDER BY rc.id DESC LIMIT 1');
        $stmt->execute([$username]);$row=$stmt->fetch();
        if(!$row || $row['status']!=='active' || !hash_equals((string)$row['code_hash'],hash('sha256',$normalized))) throw new RuntimeException('نام کاربری یا کد بازیابی نادرست است.');
        db()->beginTransaction();
        try{
            db()->prepare('UPDATE users SET password_hash=?,auth_version=auth_version+1,updated_at=NOW() WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),(int)$row['id']]);
            db()->prepare('UPDATE account_recovery_codes SET used_at=NOW() WHERE id=?')->execute([(int)$row['recovery_id']]);
            db()->commit();
        }catch(Throwable $e){db()->rollBack();throw $e;}
    }
}
