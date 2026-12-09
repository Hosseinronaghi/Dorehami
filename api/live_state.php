<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_login();
$roomId = (int)($_GET['room_id'] ?? 0);
$version = max(0, (int)($_GET['version'] ?? 0));
$afterMessage = max(0, (int)($_GET['after_message'] ?? 0));
$afterEvent = max(0, (int)($_GET['after_event'] ?? 0));
$heartbeat = (int)($_GET['heartbeat'] ?? 0) === 1;

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

try {
    if ($roomId < 1) throw new RuntimeException('شناسه اتاق نامعتبر است.');
    if (!poll_throttle('live_state', 180, 60, (int)$user['id'])) {
        json_response(['ok'=>false,'message'=>'درخواست‌های همگام‌سازی بیش از حد است.','request_id'=>request_id()],429);
    }

    $rooms = new RoomService();
    $room = $rooms->find($roomId) ?? throw new RuntimeException('بازی پیدا نشد.');
    $viewerMember = $rooms->requireMember($roomId, (int)$user['id']);

    // Presence is decoupled from every poll to avoid a database write per second.
    if ($heartbeat) {
        db()->prepare('UPDATE room_members SET last_seen_at=NOW() WHERE room_id=? AND user_id=? AND left_at IS NULL')
            ->execute([$roomId, $user['id']]);
    }

    $game = (new GameEngine())->state($roomId, (int)$user['id'], true, $viewerMember);
    // state() can advance a deadline or repair an orphaned room, so read metadata afterwards.
    $room = $rooms->find($roomId) ?? throw new RuntimeException('بازی پیدا نشد.');
    // Reuse one member query for readiness and (when changed) the roster response.
    $roomMembers=$rooms->members($roomId);
    $participants=array_values(array_filter($roomMembers,static fn(array $m):bool=>in_array($m['room_role'],['host','assistant','player'],true)));
    $readyCount=count(array_filter($participants,static fn(array $m):bool=>(int)$m['is_ready']===1));
    $changed = (int)$room['state_version'] !== $version;

    $data = [
        'ok'=>true,
        'changed'=>$changed,
        'presence'=>array_map(static fn(array $m):array=>['user_id'=>(int)$m['user_id'],'is_connected'=>(int)$m['is_connected']],$roomMembers),
        'version'=>(int)$room['state_version'],
        'room'=>[
            'status'=>(string)$room['status'],
            'is_locked'=>(int)$room['is_locked'],
            'host_user_id'=>(int)$room['host_user_id'],
            'next_host_user_id'=>(int)$room['next_host_user_id'],
            'room_icon'=>(string)($room['room_icon'] ?? 'gamepad'),
            'teams'=>$rooms->teams($room),
            'viewer_role'=>(string)$viewerMember['room_role'],
            'participant_count'=>count($participants),
            'ready_count'=>$readyCount,
            'all_ready'=>count($participants)>0&&$readyCount===count($participants)&&!array_filter($participants,static fn($m)=>(int)$m['is_connected']===0),
        ],
        'messages'=>(new ChatService())->roomMessages($roomId, (int)$user['id'], $afterMessage, $room, $game),
        'events'=>[],
        'game'=>$game,
    ];

    if ($changed) $data['members'] = $roomMembers;
    if ((int)$room['host_user_id'] === (int)$user['id']) $data['role_requests'] = $rooms->roleRequests($roomId);

    $events = db()->prepare('SELECT id,message,created_at FROM room_events WHERE room_id=? AND id>? ORDER BY id ASC LIMIT 50');
    $events->execute([$roomId, $afterEvent]);
    $data['events'] = $events->fetchAll();
    json_response($data);
} catch (Throwable $e) {
    app_log($e, 'live_state');
    json_response(['ok'=>false,'message'=>public_error($e),'request_id'=>request_id()],400);
}
