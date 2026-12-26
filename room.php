<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
$user=require_login();
$roomId=(int)($_GET['id']??0);
$rooms=new RoomService();
$room=$rooms->find($roomId);
if(!$room){http_response_code(404);exit('بازی پیدا نشد.');}
try{$member=$rooms->requireMember($roomId,(int)$user['id']);}catch(Throwable){redirect((int)$room['is_public']===1?'join.php?room='.$roomId:'join.php');}
$members=$rooms->members($roomId);
$meta=game_meta($room['game_slug']);
$settings=json_decode_array($room['settings_json']);
$isDowrTeam=$room['game_slug']==='dowr'&&($settings['mode']??'individual')==='team';
$capabilities=GameCapabilities::for((string)$room['game_slug']);
$hasTeams=!empty($capabilities['supports_teams']);
$teams=$hasTeams?$rooms->teams($room):[];
$teamMemberCounts=[];
foreach($members as $tmMember){
    if(!in_array($tmMember['room_role'],['host','assistant','player'],true)) continue;
    if(!empty($tmMember['team_id'])) $teamMemberCounts[(string)$tmMember['team_id']]=(int)($teamMemberCounts[(string)$tmMember['team_id']]??0)+1;
}
$isHost=$rooms->isHost($room,(int)$user['id']);
$isJudge=$member['room_role']==='judge';
$canControl=$isHost||$isJudge;
$participantRoles=['host','assistant','player'];
$canReady=in_array($member['room_role'],$participantRoles,true);
$hostMember=array_values(array_filter($members,fn($m)=>$m['room_role']==='host'))[0]??$user;
$initialGame=null;$initialGameError='';
if($room['status']!=='waiting'){
    try{$initialGame=(new GameEngine())->state($roomId,(int)$user['id'],false);}
    catch(Throwable $e){$initialGameError=public_error($e);app_log($e,'room_initial_state room='.$roomId.' user='.(int)$user['id']);}
}
render_header($room['room_name'],'rooms',['css/game-tables.css']);
?>
<div class="room-page" id="roomApp" data-room-id="<?= $roomId ?>" data-game="<?= e($room['game_slug']) ?>" data-host="<?= $isHost?'1':'0' ?>" data-judge="<?= $isJudge?'1':'0' ?>" data-controller="<?= $canControl?'1':'0' ?>" data-user="<?= (int)$user['id'] ?>">
<section class="room-info-shell" id="roomInfoShell">
  <button class="room-info-toggle" id="roomInfoToggle" type="button" aria-expanded="false" aria-controls="roomInfoPanel"><span><?= icon('more') ?> <?= e($room['room_name']) ?></span><span class="room-info-chevron">⌄</span></button>
  <div class="room-code-card" role="group" aria-label="کد ورود اتاق"><span>کد ورود اتاق</span><strong dir="ltr"><?=e(fa_digits($room['room_code']))?></strong><button type="button" class="btn btn-soft" data-copy="<?=e($room['room_code'])?>">کپی کد</button></div>
  <div class="room-info-panel" id="roomInfoPanel">
<section class="room-banner color-<?= e($meta['color']) ?>">
  <div class="room-banner-main">
    <div class="game-icon xl room-custom-icon"><img src="<?=e(asset('icons/rooms/'.($room['room_icon']?:'gamepad').'.svg'))?>" alt=""></div>
    <div><div class="room-badges"><span class="badge"><?= e($room['is_public']?'عمومی':'خصوصی') ?></span><span class="badge" id="roomLockBadge"><?= (int)$room['is_locked']?'قفل‌شده':'باز' ?></span><span class="badge"><?=e($meta['title'])?></span></div><h1><?= e($room['room_name']) ?></h1><p>میزبان: <span id="hostName"><?= e($hostMember['display_name']) ?></span></p></div>
  </div>
  <div class="room-banner-actions"><span class="connection-chip" id="connectionChip" role="status" aria-live="polite"><i></i><?= icon('wifi') ?> متصل</span><button class="btn btn-white" data-copy="<?= e(url('join.php?invite='.$room['invite_token'])) ?>"><?= icon('copy','icon icon-motion icon-motion-copy') ?> کپی لینک دعوت</button><button class="btn btn-white" type="button" data-share="<?= e(url('join.php?invite='.$room['invite_token'])) ?>" data-share-title="<?=e('دعوت به '.$room['room_name'])?>"><?=icon('share','icon icon-motion icon-motion-share')?> اشتراک دعوت</button><button class="btn btn-white" type="button" id="inviteQrButton" data-qr-value="<?=e(url('join.php?invite='.$room['invite_token']))?>">QR دعوت</button><?php if($canControl && in_array($room['status'],['playing','paused'],true)): ?><button class="btn btn-white" id="pauseGameButton" data-paused="<?=$room['status']==='paused'?'1':'0'?>"><?=$room['status']==='paused'?'▶ ادامه بازی':'⏸ توقف بازی'?></button><?php endif; ?><?php if($isHost): ?><button class="btn btn-white" id="lockButton" data-locked="<?= (int)$room['is_locked'] ?>"><?= icon((int)$room['is_locked']?'unlock':'lock') ?> <?= (int)$room['is_locked']?'باز کردن':'قفل اتاق' ?></button><button class="btn btn-danger-outline" id="closeRoomButton" type="button"><?= icon('close') ?> بستن کامل اتاق</button><?php endif; ?></div>
</section>
  </div>
</section>

<nav class="room-mobile-quick" id="roomMobileQuick" aria-label="دسترسی سریع بازی">
  <button type="button" data-room-drawer="members"><?= icon('users') ?> <span>بازیکنان</span></button>
  <button type="button" data-room-drawer="chat"><?= icon('message') ?> <span>چت</span></button>
  <?php if($isHost): ?><button type="button" data-room-drawer="tools"><?= icon('settings') ?> <span>مدیریت</span></button><?php elseif($isJudge): ?><button type="button" data-room-drawer="judge"><?= icon('settings') ?> <span>داوری</span></button><?php endif; ?>
</nav>
<div class="room-mobile-backdrop" id="roomMobileBackdrop" hidden></div>
<div class="room-layout">
  <main class="room-main-column">
    <section class="card members-card" data-room-panel="members">
      <div class="card-head"><div><span>اعضای بازی</span><h2>بازیکنان و نقش‌ها</h2></div><div class="ready-summary"><strong id="readyCount">۰</strong><small>آماده از <b id="participantCount">۰</b></small></div></div>
      <div class="member-grid team-grouped" id="memberGrid">
      <?php foreach($teams as $tm): $teamMembers=array_values(array_filter($members,fn($m)=>(string)($m['team_id']??'')===(string)$tm['id'])); ?>
        <section class="team-roster team-roster-<?=e($tm['color'])?>" data-team-roster="<?=e($tm['id'])?>">
          <header><span class="team-color-dot"></span><strong><?=e($tm['name'])?></strong><small><?=fa_digits(count($teamMembers))?> نفر</small></header>
          <div class="team-roster-members">
          <?php foreach($teamMembers as $m): $isParticipant=in_array($m['room_role'],$participantRoles,true); ?>
            <article class="member-card team-member team-<?=e($tm['color'])?> <?= $m['room_role']==='spectator'?'spectator':'' ?> <?= $isParticipant?((int)$m['is_ready']?'is-ready':'is-not-ready'):'' ?>" data-member="<?= (int)$m['user_id'] ?>"><?= avatar($m,'avatar') ?><div><strong><?= e($m['display_name']) ?></strong><span><?= e(role_title($m['room_role'])) ?></span></div><?php if($isParticipant): ?><span class="ready-badge"><?= (int)$m['is_ready']?'✓ آماده':'× آماده نیست' ?></span><?php else: ?><span class="role-mini-badge"><?=e(role_title($m['room_role']))?></span><?php endif; ?></article>
          <?php endforeach; ?>
          </div>
        </section>
      <?php endforeach; ?>
      <?php $unassigned=array_values(array_filter($members,fn($m)=>empty($m['team_id']))); if($unassigned): ?>
        <section class="team-roster team-roster-none" data-team-roster=""><header><span class="team-color-dot"></span><strong>بدون تیم</strong><small><?=fa_digits(count($unassigned))?> نفر</small></header><div class="team-roster-members">
        <?php foreach($unassigned as $m): $isParticipant=in_array($m['room_role'],$participantRoles,true); ?><article class="member-card <?= $m['room_role']==='spectator'?'spectator':'' ?> <?= $isParticipant?((int)$m['is_ready']?'is-ready':'is-not-ready'):'' ?>" data-member="<?= (int)$m['user_id'] ?>"><?= avatar($m,'avatar') ?><div><strong><?= e($m['display_name']) ?></strong><span><?= e(role_title($m['room_role'])) ?></span></div><?php if($isParticipant): ?><span class="ready-badge"><?= (int)$m['is_ready']?'✓ آماده':'× آماده نیست' ?></span><?php else: ?><span class="role-mini-badge"><?=e(role_title($m['room_role']))?></span><?php endif; ?></article><?php endforeach; ?>
        </div></section>
      <?php endif; ?>
      </div>

      <?php if($hasTeams && $canReady && $room['status']==='waiting'): ?>
      <div class="team-picker" id="teamPicker"><span>انتخاب تیم<?= $isDowrTeam?' · هر تیم حداکثر ۲ نفر':'' ?></span><?php foreach($teams as $t): $isDowrFull=$isDowrTeam && (int)($teamMemberCounts[$t['id']]??0)>=2 && $member['team_id']!==$t['id']; ?><button type="button" class="team-button <?=e($t['color'])?> <?= $member['team_id']===$t['id']?'active':'' ?>" data-team="<?=e($t['id'])?>" <?= $isDowrFull?'disabled title="تیم کامل است"':'' ?>><?=e($t['name'])?><?= $isDowrTeam?' ('.fa_digits((int)($teamMemberCounts[$t['id']]??0)).'/۲)':'' ?></button><?php endforeach; ?><button type="button" class="team-button none <?= empty($member['team_id'])?'active':'' ?>" data-team="">بدون تیم</button></div>
      <?php endif; ?>

      <div class="room-controls">
        <?php if($canReady && $room['status']==='waiting'): ?><button class="btn ready-toggle <?= (int)$member['is_ready']?'ready-on':'ready-off' ?>" id="readyButton" data-ready="<?= (int)$member['is_ready'] ?>"><span class="ready-icon"><?= (int)$member['is_ready']?'×':'✓' ?></span><span><?= (int)$member['is_ready']?'آماده نیستم':'آماده هستم' ?></span></button><?php endif; ?>
        <?php if($member['room_role']==='spectator'): ?><button class="btn btn-soft" id="requestPlayerButton"><?= icon('user') ?> درخواست بازیکن شدن</button><?php endif; ?><button class="btn btn-danger-outline" id="leaveRoomButton"><?= icon('logout') ?> خروج</button>
      </div>
      <?php if($isHost && $room['status']==='waiting'): ?><div class="start-help"><strong>شرط شروع:</strong> حداقل <?=fa_digits((int)$meta['min'])?> شرکت‌کننده و تیک سبز همه بازیکنان. پرشدن ظرفیت الزامی نیست.<?php if($isDowrTeam): ?><br><strong>دور تیمی:</strong> هر تیم باید دقیقاً ۲ نفر داشته باشد؛ توضیح‌دهنده و حدس‌زن در هر نوبت همان تیم یک‌درمیان جابه‌جا می‌شوند.<?php endif; ?></div><?php endif; ?>
    </section>

    <?php if($room['status']==='waiting' && $isHost): ?>
    <section class="card settings-card" data-room-panel="tools">
      <div class="card-head"><div><span>پیش از شروع</span><h2>تنظیمات و قوانین <?= e($meta['title']) ?></h2></div><?= $isHost?'<span class="hint">تغییرات برای همه اعمال می‌شود</span>':'' ?></div>
      <form id="roomSettingsForm" class="form-grid two">
      <?php foreach($meta['settings'] as $key=>$field):[$label,$type,$default]=$field;$value=$settings[$key]??$default; ?>
        <?php if($type==='select'): ?><label class="field"><span><?= e($label) ?></span><select name="<?= e($key) ?>"><?php foreach($field[3] as $v=>$text): ?><option value="<?= e($v) ?>" <?= (string)$v===(string)$value?'selected':'' ?>><?= e($text) ?></option><?php endforeach; ?></select></label>
        <?php elseif($type==='checkbox'): ?><label class="switch-row single"><input type="checkbox" name="<?= e($key) ?>" value="1" <?= $value?'checked':'' ?>><span class="switch"></span><span><strong><?= e($label) ?></strong></span></label>
        <?php elseif($type==='number'): ?><label class="field"><span><?= e($label) ?></span><input type="number" name="<?= e($key) ?>" value="<?= e($value) ?>" min="<?= e($field[3]) ?>" max="<?= e($field[4]) ?>"></label>
        <?php elseif($type==='textarea'): ?><label class="field span-2"><span><?=e($label)?></span><textarea name="<?=e($key)?>" rows="4"><?=e($value)?></textarea></label>
        <?php elseif($type==='multicheck'): ?><fieldset class="span-2"><legend><?=e($label)?></legend><?php $selected=is_array($value)?$value:explode(',',(string)$value);foreach(($field[3]??[]) as $option=>$optionLabel): ?><label class="switch-row"><input type="checkbox" name="<?=e($key)?>[]" value="<?=e($option)?>" <?=in_array((string)$option,$selected,true)?'checked':''?>><?=e($optionLabel)?></label><?php endforeach; ?></fieldset>
        <?php else: ?><label class="field span-2"><span><?= e($label) ?></span><input name="<?= e($key) ?>" value="<?= e($value) ?>"></label><?php endif; ?>
      <?php endforeach; ?>
      <button class="btn btn-soft span-2" type="submit"><?= icon('settings') ?> ذخیره تنظیمات</button>
      </form>
    </section>

    <?php if($isHost && $hasTeams): ?><section class="card team-editor-card" data-room-panel="tools"><div class="card-head"><div><span>تیم‌ها</span><h2>نام‌گذاری دستی تیم‌ها</h2></div><small>رنگ هر تیم ثابت می‌ماند؛ فقط نام را عوض کنید.</small></div><form id="teamNamesForm" class="form-grid three"><?php $teamLabels=['تیم آبی','تیم قرمز','تیم سبز','تیم زرد','تیم بنفش','تیم نارنجی'];$teamById=[];foreach($teams as $teamRow)$teamById[(string)$teamRow['id']]=$teamRow;for($i=0;$i<6;$i++): $teamId='team_'.($i+1); ?><label class="field"><span><?=e($teamLabels[$i])?></span><input name="team_names[]" maxlength="40" value="<?=e($teamById[$teamId]['name']??'')?>" placeholder="<?=e($teamLabels[$i])?> یا نام دلخواه"></label><?php endfor; ?><button class="btn btn-soft span-2">ذخیره نام تیم‌ها</button></form></section><?php endif; ?>
    <?php endif; ?>

    <section data-room-panel="game" class="card game-stage <?= $room['status']==='waiting'?'is-waiting':'' ?>" id="gameStage" tabindex="-1" aria-live="polite" aria-atomic="false">
      <?php if($room['status']==='waiting'): ?><div class="waiting-stage"><span class="waiting-orbit"><img src="<?= e(asset('icons/games/'.$meta['icon'].'.svg')) ?>" alt=""></span><h2>منتظر شروع بازی</h2><p>همه شرکت‌کنندگان باید آماده باشند؛ سپس میزبان بازی را از همین‌جا شروع می‌کند.</p><?php if($isHost): ?><button class="btn btn-primary btn-lg waiting-start-button" id="startGameButton" type="button" disabled><?= icon('play','icon icon-motion icon-motion-play') ?> شروع بازی</button><small class="waiting-start-hint" id="waitingStartHint">در انتظار آماده‌شدن همه بازیکنان…</small><?php endif; ?><details class="rules-preview"><summary>قوانین این بازی</summary><p><?=nl2br(e((string)($settings['rules']??game_default_rules($room['game_slug']))))?></p></details></div><?php elseif($initialGameError): ?><div class="alert alert-error"><strong>وضعیت بازی از سرور خوانده نشد.</strong><p><?=e($initialGameError)?></p><button class="btn btn-soft" type="button" onclick="location.reload()">تلاش دوباره</button></div><?php else: ?><div class="loading-state"><span class="spinner"></span><p>در حال آماده‌سازی رابط بازی...</p></div><?php endif; ?>
    </section>
  </main>

  <aside class="room-side-column">
    <?php if($isHost): ?><section class="card host-tools" data-room-panel="tools"><div class="card-head"><div><span>مدیریت میزبان</span><h2>کنترل اعضا</h2></div></div><label class="field"><span>جانشین میزبان</span><select id="nextHostSelect"><option value="">انتخاب نشده</option><?php foreach($members as $m)if(in_array($m['room_role'],['assistant','player'],true)&&(int)$m['user_id']!==(int)$user['id']): ?><option value="<?= (int)$m['user_id'] ?>" <?= (int)$room['next_host_user_id']===(int)$m['user_id']?'selected':'' ?>><?= e($m['display_name']) ?></option><?php endif; ?></select></label><div id="roleRequestList" class="role-request-list"></div><div class="host-member-list" id="hostMemberList"></div></section><?php endif; ?>
    <?php if($canControl): ?><section class="card judge-tools" data-room-panel="<?= $isHost?'tools':'judge' ?>"><div class="card-head"><div><span>داوری</span><h2>اصلاح نتیجه و امتیاز</h2></div><span class="badge"><?=e($isHost?'میزبان':'داور')?></span></div><p class="muted">پس از شروع بازی، امتیاز هر بازیکن و حتی برنده نهایی قابل اصلاح است. همه تغییرها در گزارش داوری ثبت می‌شوند.</p><div id="judgePanelPlaceholder" class="judge-panel-placeholder">پس از شروع بازی فعال می‌شود.</div></section><?php endif; ?>
    <section class="card chat-card" data-room-panel="chat"><div class="card-head"><div><span>گفت‌وگو</span><h2>چت بازی</h2></div><span class="chat-online"><i></i> آنلاین</span></div><div class="chat-messages" id="roomMessages"></div><div class="sticker-toolbar"><button type="button" class="sticker-toggle" id="roomStickerToggle" aria-expanded="false">✦ استیکر</button><div class="sticker-picker" id="roomStickerPicker" hidden><?php foreach(['clap'=>'آفرین','fire'=>'عالی','win'=>'بردیم','laugh'=>'خنده','wow'=>'واو','think'=>'فکر کن','heart'=>'دمت گرم','gg'=>'بازی خوب','oops'=>'ای بابا','go'=>'بزن بریم','turn'=>'نوبت تو','trophy'=>'قهرمان'] as $sk=>$sl): ?><button type="button" data-sticker="<?=e($sk)?>" title="<?=e($sl)?>"><img src="<?=e(asset('stickers/'.$sk.'.svg'))?>" alt="<?=e($sl)?>"></button><?php endforeach; ?></div></div><form class="chat-input" id="roomChatForm"><input id="roomChatInput" maxlength="500" aria-label="پیام چت بازی" placeholder="پیام خود را بنویسید..."><button class="icon-btn primary" aria-label="ارسال"><?= icon('send') ?></button></form></section>
    <section class="card events-card" data-room-panel="chat"><div class="card-head"><div><span>رویدادها</span><h2>آخرین تغییرات</h2></div></div><div id="roomEvents" class="event-list"></div></section>
  </aside>
</div>
</div>
<div class="qr-dialog" id="inviteQrDialog" hidden role="dialog" aria-modal="true" aria-labelledby="inviteQrTitle"><div class="qr-dialog-card"><button type="button" class="quick-guide-close" id="inviteQrClose" aria-label="بستن">×</button><h2 id="inviteQrTitle">QR دعوت به بازی</h2><div id="inviteQrCanvas" class="invite-qr"></div><p class="muted">اسکن این کد، لینک دعوت همین بازی را باز می‌کند.</p></div></div>
<script>window.ROOM_BOOT=<?= json_encode(['id'=>$roomId,'version'=>(int)$room['state_version'],'status'=>$room['status'],'game'=>$room['game_slug'],'teams'=>$teams,'members'=>$members,'initialGame'=>$initialGame,'initialGameError'=>$initialGameError,'minPlayers'=>(int)($meta['min']??2)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;</script>
<?php render_footer('rooms',['js/action-intents.js','js/game-ui.js','js/qr.js','js/room.js']); ?>
