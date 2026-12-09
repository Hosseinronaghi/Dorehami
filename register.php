<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
$next=safe_next_path((string)($_POST['next']??$_GET['next']??'dashboard.php'));
if (current_user()) redirect($next);
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){if(!throttle('register',5,3600)){$error='تعداد ثبت‌نام از این اتصال بیش از حد است.';}else{
  verify_csrf();
  try{
    if(($_POST['password']??'')!==($_POST['password_confirm']??'')) throw new RuntimeException('تکرار رمز عبور یکسان نیست.');
    (new AuthService())->register(
        (string)($_POST['display_name']??''),
        (string)($_POST['username']??''),
        (string)($_POST['password']??''),
        $_FILES['avatar']??null,
        (string)($_POST['avatar_preset']??'')
    );
    redirect($next);
  }catch(Throwable $e){$error=public_error($e);}
}}
$presets=avatar_presets();
render_header('ثبت‌نام');
?>
<section class="auth-layout register-layout">
  <div class="auth-visual"><a class="landing-brand" href="<?= e(url()) ?>"><span class="brand-mark"><?= icon('games') ?></span><span><?= e(APP_NAME) ?></span></a><h1>جمع خودت را بساز</h1><p>یک آواتار بامزه انتخاب کن یا تصویر خودت را بارگذاری کن.</p><img src="<?= e(asset('illustrations/register.svg')) ?>" alt=""></div>
  <div class="auth-card wide-auth-card">
    <div class="auth-head"><h2>ساخت حساب</h2><p>نام، آواتار و رمز عبور</p></div>
    <?php if($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data" class="form-stack"><?= csrf_field() ?><input type="hidden" name="next" value="<?=e($next)?>">
      <div class="avatar-choice-block"><div class="avatar-choice-head"><strong>انتخاب آواتار</strong><span>مجموعه یکدست انسانی، حیوانی، فضایی و فانتزی</span></div><div class="avatar-preset-grid"><?php foreach($presets as $i=>$p): ?><label class="avatar-preset"><input type="radio" name="avatar_preset" value="<?= e($p['id']) ?>" <?= $i===0?'checked':'' ?>><img src="<?= e(url($p['path'])) ?>" alt="<?= e($p['title']) ?>"><span><?= e($p['title']) ?></span></label><?php endforeach; ?></div></div>
      <label class="avatar-upload"><img id="avatarPreview" src="<?= e(url($presets[0]['path'])) ?>" alt=""><span><?= icon('upload') ?> یا بارگذاری عکس ۸۰×۸۰</span><input id="avatarInput" type="file" name="avatar" accept="image/jpeg,image/png,image/webp"></label>
      <label class="field"><span>نام نمایشی</span><div class="input-wrap"><?= icon('user') ?><input name="display_name" required maxlength="80" placeholder="نامی که دیگران می‌بینند"></div></label>
      <label class="field"><span>نام کاربری یکتا</span><div class="input-wrap"><span class="at">@</span><input name="username" required pattern="[A-Za-z0-9_]{3,30}" placeholder="hossein_game" dir="ltr"></div></label>
      <div class="form-grid two"><label class="field"><span>رمز عبور (حداقل <?=fa_digits(PASSWORD_MIN_LENGTH)?> کاراکتر)</span><div class="input-wrap"><?= icon('lock') ?><input type="password" name="password" required minlength="<?=PASSWORD_MIN_LENGTH?>" autocomplete="new-password"></div></label><label class="field"><span>تکرار رمز</span><div class="input-wrap"><?= icon('lock') ?><input type="password" name="password_confirm" required minlength="<?=PASSWORD_MIN_LENGTH?>" autocomplete="new-password"></div></label></div>
      <button class="btn btn-primary btn-block btn-lg">ثبت‌نام و ورود</button>
    </form>
    <p class="auth-switch">حساب داری؟ <a href="<?= e(url('login.php?next='.rawurlencode($next))) ?>">وارد شو</a></p>
  </div>
</section>
<?php render_footer(); ?>
