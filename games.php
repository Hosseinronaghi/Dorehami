<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
$user=require_login();
$current=(new RoomService())->currentRoom((int)$user['id']);
$switching=!empty($_GET['switch']);
$stmt=db()->query('SELECT * FROM games ORDER BY sort_order,title');
$dbGames=[];foreach($stmt->fetchAll() as $g)$dbGames[$g['slug']]=$g;
render_header('بازی‌ها','games');
page_heading('انتخاب بازی','هر بازی تنظیمات و اتاق اختصاصی خودش را دارد.',$current&&!$switching?'<a class="btn btn-primary" href="'.e(url('room.php?id='.$current['id'])).'">بازگشت به بازی فعال</a>':'<a class="btn btn-soft" href="'.e(url('join.php')).'">'.icon('rooms').' ورود با کد</a>');
?>
<?php if($current&&!$switching): ?><div class="alert alert-warning"><strong>هم‌اکنون عضو «<?=e($current['room_name'])?>» هستید.</strong><p>ساخت یا ورود به اتاق دیگر شما را از اتاق فعلی خارج می‌کند.</p><a class="btn btn-soft" href="<?=e(url('games.php?switch=1'))?>">می‌خواهم بازی دیگری بسازم</a></div><?php endif; ?>
<p><a class="btn btn-soft" href="<?=e(url('card_scores.php'))?>"><?=icon('trophy')?> امتیازشمار بازی‌های کارتی حضوری</a> <a class="btn btn-soft" href="<?=e(url('board_scores.php'))?>">بازی‌های رومیزی</a></p>
<div class="filter-bar"><div class="search-box"><?= icon('search') ?><input id="gameSearch" placeholder="جست‌وجوی بازی..."></div><div class="chips"><button class="chip active" data-game-filter="all">همه</button><button class="chip" data-game-filter="social">دورهمی</button><button class="chip" data-game-filter="thinking">فکری</button><button class="chip" data-game-filter="media">حدسی</button></div></div>
<div class="game-grid large" id="gameGrid">
<?php foreach(game_catalog() as $slug=>$game): $active=(int)($dbGames[$slug]['is_active']??0)===1; $category=in_array($slug,['spy','mafia','twenty_questions','quiz'],true)?'thinking':(in_array($slug,['guess_image','guess_song','guess_movie','lip_reading'],true)?'media':'social'); ?>
<article class="game-card game-card-large color-<?= e($game['color']) ?>" data-name="<?= e($game['title'].' '.$game['tagline']) ?>" data-category="<?= e($category) ?>">
  <div class="game-top"><div class="game-icon xl"><img src="<?= e(asset('icons/games/'.$game['icon'].'.svg')) ?>" alt=""></div><span class="game-badge <?= $active?'active':'soon' ?>"><?= $active?'فعال':'به‌زودی' ?></span></div>
  <h3><?= e($game['title']) ?></h3><p><?= e($game['description']) ?></p><div class="game-meta"><span><?= icon('users') ?> <?= e(fa_digits($game['min'])) ?> تا <?= e(fa_digits($game['max'])) ?> نفر</span></div>
  <?php if($active&&(!$current||$switching)): ?><a class="btn btn-primary btn-block" href="<?= e(url('create_room.php?game='.$slug.($switching?'&switch=1':''))) ?>">ساخت بازی <?= icon('chevron') ?></a><?php elseif($active): ?><button class="btn btn-disabled btn-block" disabled>ابتدا وضعیت اتاق فعال را مشخص کنید</button><?php else: ?><button class="btn btn-disabled btn-block" disabled>به‌زودی</button><?php endif; ?>
</article>
<?php endforeach; ?>
</div>
<?php render_footer('games'); ?>
