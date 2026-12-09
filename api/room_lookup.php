<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$code = preg_replace('/\D+/', '', latin_digits((string)($_GET['code'] ?? ''))) ?? '';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

try {
    if (!throttle('room_lookup', 20, 60, (int)$user['id'])) {
        json_response(['ok'=>false,'message'=>'تعداد جست‌وجوها بیش از حد است.','request_id'=>request_id()],429);
    }
    if (!preg_match('/^\d{6}$/', $code)) throw new RuntimeException('کد بازی باید دقیقاً ۶ رقم باشد.');
    $st = db()->prepare('SELECT r.id,r.room_name,r.status,r.is_locked,r.password_hash,r.allow_spectators,r.max_players,g.title game_title FROM rooms r JOIN games g ON g.slug=r.game_slug WHERE r.room_code=? AND r.deleted_at IS NULL LIMIT 1');
    $st->execute([$code]);
    $room = $st->fetch() ?: throw new RuntimeException('اتاق پیدا نشد.');
    json_response([
        'ok'=>true,
        'room_id'=>(int)$room['id'],
        'room_name'=>(string)$room['room_name'],
        'game_title'=>(string)$room['game_title'],
        'status'=>(string)$room['status'],
        'locked'=>(bool)$room['is_locked'],
        'needs_password'=>!empty($room['password_hash']),
        'spectator_allowed'=>(bool)$room['allow_spectators'],
    ]);
} catch (Throwable $e) {
    $status = $e instanceof RuntimeException ? 404 : 500;
    if ($status === 500) app_log($e, 'room_lookup');
    json_response(['ok'=>false,'message'=>public_error($e),'request_id'=>request_id()],$status);
}
