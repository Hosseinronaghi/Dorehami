<?php
declare(strict_types=1);
require_once __DIR__.'/includes/bootstrap.php';
require_once __DIR__.'/includes/layout.php';
$user=require_login();$error='';$recoveryCode='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{
        $action=(string)($_POST['action']??'');
        if($user['is_guest'])throw new RuntimeException('حساب مهمان رمز عبور دائمی ندارد.');
        $current=(string)($_POST['current_password']??'');
        if(!password_verify($current,(string)$user['password_hash']))throw new RuntimeException('رمز فعلی نادرست است.');
        if($action==='password'){
            $new=(string)($_POST['new_password']??'');
            if(strlen($new)<PASSWORD_MIN_LENGTH)throw new RuntimeException('رمز جدید باید حداقل '.fa_digits(PASSWORD_MIN_LENGTH).' کاراکتر باشد.');
            db()->prepare('UPDATE users SET password_hash=?,must_change_password=0,auth_version=auth_version+1,updated_at=NOW() WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$user['id']]);
            $_SESSION['auth_version']=(int)$user['auth_version']+1;flash('success','رمز تغییر کرد و نشست‌های دیگر خارج شدند.');redirect('account_security.php');
        }elseif($action==='logout_all'){
            db()->prepare('UPDATE users SET auth_version=auth_version+1,updated_at=NOW() WHERE id=?')->execute([$user['id']]);$_SESSION['auth_version']=(int)$user['auth_version']+1;flash('success','نشست‌های دیگر خارج شدند.');redirect('account_security.php');
        }elseif($action==='recovery'){
            $recoveryCode=(new RecoveryService())->generate((int)$user['id']);
        }elseif($action==='delete'){
            (new UserService())->anonymizeAccount((int)$user['id']);
            logout_user();redirect('index.php');
        }
    }catch(Throwable $e){$error=public_error($e);}
}
render_header('امنیت حساب','profile');render_flash();page_heading('امنیت حساب','تغییر رمز، بازیابی حساب، خروج از سایر دستگاه‌ها و حذف حساب.');
?>
<?php if($error):?><div class="alert alert-error"><?=e($error)?></div><?php endif;?>
<?php if($recoveryCode):?><section class="card form-card"><div class="alert alert-warning"><strong>کد بازیابی جدید</strong><p>این کد فقط یک‌بار نمایش داده می‌شود. آن را در جای امن نگه‌دار. کد قبلی باطل شد.</p></div><div class="recovery-code" dir="ltr"><?=e($recoveryCode)?></div><button type="button" class="btn btn-soft" data-copy="<?=e($recoveryCode)?>">کپی کد</button></section><?php endif;?>
<section class="card form-card"><form method="post" class="form-stack"><?=csrf_field()?><input type="hidden" name="action" value="password"><label class="field"><span>رمز فعلی</span><input type="password" name="current_password" required autocomplete="current-password"></label><label class="field"><span>رمز جدید (حداقل <?=fa_digits(PASSWORD_MIN_LENGTH)?> کاراکتر)</span><input type="password" name="new_password" minlength="<?=PASSWORD_MIN_LENGTH?>" required autocomplete="new-password"></label><button class="btn btn-primary">تغییر رمز و خروج سایر نشست‌ها</button></form></section>
<section class="card form-card"><h2>کد بازیابی</h2><p class="muted">برای بازیابی رمز بدون ایمیل یا شماره تلفن، یک کد امن بساز. اعتبار آن ۱۸۰ روز است و پس از استفاده باطل می‌شود.</p><form method="post" class="form-stack"><?=csrf_field()?><input type="hidden" name="action" value="recovery"><label class="field"><span>رمز فعلی برای تأیید</span><input type="password" name="current_password" required autocomplete="current-password"></label><button class="btn btn-soft">ساخت کد بازیابی جدید</button></form></section>
<section class="card form-card"><form method="post" class="form-stack"><?=csrf_field()?><input type="hidden" name="action" value="logout_all"><label class="field"><span>رمز فعلی</span><input type="password" name="current_password" required></label><button class="btn btn-soft">خروج از همه دستگاه‌های دیگر</button></form></section>
<section class="card form-card"><form method="post" class="form-stack" onsubmit="return confirm('حساب حذف شود؟ این کار برگشت‌پذیر نیست.')"><?=csrf_field()?><input type="hidden" name="action" value="delete"><label class="field"><span>رمز فعلی برای تأیید حذف حساب</span><input type="password" name="current_password" required></label><button class="btn btn-danger-outline">حذف حساب</button></form></section>
<?php render_footer('profile');?>
