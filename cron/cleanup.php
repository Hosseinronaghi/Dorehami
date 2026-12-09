<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$cli = PHP_SAPI === 'cli';
$secret = (string)setting('cron_secret','');
$provided = (string)($_SERVER['HTTP_X_CRON_KEY']??$_GET['key'] ?? '');
if(!$cli && ($secret==='' || !hash_equals($secret,$provided))){http_response_code(404);exit;}
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
$pdo=db();
// Prevent overlapping cron jobs and preserve room->session lock order.
$lockName='opg-cleanup-'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,30);
$lock=$pdo->prepare('SELECT GET_LOCK(?,0)');$lock->execute([$lockName]);
if((int)$lock->fetchColumn()!==1)exit('Cleanup already running.');
register_shutdown_function(static function()use($pdo,$lockName):void{try{$q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lockName]);}catch(Throwable){}});
$stale=$pdo->query('SELECT rm.room_id,rm.user_id FROM room_members rm JOIN rooms r ON r.id=rm.room_id WHERE rm.left_at IS NULL AND rm.history_deleted_at IS NULL AND r.status IN("waiting","playing","paused") AND rm.last_seen_at<DATE_SUB(NOW(),INTERVAL 5 MINUTE) ORDER BY rm.last_seen_at LIMIT 100')->fetchAll();
foreach($stale as $m){try{(new RoomService())->leaveIfStale((int)$m['room_id'],(int)$m['user_id']);}catch(Throwable $e){app_log($e,'stale_member');}}
$engine=new GameEngine();
$active=$pdo->query('SELECT room_id FROM game_sessions WHERE status="active" ORDER BY updated_at LIMIT 200')->fetchAll(PDO::FETCH_COLUMN);
foreach($active as $activeRoom)$engine->advanceExpired((int)$activeRoom);
$pdo->exec('UPDATE rooms r SET r.status="closed",r.ended_at=NOW(),r.updated_at=NOW(),r.state_version=r.state_version+1 WHERE r.status="waiting" AND r.updated_at<DATE_SUB(NOW(),INTERVAL 6 HOUR) AND NOT EXISTS(SELECT 1 FROM room_members rm WHERE rm.room_id=r.id AND rm.left_at IS NULL AND rm.last_seen_at>DATE_SUB(NOW(),INTERVAL 6 HOUR)) AND NOT EXISTS(SELECT 1 FROM room_messages m WHERE m.room_id=r.id AND m.created_at>DATE_SUB(NOW(),INTERVAL 6 HOUR))');
$pdo->exec('UPDATE rooms r SET r.status="ended",r.ended_at=NOW(),r.updated_at=NOW(),r.state_version=r.state_version+1 WHERE r.status IN("playing","paused") AND r.updated_at<DATE_SUB(NOW(),INTERVAL 12 HOUR) AND NOT EXISTS(SELECT 1 FROM room_members rm WHERE rm.room_id=r.id AND rm.left_at IS NULL AND rm.last_seen_at>DATE_SUB(NOW(),INTERVAL 12 HOUR)) AND NOT EXISTS(SELECT 1 FROM room_messages m WHERE m.room_id=r.id AND m.created_at>DATE_SUB(NOW(),INTERVAL 12 HOUR))');
$pdo->exec('UPDATE game_sessions gs JOIN rooms r ON r.id=gs.room_id SET gs.status="cancelled",gs.revision=gs.revision+1,gs.ended_at=NOW(),gs.updated_at=NOW() WHERE gs.status IN("active","paused") AND r.status IN("ended","closed")');
$pdo->exec('DELETE rm FROM room_messages rm JOIN rooms r ON r.id=rm.room_id WHERE r.status IN("ended","closed") AND COALESCE(r.ended_at,r.updated_at)<DATE_SUB(NOW(),INTERVAL 30 DAY)');
$pdo->exec('DELETE re FROM room_events re JOIN rooms r ON r.id=re.room_id WHERE r.status IN("ended","closed") AND COALESCE(r.ended_at,r.updated_at)<DATE_SUB(NOW(),INTERVAL 30 DAY)');
$pdo->exec('DELETE FROM notifications WHERE created_at < DATE_SUB(NOW(),INTERVAL 180 DAY)');
$pdo->exec('DELETE gar FROM game_action_requests gar JOIN game_sessions gs ON gs.id=gar.session_id WHERE gar.created_at < DATE_SUB(NOW(),INTERVAL 7 DAY) AND gs.status NOT IN("active","paused")');
$pdo->exec('DELETE FROM account_recovery_codes WHERE expires_at < DATE_SUB(NOW(),INTERVAL 7 DAY) OR used_at < DATE_SUB(NOW(),INTERVAL 7 DAY)');
$pdo->exec('DELETE FROM rate_limits WHERE expires_at < NOW()');
$pdo->exec('DELETE FROM ai_cache WHERE expires_at < NOW()');
$pdo->exec('DELETE FROM ai_logs WHERE created_at < DATE_SUB(NOW(),INTERVAL 90 DAY)');
$pdo->exec('DELETE FROM debug_events WHERE created_at < DATE_SUB(NOW(),INTERVAL 90 DAY) OR (deleted_at IS NOT NULL AND deleted_at < DATE_SUB(NOW(),INTERVAL 7 DAY))');
$pdo->exec('UPDATE ai_jobs SET status="failed",payload_json="{}",updated_at=NOW() WHERE status IN("queued","processing") AND created_at<DATE_SUB(NOW(),INTERVAL 1 DAY)');
$pdo->exec('DELETE FROM ai_jobs WHERE status IN("done","failed") AND updated_at<DATE_SUB(NOW(),INTERVAL 7 DAY)');
foreach(glob(__DIR__.'/../storage/logs/*.log')?:[] as $file)if(is_file($file)&&filemtime($file)<time()-14*86400)@unlink($file);
echo "Cleanup completed at ".date(DATE_ATOM).PHP_EOL;
