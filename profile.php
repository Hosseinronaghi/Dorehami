<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
$user=require_login();$service=new UserService();$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();try{$service->updateProfile((int)$user['id'],$_POST,$_FILES['avatar']??null);current_user(true);flash('success','پروفایل بروزرسانی شد.');redirect('profile.php');}catch(Throwable $e){$error=$e->getMessage();}
}
$user=current_user(true);$stats=$service->stats((int)$user['id']);
$stmt=db()->prepare('SELECT game_slug,COUNT(*) games,SUM(score) score,SUM(is_win) wins FROM game_records WHERE user_id=? AND is_deleted=0 GROUP BY game_slug ORDER BY score DESC');$stmt->execute([$user['id']]);$gameStats=$stmt->fetchAll();
$friends=(new SocialService())->friends((int)$user['id']);$presets=avatar_presets();
render_header('پروفایل','profile');render_flash();
?>
<section class="profile-hero card"><div class="profile-main"><?= avatar($user,'profile-avatar') ?><div><span class="online-label"><i></i> آنلاین</span><h1><?= e($user['display_name']) ?></h1><p>@<?= e($user['username']) ?> · عضو از <?= e(fa_digits(date('Y',strtotime($user['created_at'])))) ?></p></div></div><div class="profile-stats"><div><strong><?= e(fa_number($stats['total_score'])) ?></strong><span>امتیاز کل</span></div><div><strong><?= e(fa_digits($stats['games'])) ?></strong><span>بازی</span></div><div><strong><?= e(fa_digits($stats['wins'])) ?></strong><span>برد</span></div><div><strong><?= e(fa_digits($stats['friends'])) ?></strong><span>دوست</span></div></div></section>
<div class="profile-layout">
<main class="profile-main-column">
<section class="card"><div class="card-head"><div><span>رکوردهای من</span><h2>عملکرد در بازی‌ها</h2></div><a class="text-link" href="<?= e(url('records.php')) ?>">همه رکوردها</a></div><div class="achievement-grid">
<?php if(!$gameStats) empty_state('هنوز رکوردی نداری','با انجام اولین بازی رکوردها اینجا نمایش داده می‌شوند.','trophy'); ?>
<?php foreach($gameStats as $gs):$m=game_meta($gs['game_slug']);$title=$gs['game_slug']==='name_family'&&$gs['wins']>=3?'استاد اسم و فامیل':($gs['wins']>=5?'قهرمان '.$m['title']:'بازیکن '.$m['title']); ?><article class="achievement-card color-<?= e($m['color']) ?>"><div class="game-icon"><img src="<?= e(asset('icons/games/'.$m['icon'].'.svg')) ?>" alt=""></div><div><strong><?= e($title) ?></strong><span><?= e(fa_digits($gs['games'])) ?> بازی · <?= e(fa_digits($gs['wins'])) ?> برد</span></div><b><?= e(fa_number($gs['score'])) ?></b></article><?php endforeach; ?>
</div></section>
<section class="card"><div class="card-head"><div><span>ارتباطات</span><h2>دوستان من</h2></div><a class="text-link" href="<?= e(url('friends.php')) ?>">مشاهده همه</a></div><div class="friend-preview"><?php foreach(array_slice($friends,0,6) as $f): ?><a href="<?= e(url('private_chat.php?user='.$f['id'])) ?>"><?= avatar($f,'avatar') ?><span><strong><?= e($f['display_name']) ?></strong><small><?= e(time_ago($f['last_login_at'])) ?></small></span><?= icon('message') ?></a><?php endforeach; ?><?php if(!$friends) empty_state('دوستی اضافه نشده','از بخش دوستان کاربران را پیدا کن.','users'); ?></div></section>
</main>
<aside class="profile-side-column"><section class="card"><div class="card-head"><div><span>ویرایش</span><h2>اطلاعات و آواتار</h2></div></div><?php if($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?><form method="post" enctype="multipart/form-data" class="form-stack"><?= csrf_field() ?><div class="avatar-preset-grid compact-grid"><?php foreach($presets as $p): ?><label class="avatar-preset"><input type="radio" name="avatar_preset" value="<?= e($p['id']) ?>"><img src="<?= e(url($p['path'])) ?>" alt="<?= e($p['title']) ?>"><span><?= e($p['title']) ?></span></label><?php endforeach; ?></div><label class="avatar-upload compact"><?= avatar($user,'avatar') ?><span><?= icon('upload') ?> یا بارگذاری عکس</span><input type="file" name="avatar" accept="image/jpeg,image/png,image/webp"></label><label class="field"><span>نام نمایشی</span><input name="display_name" value="<?= e($user['display_name']) ?>" required></label><label class="field"><span>نمایش رکوردها</span><select name="record_visibility"><option value="public" <?= $user['record_visibility']==='public'?'selected':'' ?>>عمومی</option><option value="friends" <?= $user['record_visibility']==='friends'?'selected':'' ?>>فقط دوستان</option><option value="private" <?= $user['record_visibility']==='private'?'selected':'' ?>>مخفی</option></select></label><button class="btn btn-primary btn-block">ذخیره تغییرات</button></form></section><section class="card mini-info"><h3>بازی‌های تماشا‌شده</h3><strong><?= e(fa_digits($stats['watched'])) ?></strong><p>حضور با نقش تماشاگر نیز در پروفایل ثبت می‌شود.</p></section></aside>
</div>
<?php echo '<p><a class="btn btn-soft" href="'.e(url('account_security.php')).'">امنیت حساب</a></p>';render_footer('profile'); ?>
