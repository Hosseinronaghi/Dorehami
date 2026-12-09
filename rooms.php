<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
$user=require_login();
$game=clean_text((string)($_GET['game']??''),60);
$rooms=(new RoomService())->publicRooms(50,$game?:null);
render_header('اتاق‌ها','rooms');
page_heading('اتاق‌های عمومی','فقط اتاق‌های عمومی در این فهرست نمایش داده می‌شوند.','<a class="btn btn-primary" href="'.e(url('games.php')).'">'.icon('plus').' ساخت بازی</a>');
?>
<div class="filter-bar"><div class="search-box"><?= icon('search') ?><input id="roomSearch" placeholder="جست‌وجوی نام اتاق..."></div><a class="btn btn-soft" href="<?= e(url('join.php')) ?>">ورود با کد یا لینک</a></div>
<div class="room-grid" id="roomGrid">
<?php if(!$rooms) empty_state('اتاقی پیدا نشد','بازی مورد علاقه‌ات را انتخاب و یک اتاق عمومی بساز.','rooms'); ?>
<?php foreach($rooms as $room):$meta=game_meta($room['game_slug']);$full=(int)$room['member_count']>=(int)$room['max_players'];$spectate=in_array($room['status'],['playing','paused'],true)||$full;$canEnter=!(int)$room['is_locked']&&(!$spectate||(int)$room['allow_spectators']===1); ?>
<article class="room-tile" data-name="<?= e($room['room_name'].' '.$room['game_title']) ?>">
  <div class="room-tile-head"><div class="game-icon"><img src="<?= e(asset('icons/games/'.$meta['icon'].'.svg')) ?>" alt=""></div><span class="status <?= e($room['status']) ?>"><?= e(room_status_title($room['status'])) ?></span></div>
  <h3><?= e($room['room_name']) ?></h3><p><?= e($room['game_title']) ?></p>
  <div class="room-tile-meta"><span><?= icon('users') ?> <?= e(fa_digits($room['member_count'])) ?> از <?= e(fa_digits($room['max_players'])) ?></span><span><?= !empty($room['needs_password'])?icon('lock').' رمزدار':icon('unlock').' بدون رمز' ?></span></div>
  <?php if($canEnter): ?><a class="btn btn-primary btn-block" href="<?= e(url('join.php?room='.$room['id'])) ?>"><?= $spectate?'ورود به‌عنوان تماشاگر':'ورود سریع' ?></a><?php else: ?><span class="btn btn-disabled btn-block"><?= (int)$room['is_locked']?'ورود فقط با لینک دعوت':'ظرفیت تکمیل است' ?></span><?php endif; ?>
</article>
<?php endforeach; ?>
</div>
<?php render_footer('rooms'); ?>
