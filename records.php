<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
$user=require_login();
$game=clean_text((string)($_GET['game']??''),60);
$result=(string)($_GET['result']??'');
$days=max(0,min(3650,(int)($_GET['days']??0)));
$where=['gr.user_id=?','gr.is_deleted=0'];$args=[(int)$user['id']];
if($game!==''){$where[]='gr.game_slug=?';$args[]=$game;}
if($result==='win')$where[]='gr.is_win=1';elseif($result==='finished')$where[]='gr.is_win=0';
if($days>0)$where[]='gr.created_at>=DATE_SUB(NOW(),INTERVAL '.$days.' DAY)';
$sql='SELECT gr.*,r.room_name,gs.started_at,gs.ended_at FROM game_records gr LEFT JOIN rooms r ON r.id=gr.room_id LEFT JOIN game_sessions gs ON gs.id=gr.session_id WHERE '.implode(' AND ',$where).' ORDER BY gr.id DESC LIMIT 200';
$stmt=db()->prepare($sql);$stmt->execute($args);$records=$stmt->fetchAll();
$stmt=db()->prepare('SELECT game_slug,COUNT(*) games,SUM(score) score,SUM(is_win) wins,MAX(score) best FROM game_records WHERE user_id=? AND is_deleted=0 GROUP BY game_slug ORDER BY score DESC');$stmt->execute([$user['id']]);$summary=$stmt->fetchAll();
$totals=(new UserService())->stats((int)$user['id']);
$gameOptions=db()->query('SELECT slug,title FROM games WHERE is_active=1 ORDER BY sort_order,title')->fetchAll();
render_header('رکوردها','records');page_heading('رکوردهای من','هر بازی قبلی را باز کن و جزئیات کامل Session، امتیازها و بایگانی آن را ببین.');
?>
<section class="record-summary"><article><span><?= icon('trophy') ?></span><strong><?= e(fa_number($totals['total_score'])) ?></strong><small>امتیاز کل</small></article><article><span><?= icon('games') ?></span><strong><?= e(fa_digits($totals['games'])) ?></strong><small>بازی انجام‌شده</small></article><article><span><?= icon('sparkle') ?></span><strong><?= e(fa_digits($totals['wins'])) ?></strong><small>برد</small></article><article><span><?= icon('eye') ?></span><strong><?= e(fa_digits($totals['watched'])) ?></strong><small>تماشا</small></article></section>
<section class="section-block"><div class="section-title"><div><span>بر اساس بازی</span><h2>افتخارات و عملکرد</h2></div></div><div class="record-game-grid"><?php foreach($summary as $s):$m=game_meta($s['game_slug']);$badge=$s['game_slug']==='name_family'&&$s['wins']>=3?'استاد اسم و فامیل':($s['wins']>=5?'قهرمان '.$m['title']:'در مسیر حرفه‌ای شدن'); ?><article class="record-game-card color-<?= e($m['color']) ?>"><div class="game-icon xl"><img src="<?= e(asset('icons/games/'.$m['icon'].'.svg')) ?>" alt=""></div><div><span><?= e($m['title']) ?></span><h3><?= e($badge) ?></h3><p><?= e(fa_digits($s['games'])) ?> بازی · <?= e(fa_digits($s['wins'])) ?> برد · بهترین امتیاز <?= e(fa_digits($s['best'])) ?></p></div><strong><?= e(fa_number($s['score'])) ?></strong></article><?php endforeach; ?><?php if(!$summary) empty_state('رکوردی ثبت نشده','پس از پایان بازی‌ها، امتیاز و رتبه اینجا ذخیره می‌شود.','trophy'); ?></div></section>
<section class="section-block card"><div class="card-head"><div><span>بایگانی قابل مرور</span><h2>تاریخچه بازی‌ها</h2></div><small class="muted"><?=e(fa_digits(count($records)))?> مورد</small></div>
<form class="filter-bar record-filter" method="get"><select name="game"><option value="">همه بازی‌ها</option><?php foreach($gameOptions as $g):?><option value="<?=e($g['slug'])?>" <?=$game===$g['slug']?'selected':''?>><?=e($g['title'])?></option><?php endforeach;?></select><select name="result"><option value="">همه نتایج</option><option value="win" <?=$result==='win'?'selected':''?>>برد</option><option value="finished" <?=$result==='finished'?'selected':''?>>پایان بدون برد</option></select><select name="days"><option value="0">همه تاریخ‌ها</option><option value="7" <?=$days===7?'selected':''?>>۷ روز اخیر</option><option value="30" <?=$days===30?'selected':''?>>۳۰ روز اخیر</option><option value="90" <?=$days===90?'selected':''?>>۹۰ روز اخیر</option><option value="365" <?=$days===365?'selected':''?>>یک سال اخیر</option></select><button class="btn btn-soft">فیلتر</button></form>
<div class="record-history-list"><?php foreach($records as $r):$m=game_meta($r['game_slug']); ?><a class="record-history-card color-<?=e($m['color'])?>" href="<?=e(url('record_detail.php?id='.$r['id']))?>"><div class="game-icon"><img src="<?=e(asset('icons/games/'.$m['icon'].'.svg'))?>" alt=""></div><div><h3><?=e($m['title'])?> · <?=e($r['room_name']??'اتاق حذف‌شده')?></h3><p><?=e(time_ago($r['created_at']))?> · رتبه <?=e(fa_digits($r['rank_no']??'—'))?> · <?= $r['is_win']?'برنده':'پایان بازی' ?></p></div><div class="record-score"><strong><?=e(fa_number($r['score']))?></strong><small>مشاهده جزئیات ←</small></div></a><?php endforeach;?><?php if(!$records) empty_state('بازی‌ای با این فیلتر پیدا نشد','فیلترها را تغییر بده یا بعد از چند بازی دوباره اینجا را ببین.','games');?></div></section>
<?php render_footer('records'); ?>
