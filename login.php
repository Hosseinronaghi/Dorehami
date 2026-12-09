<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
$next=safe_next_path((string)($_POST['next']??$_GET['next']??'dashboard.php'));
if (current_user()) redirect($next);
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    try {
        $mode=$_POST['mode']??'login';
        if($mode==='guest') (new AuthService())->guest((string)($_POST['guest_name']??''));
        else (new AuthService())->login((string)($_POST['username']??''),(string)($_POST['password']??''));
        redirect($next);
    } catch(Throwable $e){$error=public_error($e);}
}
render_header('ورود');
?>
<section class="auth-layout">
  <div class="auth-visual"><a class="landing-brand" href="<?= e(url()) ?>"><span class="brand-mark"><?= icon('games') ?></span><span><?= e(APP_NAME) ?></span></a><h1>دوباره خوش آمدی</h1><p>اتاقت را بساز، دوستانت را دعوت کن و بازی را شروع کن.</p><img src="<?= e(asset('illustrations/login.svg')) ?>" alt=""></div>
  <div class="auth-card">
    <div class="auth-head"><h2>ورود به حساب</h2><p>با نام کاربری و رمز عبور وارد شو</p></div>
    <?php if($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form-stack"><?= csrf_field() ?><input type="hidden" name="next" value="<?=e($next)?>"><input type="hidden" name="mode" value="login">
      <label class="field"><span>نام کاربری</span><div class="input-wrap"><?= icon('user') ?><input name="username" required autocomplete="username" placeholder="مثلاً hossein_game"></div></label>
      <label class="field"><span>رمز عبور</span><div class="input-wrap"><?= icon('lock') ?><input type="password" name="password" required autocomplete="current-password" placeholder="••••••••"></div></label>
      <button class="btn btn-primary btn-block btn-lg">ورود</button>
    </form>
    <div class="auth-sep"><span>یا</span></div>
    <?php if((string)setting('guest_login_enabled','1')==='1'): ?>
    <form method="post" class="guest-form"><?= csrf_field() ?><input type="hidden" name="next" value="<?=e($next)?>"><input type="hidden" name="mode" value="guest"><input name="guest_name" required maxlength="80" placeholder="نام نمایشی مهمان"><button class="btn btn-soft">ورود مهمان</button></form>
    <?php endif; ?>
    <p class="auth-switch"><a href="<?= e(url('recover.php')) ?>">رمز را فراموش کرده‌ام</a> · حساب نداری؟ <a href="<?= e(url('register.php?next='.rawurlencode($next))) ?>">ثبت‌نام کن</a></p>
  </div>
</section>
<?php render_footer(); ?>
