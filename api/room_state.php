<?php
declare(strict_types=1);

// Kept for backwards compatibility. New clients use live_state.php.
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$roomId = (int)($_GET['room_id'] ?? 0);
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

try {
    if (!poll_throttle('room_state', 90, 60, (int)$user['id'])) {
        json_response(['ok'=>false,'message'=>'تعداد درخواست‌ها بیش از حد است.','request_id'=>request_id()],429);
    }
    $rooms = new RoomService();
    $room = $rooms->find($roomId) ?? throw new RuntimeException('بازی پیدا نشد.');
    $member = $rooms->requireMember($roomId, (int)$user['id']);
    $readiness = $rooms->startReadiness($roomId);
    json_response([
        'ok'=>true,
        'version'=>(int)$room['state_version'],
        'status'=>(string)$room['status'],
        'room_icon'=>(string)($room['room_icon'] ?? 'gamepad'),
        'teams'=>$rooms->teams($room),
        'viewer_role'=>(string)$member['room_role'],
        'participant_count'=>count($readiness['participants']),
        'ready_count'=>count($readiness['participants'])-count($readiness['unready']),
        'all_ready'=>(bool)$readiness['all_ready'],
        'members'=>$rooms->members($roomId),
    ]);
} catch (Throwable $e) {
    app_log($e, 'room_state');
    json_response(['ok'=>false,'message'=>public_error($e),'request_id'=>request_id()],400);
}
