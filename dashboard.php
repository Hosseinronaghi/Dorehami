<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
$user=require_login();
$roomService=new RoomService();
$current=$roomService->currentRoom((int)$user['id']);
$rooms=$roomService->publicRooms(6);
$games=array_slice(game_catalog(),0,8,true);
$stats=(new UserService())->stats((int)$user['id']);
render_header('پیشخوان','dashboard');
render_flash();
?>
<section class="dashboard-hero">
  <div><span class="eyebrow">سلام <?= e($user['display_name']) ?> 👋</span><h1><?= $current?'بازی شما منتظر است':'امروز کدام بازی را<br>شروع می‌کنیم؟' ?></h1><p><?= $current?'برای جلوگیری از خروج ناخواسته، اول به اتاق فعال برگرد.':'یک بازی انتخاب کن، اتاق بساز و لینک دعوت را برای دوستانت بفرست.' ?></p><div class="hero-actions"><?php if($current): ?><a class="btn btn-primary btn-lg dashboard-action-link" href="<?=e(url('room.php?id='.$current['id']))?>">بازگشت به بازی <?=icon('chevron')?></a><?php else: ?><a class="btn btn-primary btn-lg dashboard-action-link" href="<?= e(url('games.php')) ?>">انتخاب بازی <?= icon('chevron') ?></a><a class="btn btn-white btn-lg dashboard-action-link" href="<?= e(url('join.php')) ?>">ورود با کد</a><?php endif; ?></div></div>
  <img src="<?= e(asset('illustrations/dashboard.svg')) ?>" alt="">
</section>

<?php if($current): ?>
<section class="resume-card"><div class="resume-icon color-<?= e($current['game_slug']) ?>"><img src="<?= e(asset('icons/games/'.game_meta($current['game_slug'])['icon'].'.svg')) ?>" alt=""></div><div><span>بازی فعال شما</span><h3><?= e($current['room_name']) ?></h3><p><?= e($current['game_title']) ?> · <?= e(room_status_title($current['status'])) ?></p></div><a class="btn btn-primary" href="<?= e(url('room.php?id='.$current['id'])) ?>">بازگشت به بازی</a><a class="text-link" href="<?= e(url('games.php?switch=1')) ?>">ورود یا ساخت بازی دیگر</a></section>
<?php endif; ?>

<section class="dashboard-columns">
  <div class="section-block grow"><div class="section-title"><div><span>همین حالا</span><h2>اتاق‌های فعال</h2></div><a href="<?= e(url('rooms.php')) ?>">مشاهده همه <?= icon('chevron') ?></a></div>
    <div class="room-list">
    <?php if(!$rooms) empty_state('اتاق عمومی فعالی نیست','اولین اتاق را شما بسازید.','rooms'); ?>
    <?php foreach($rooms as $room): $meta=game_meta($room['game_slug']); ?>
      <?php $canEnter=!(int)$room['is_locked'] && ($room['status']==='waiting'||((int)$room['allow_spectators']===1)); ?>
      <article class="room-card"><div class="room-game-icon"><img src="<?= e(asset('icons/games/'.$meta['icon'].'.svg')) ?>" alt=""></div><div class="room-main"><div class="room-title-line"><h3><?= e($room['room_name']) ?></h3><span class="status <?= e($room['status']) ?>"><?= e(room_status_title($room['status'])) ?></span></div><p><?= e($room['game_title']) ?></p><div class="avatar-stack"><span><?= icon('users') ?> <?= e(fa_digits($room['member_count'])) ?> / <?= e(fa_digits($room['max_players'])) ?></span></div></div><?php if($canEnter): ?><a class="btn btn-soft" href="<?= e(url('join.php?room='.$room['id'])) ?>"><?= $room['status']==='waiting'?'ورود':'تماشا' ?></a><?php else: ?><span class="btn btn-disabled">نیازمند دعوت</span><?php endif; ?></article>
    <?php endforeach; ?>
    </div>
  </div>
  <aside class="stats-panel"><h2>آمار من</h2><div class="stat-grid"><div><span><?= icon('trophy') ?></span><strong><?= e(fa_number($stats['total_score'])) ?></strong><small>امتیاز کل</small></div><div><span><?= icon('games') ?></span><strong><?= e(fa_digits($stats['games'])) ?></strong><small>بازی انجام‌شده</small></div><div><span><?= icon('sparkle') ?></span><strong><?= e(fa_digits($stats['wins'])) ?></strong><small>برد</small></div><div><span><?= icon('users') ?></span><strong><?= e(fa_digits($stats['friends'])) ?></strong><small>دوست</small></div></div><a class="btn btn-ghost btn-block" href="<?= e(url('records.php')) ?>">مشاهده رکوردها</a></aside>
</section>

<?php if(!$current): ?><section class="section-block">
  <div class="section-title"><div><span>انتخاب سریع</span><h2>بازی‌های محبوب</h2></div><a href="<?= e(url('games.php')) ?>">همه بازی‌ها <?= icon('chevron') ?></a></div>
  <div class="game-grid">
    <?php foreach($games as $slug=>$game): ?>
    <a class="game-card color-<?= e($game['color']) ?>" href="<?= e(url('create_room.php?game='.$slug)) ?>"><div class="game-icon"><img src="<?= e(asset('icons/games/'.$game['icon'].'.svg')) ?>" alt=""></div><div class="game-card-copy"><h3><?= e($game['title']) ?></h3><p><?= e($game['tagline']) ?></p></div><span class="game-arrow"><?= icon('chevron') ?></span></a>
    <?php endforeach; ?>
  </div>
</section><?php endif; ?>

<?php render_footer('dashboard'); ?>
