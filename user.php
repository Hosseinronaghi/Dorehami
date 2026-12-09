<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
$viewer=require_login();
$id=(int)($_GET['id']??0);
$service=new UserService();
$target=$service->find($id);
if(!$target || $target['status']!=='active'){http_response_code(404);render_header('کاربر پیدا نشد','friends');empty_state('کاربر پیدا نشد','این پروفایل وجود ندارد یا غیرفعال شده است.','user');render_footer('friends');exit;}
if((int)$target['id']===(int)$viewer['id']) redirect('profile.php');
$canView=$service->canViewRecords((int)$viewer['id'],$target);
$stats=$canView?$service->stats($id):['games'=>0,'total_score'=>0,'wins'=>0,'friends'=>0,'watched'=>0];
$gameStats=[];
if($canView){$stmt=db()->prepare('SELECT game_slug,COUNT(*) games,SUM(score) score,SUM(is_win) wins,MAX(score) best FROM game_records WHERE user_id=? AND is_deleted=0 GROUP BY game_slug ORDER BY score DESC');$stmt->execute([$id]);$gameStats=$stmt->fetchAll();}
$isFriend=(new SocialService())->isFriend((int)$viewer['id'],$id);
render_header('پروفایل '.e($target['display_name']),'friends');
?>
<section class="profile-hero card"><div class="profile-main"><?=avatar($target,'profile-avatar')?><div><span class="online-label"><i></i><?=e(time_ago($target['last_login_at']))?></span><h1><?=e($target['display_name'])?></h1><p>@<?=e($target['username'])?> · عضو از <?=e(fa_digits(date('Y',strtotime($target['created_at']))))?></p></div></div><div class="profile-actions"><?php if($isFriend):?><a class="btn btn-primary" href="<?=e(url('private_chat.php?user='.$id))?>"><?=icon('message')?> پیام خصوصی</a><?php else:?><a class="btn btn-soft" href="<?=e(url('friends.php?q='.urlencode($target['username'])))?>"><?=icon('users')?> افزودن دوست</a><?php endif;?></div></section>
<?php if(!$canView):?>
<div class="card privacy-empty"><?php empty_state('رکوردهای این کاربر خصوصی است','نمایش رکوردها روی حالت «فقط دوستان» یا «مخفی» قرار دارد.','lock');?></div>
<?php else:?>
<section class="record-summary"><article><span><?=icon('trophy')?></span><strong><?=e(fa_number($stats['total_score']))?></strong><small>امتیاز کل</small></article><article><span><?=icon('games')?></span><strong><?=e(fa_digits($stats['games']))?></strong><small>بازی انجام‌شده</small></article><article><span><?=icon('sparkle')?></span><strong><?=e(fa_digits($stats['wins']))?></strong><small>برد</small></article><article><span><?=icon('eye')?></span><strong><?=e(fa_digits($stats['watched']))?></strong><small>تماشا</small></article></section>
<section class="section-block"><div class="section-title"><div><span>عملکرد عمومی</span><h2>رکوردها در بازی‌ها</h2></div></div><div class="record-game-grid"><?php foreach($gameStats as $s):$m=game_meta($s['game_slug']);$badge=$s['game_slug']==='name_family'&&$s['wins']>=3?'استاد اسم و فامیل':($s['wins']>=5?'قهرمان '.$m['title']:'در مسیر حرفه‌ای شدن');?><article class="record-game-card color-<?=e($m['color'])?>"><div class="game-icon xl"><img src="<?=e(asset('icons/games/'.$m['icon'].'.svg'))?>" alt=""></div><div><span><?=e($m['title'])?></span><h3><?=e($badge)?></h3><p><?=e(fa_digits($s['games']))?> بازی · <?=e(fa_digits($s['wins']))?> برد · بهترین امتیاز <?=e(fa_digits($s['best']))?></p></div><strong><?=e(fa_number($s['score']))?></strong></article><?php endforeach;?><?php if(!$gameStats)empty_state('رکوردی ثبت نشده','این کاربر هنوز بازی تمام‌شده‌ای ندارد.','trophy');?></div></section>
<?php endif;?>
<?php render_footer('friends');?>
