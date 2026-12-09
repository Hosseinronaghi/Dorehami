<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_login();
$rooms = new RoomService();
$invite = clean_text((string)($_GET['invite'] ?? $_POST['invite'] ?? ''),80);
$publicRoomId = max(0,(int)($_GET['room'] ?? $_POST['room'] ?? 0));
$manualCode = preg_replace('/\D+/','',latin_digits((string)($_GET['code'] ?? $_POST['code'] ?? ''))) ?? '';
$room = null;

if ($invite !== '') {
    $room = $rooms->byCodeOrInvite($invite);
} elseif ($publicRoomId > 0) {
    $candidate = $rooms->find($publicRoomId);
    if ($candidate && (int)$candidate['is_public'] === 1) $room = $candidate;
} elseif (preg_match('/^\d{6}$/',$manualCode)) {
    $room = $rooms->byCodeOrInvite($manualCode);
}

$adultWarning = $room && $room['game_slug']==='truth_dare' && !empty(json_decode_array($room['settings_json'])['adult_enabled']);
$needsPassword = $room && !empty($room['password_hash']);
$currentRoom = $rooms->currentRoom((int)$user['id']);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if (!throttle('join_room',15,60,(int)$user['id'])) throw new RuntimeException('تعداد تلاش ورود بیش از حد است. کمی صبر کنید.');
        $viaInvite = $invite !== '';
        if ($viaInvite) {
            $room = $rooms->byCodeOrInvite($invite);
        } elseif ($publicRoomId > 0) {
            $room = $rooms->find($publicRoomId);
            if (!$room || (int)$room['is_public'] !== 1) throw new RuntimeException('اتاق عمومی پیدا نشد.');
        } else {
            if (!preg_match('/^\d{6}$/',$manualCode)) throw new RuntimeException('کد ورود باید دقیقاً ۶ رقم باشد.');
            $room = $rooms->byCodeOrInvite($manualCode);
        }
        if (!$room) throw new RuntimeException('اتاق پیدا نشد.');
        $adultWarning = $room['game_slug']==='truth_dare' && !empty(json_decode_array($room['settings_json'])['adult_enabled']);
        $needsPassword = !empty($room['password_hash']);
        if ($adultWarning && empty($_POST['adult_confirm'])) throw new RuntimeException('برای ورود باید هشدار محتوای +۱۸ را تأیید کنید.');
        $rooms->join((int)$room['id'],(int)$user['id'],(string)($_POST['password']??''),!empty($_POST['spectator']),$viaInvite);
        redirect('room.php?id='.$room['id']);
    } catch (Throwable $e) {
        $error = public_error($e);
    }
}

if ($room && $rooms->member((int)$room['id'],(int)$user['id'])) redirect('room.php?id='.$room['id']);

render_header('ورود به بازی','rooms');
page_heading('ورود به بازی',$invite!==''?'دعوت‌نامه معتبر است؛ جزئیات را بررسی و وارد شوید.':($publicRoomId?'ورود مستقیم به اتاق عمومی':'کد عددی ۶ رقمی اتاق را وارد کنید.'));
?>
<div class="join-layout">
  <form method="post" class="card join-card"><?= csrf_field() ?>
    <?php if($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if($currentRoom && (!$room || (int)$currentRoom['id']!==(int)$room['id'])): ?><div class="alert alert-warning">با ورود به اتاق تازه، از «<?=e($currentRoom['room_name'])?>» خارج می‌شوید.</div><?php endif; ?>
    <div class="join-code-icon"><?= icon('rooms') ?></div>
    <?php if($invite!==''): ?>
      <input type="hidden" name="invite" value="<?=e($invite)?>">
      <div class="invite-valid-card"><strong>ورود با لینک دعوت</strong><span>شناسهٔ دعوت برای امنیت نمایش داده نمی‌شود.</span></div>
    <?php elseif($publicRoomId>0): ?>
      <input type="hidden" name="room" value="<?=$publicRoomId?>">
      <div class="invite-valid-card"><strong>اتاق عمومی</strong><span>برای ورود نیازی به دیدن یا کپی کد نیست.</span></div>
    <?php else: ?>
      <label class="field"><span>کد ورود ۶ رقمی</span><input name="code" value="<?= e($manualCode) ?>" required maxlength="6" minlength="6" inputmode="numeric" pattern="[0-9]{6}" dir="ltr" autocomplete="one-time-code" placeholder="۱۲۳۴۵۶"></label>
    <?php endif; ?>

    <?php if($room): ?>
      <div class="found-room"><strong><?= e($room['room_name']) ?></strong><span><?= e($room['game_title']) ?> · <?= e(room_status_title($room['status'])) ?></span></div>
    <?php elseif($publicRoomId>0 || $invite!==''): ?>
      <div class="alert alert-error">این اتاق پیدا نشد یا دیگر عمومی نیست.</div>
    <?php endif; ?>

    <?php if($adultWarning): ?>
      <div class="alert alert-warning"><strong>هشدار محتوای +۱۸</strong><p>مدیر این بازی استفاده از سؤال‌ها یا چالش‌های بزرگسالان را فعال کرده است.</p></div>
      <label class="switch-row single"><input type="checkbox" name="adult_confirm" value="1" required><span class="switch"></span><span><strong>هشدار را خواندم و تأیید می‌کنم</strong></span></label>
    <?php endif; ?>

    <label class="field" data-room-password <?=!$needsPassword?'hidden':''?>><span>رمز اتاق</span><input type="password" name="password" autocomplete="current-password" <?= $needsPassword?'required':'' ?> <?=!$needsPassword?'disabled':''?>></label>
    <?php if(!$room || (int)$room['allow_spectators']===1): ?>
      <label class="switch-row single" data-spectator-option><input type="checkbox" name="spectator" value="1" <?= $room && in_array($room['status'],['playing','paused'],true)?'checked':'' ?>><span class="switch"></span><span><strong>ورود به عنوان تماشاگر</strong></span></label>
    <?php endif; ?>
    <button class="btn btn-primary btn-lg btn-block" <?=($publicRoomId>0||$invite!=='')&&!$room?'disabled':''?>>ورود به بازی</button>
  </form>
  <aside class="join-help"><img src="<?= e(asset('illustrations/invite.svg')) ?>" alt=""><h2>دعوت ساده و امن</h2><p>کد را فقط با دوستانتان به‌اشتراک بگذارید. برای اتاق قفل‌شده، میزبان باید لینک دعوت اختصاصی بفرستد.</p></aside>
</div>
<?php render_footer('rooms',['js/join-room.js']); ?>
