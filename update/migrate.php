<?php
declare(strict_types=1);

/**
 * Idempotent database migration for OPG 3.3.0-rc2.
 * MySQL DDL may commit implicitly, so operations are additive/repeatable.
 */
return static function (PDO $pdo, string $fromVersion = '3.2.1', string $toVersion = '3.3.0-rc2'): array {
    // Card-score history lives in the browser. The rc2 database needs no DDL or data backfill.
    if (version_compare($fromVersion, '3.3.0-rc2', '>=') && $toVersion === '3.4.0-rc1') {
        return ['schema_unchanged' => true];
    }
    $report = [];
    $migrationLock='opg-migrate-'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,40);
    $lock=$pdo->prepare('SELECT GET_LOCK(?,0)');$lock->execute([$migrationLock]);
    if((int)$lock->fetchColumn()!==1)throw new RuntimeException('مهاجرت دیتابیس دیگری در حال اجراست؛ کمی بعد تلاش کنید.');
    try {

    $tableExists = static function (string $table) use ($pdo): bool {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $stmt->execute([$table]);
        return (int)$stmt->fetchColumn() > 0;
    };
    $columnExists = static function (string $table, string $column) use ($pdo): bool {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
        $stmt->execute([$table, $column]);
        return (int)$stmt->fetchColumn() > 0;
    };
    $indexExists = static function (string $table, string $index) use ($pdo): bool {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=?');
        $stmt->execute([$table, $index]);
        return (int)$stmt->fetchColumn() > 0;
    };

    if (!$tableExists('settings') || !$tableExists('users') || !$tableExists('rooms')) {
        throw new RuntimeException('ساختار پایه دیتابیس پیدا نشد؛ برای نصب تازه از پوشه install استفاده کنید.');
    }

    // This runs from the staged package too, before its first DDL statement.
    require_once dirname(__DIR__).'/classes/DatabaseSnapshot.php';
    $liveRoot=defined('OPG_LIVE_ROOT')?OPG_LIVE_ROOT:(function_exists('db')?dirname((new ReflectionFunction('db'))->getFileName(),2):dirname(__DIR__));
    $snapshot=DatabaseSnapshot::create($pdo,$liveRoot.'/storage/backups');
    $report[]='پشتیبان دیتابیس پیش از مهاجرت: '.$snapshot;

    // Releases before 3.0 shipped two incompatible debug_events schemas.
    $pdo->exec('CREATE TABLE IF NOT EXISTS room_bans (room_id BIGINT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,banned_by INT UNSIGNED NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(room_id,user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    if ($tableExists('debug_events') && !$columnExists('debug_events', 'event_type')) {
        $legacy = 'debug_events_legacy_300';
        $suffix = 0;
        while ($tableExists($legacy)) {
            $suffix++;
            $legacy = 'debug_events_legacy_300_'.$suffix;
        }
        $pdo->exec('RENAME TABLE `debug_events` TO `'.$legacy.'`');
        $report[] = 'جدول خطاهای قدیمی با نام '.$legacy.' نگهداری شد.';
    }

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS debug_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 event_type VARCHAR(80) NOT NULL,
 request_id VARCHAR(80) NOT NULL,
 user_id BIGINT UNSIGNED NULL,
 room_id BIGINT UNSIGNED NULL,
 route VARCHAR(500) NULL,
 message TEXT NOT NULL,
 context_json LONGTEXT NULL,
 stack_trace LONGTEXT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL,
 PRIMARY KEY (id),
 KEY idx_debug_created (created_at),
 KEY idx_debug_request (request_id),
 KEY idx_debug_room (room_id),
 KEY idx_debug_deleted (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS ai_jobs (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 task VARCHAR(80) NOT NULL,
 payload_json LONGTEXT NOT NULL,
 status ENUM('queued','processing','done','failed') NOT NULL DEFAULT 'queued',
 attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 locked_at DATETIME NULL,
 result_json LONGTEXT NULL,
 last_error TEXT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (id), KEY idx_ai_jobs_queue (status,available_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS schema_migrations (
 version VARCHAR(40) NOT NULL PRIMARY KEY,
 applied_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS game_action_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 session_id BIGINT UNSIGNED NOT NULL,
 actor_user_id INT UNSIGNED NOT NULL,
 request_id VARCHAR(100) NOT NULL,
 action_name VARCHAR(80) NOT NULL,
 created_at DATETIME NOT NULL,
 UNIQUE KEY uq_action_request(session_id,actor_user_id,request_id),
 KEY idx_action_created(created_at),
 CONSTRAINT fk_action_session FOREIGN KEY(session_id) REFERENCES game_sessions(id) ON DELETE CASCADE,
 CONSTRAINT fk_action_actor FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS rate_limits (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 bucket VARCHAR(80) NOT NULL,
 identity_hash CHAR(64) NOT NULL,
 hits INT UNSIGNED NOT NULL DEFAULT 1,
 window_started_at DATETIME NOT NULL,
 expires_at DATETIME NOT NULL,
 UNIQUE KEY uq_rate(bucket,identity_hash),
 KEY idx_rate_exp(expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

    if (!$columnExists('game_sessions', 'revision')) {
        $pdo->exec('ALTER TABLE game_sessions ADD COLUMN revision BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER current_round');
        $report[] = 'نسخه تغییرات جلسه‌های بازی اضافه شد.';
    }
    if (!$indexExists('room_messages', 'idx_room_messages_deleted')) {
        $pdo->exec('ALTER TABLE room_messages ADD INDEX idx_room_messages_deleted(is_deleted,id)');
        $report[] = 'ایندکس تاریخچه پیام‌های اتاق اضافه شد.';
    }

    // Normalize the old Dowr vocabulary before enforcing an identity key.
    $pdo->exec("UPDATE game_contents SET level='normal',updated_at=NOW() WHERE game_slug='dowr' AND level='medium'");
    $pdo->exec("UPDATE game_contents SET content_json=JSON_OBJECT('category','general'),updated_at=NOW() WHERE game_slug='dowr' AND content_type='word' AND (content_json IS NULL OR JSON_LENGTH(content_json)=0)");
    if (!$indexExists('game_contents', 'uq_game_contents_identity')) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS game_contents_duplicates_backup LIKE game_contents');
        $pdo->exec('INSERT IGNORE INTO game_contents_duplicates_backup SELECT older.* FROM game_contents older WHERE EXISTS(SELECT 1 FROM game_contents newer WHERE newer.game_slug=older.game_slug AND newer.content_type=older.content_type AND newer.title=older.title AND newer.id<older.id)');
        $pdo->exec('DELETE older FROM game_contents older JOIN game_contents newer ON newer.game_slug=older.game_slug AND newer.content_type=older.content_type AND newer.title=older.title AND newer.id<older.id');
        $pdo->exec('ALTER TABLE game_contents ADD UNIQUE KEY uq_game_contents_identity(game_slug,content_type,title)');
        $report[] = 'محتوای تکراری حذف و شناسه یکتای بانک محتوا اضافه شد.';
    }

    $packs = [
        dirname(__DIR__).'/sql/content_pack_core_3_0_0.sql',
        dirname(__DIR__).'/sql/content_pack_dowr_3_0_0.sql',
    ];
    foreach($packs as $pack){
        if(!is_file($pack))throw new RuntimeException('بسته محتوایی لازم پیدا نشد: '.basename($pack));
        $packSql=file_get_contents($pack);
        if($packSql===false||trim($packSql)==='')throw new RuntimeException('بسته محتوایی قابل خواندن نیست: '.basename($pack));
        require_once dirname(__DIR__).'/classes/SqlScript.php';
        $statementCount=SqlScript::run($pdo,$pack);
        $report[]=basename($pack).': '.$statementCount.' دستور اجرا شد.';
    }
    $report[] = 'بانک‌های تکمیلی همه بازی‌ها و بیش از هزار واژه بازی دور نصب شد.';

    // Migrate bundled presets only; uploaded/custom images are untouched.
    $avatarMap = [
        'assets/avatars/v2/human_woman_1.svg'=>'assets/avatars/v3/woman_sunrise.svg',
        'assets/avatars/v2/human_woman_2.svg'=>'assets/avatars/v3/woman_lilac.svg',
        'assets/avatars/v2/human_woman_3.svg'=>'assets/avatars/v3/woman_sunrise.svg',
        'assets/avatars/v2/human_woman_4.svg'=>'assets/avatars/v3/woman_lilac.svg',
        'assets/avatars/v2/human_woman_5.svg'=>'assets/avatars/v3/woman_sunrise.svg',
        'assets/avatars/v2/human_woman_6.svg'=>'assets/avatars/v3/woman_lilac.svg',
        'assets/avatars/v2/human_man_1.svg'=>'assets/avatars/v3/man_ocean.svg',
        'assets/avatars/v2/human_man_2.svg'=>'assets/avatars/v3/man_amber.svg',
        'assets/avatars/v2/human_man_3.svg'=>'assets/avatars/v3/man_ocean.svg',
        'assets/avatars/v2/human_man_4.svg'=>'assets/avatars/v3/man_amber.svg',
        'assets/avatars/v2/human_man_5.svg'=>'assets/avatars/v3/man_ocean.svg',
        'assets/avatars/v2/human_man_6.svg'=>'assets/avatars/v3/man_amber.svg',
        'assets/avatars/v2/robot.svg'=>'assets/avatars/v3/robot_orbit.svg',
        'assets/avatars/v2/cat.svg'=>'assets/avatars/v3/cat_mint.svg',
        'assets/avatars/v2/dog.svg'=>'assets/avatars/v3/fox_coral.svg',
        'assets/avatars/v2/fox.svg'=>'assets/avatars/v3/fox_coral.svg',
        'assets/avatars/v2/panda.svg'=>'assets/avatars/v3/panda_cloud.svg',
        'assets/avatars/v2/alien.svg'=>'assets/avatars/v3/alien_neon.svg',
        'assets/avatars/v2/astronaut.svg'=>'assets/avatars/v3/astronaut_nova.svg',
        'assets/avatars/v2/wizard.svg'=>'assets/avatars/v3/alien_neon.svg',
        'assets/avatars/v2/ninja.svg'=>'assets/avatars/v3/astronaut_nova.svg',
        'assets/avatars/v2/hero.svg'=>'assets/avatars/v3/robot_orbit.svg',
    ];
    $avatarUpdate = $pdo->prepare('UPDATE users SET avatar_path=?,updated_at=NOW() WHERE avatar_path=?');
    foreach ($avatarMap as $old => $new) {
        $avatarUpdate->execute([$new, $old]);
    }
    foreach (range(1,9) as $number) {
        $suffix=str_pad((string)$number,2,'0',STR_PAD_LEFT);
        $avatarUpdate->execute(['assets/avatars/v3/'.($number%2===0?'woman_lilac.svg':'woman_sunrise.svg'),'assets/avatars/presets/female_'.$suffix.'.svg']);
        $avatarUpdate->execute(['assets/avatars/v3/'.($number%2===0?'man_amber.svg':'man_ocean.svg'),'assets/avatars/presets/male_'.$suffix.'.svg']);
    }

    // Enforce one active room membership per account, keeping the newest one.
    $duplicates = $pdo->query(<<<'SQL'
SELECT rm.user_id,MAX(rm.id) keep_id
FROM room_members rm
JOIN rooms r ON r.id=rm.room_id
WHERE rm.left_at IS NULL AND r.deleted_at IS NULL AND r.status IN('waiting','playing','paused')
GROUP BY rm.user_id HAVING COUNT(*)>1
SQL)->fetchAll(PDO::FETCH_ASSOC);
    $leaveOld = $pdo->prepare(<<<'SQL'
UPDATE room_members rm
JOIN rooms r ON r.id=rm.room_id
SET rm.left_at=NOW(),rm.is_ready=0
WHERE rm.user_id=? AND rm.id<>? AND rm.left_at IS NULL
  AND r.deleted_at IS NULL AND r.status IN('waiting','playing','paused')
SQL);
    foreach ($duplicates as $row) {
        $leaveOld->execute([(int)$row['user_id'], (int)$row['keep_id']]);
    }
    if ($duplicates) {
        $report[] = 'عضویت‌های فعال تکراری کاربران یکپارچه شد.';
    }

    // Repair active rooms whose original host is no longer an active member.
    $orphanRooms = $pdo->query(<<<'SQL'
SELECT r.id
FROM rooms r
LEFT JOIN room_members host_rm ON host_rm.room_id=r.id AND host_rm.user_id=r.host_user_id AND host_rm.left_at IS NULL
WHERE r.deleted_at IS NULL AND r.status IN('waiting','playing','paused') AND host_rm.id IS NULL
SQL)->fetchAll(PDO::FETCH_COLUMN);
    $firstMember = $pdo->prepare("SELECT user_id FROM room_members WHERE room_id=? AND left_at IS NULL AND room_role IN('host','assistant','player') ORDER BY FIELD(room_role,'assistant','player','host'),id LIMIT 1");
    $promoteRoom = $pdo->prepare('UPDATE rooms SET host_user_id=?,state_version=state_version+1,updated_at=NOW() WHERE id=?');
    $promoteMember = $pdo->prepare("UPDATE room_members SET room_role='host' WHERE room_id=? AND user_id=? AND left_at IS NULL");
    $closeRoom = $pdo->prepare("UPDATE rooms SET status='closed',ended_at=NOW(),state_version=state_version+1,updated_at=NOW() WHERE id=?");
    foreach ($orphanRooms as $roomId) {
        $firstMember->execute([(int)$roomId]);
        $newHost = (int)($firstMember->fetchColumn() ?: 0);
        if ($newHost > 0) {
            $promoteRoom->execute([$newHost, (int)$roomId]);
            $promoteMember->execute([(int)$roomId, $newHost]);
        } else {
            $closeRoom->execute([(int)$roomId]);
        }
    }
    if ($orphanRooms) {
        $report[] = 'میزبان اتاق‌های رهاشده بازسازی شد.';
    }

    $pdo->exec('DELETE FROM game_action_requests WHERE created_at<DATE_SUB(NOW(),INTERVAL 7 DAY)');
    $pdo->exec('DELETE FROM rate_limits WHERE expires_at<NOW()');

    $settings = [
        'room_polling_slow_interval'=>'3000',
        'adaptive_polling_enabled'=>'1',
        'trusted_proxy_headers'=>'0',
        'avatar_max_pixels'=>'16000000',
        'cron_secret'=>'',
    ];
    $save = $pdo->prepare('INSERT INTO settings(setting_key,setting_value,updated_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE setting_key=VALUES(setting_key)');
    foreach ($settings as $key => $default) {
        $save->execute([$key, $default]);
    }

    SqlScript::run($pdo,__DIR__.'/../sql/content_pack_media_3_3_0.sql');
    SqlScript::run($pdo,__DIR__.'/../sql/content_pack_extra_3_3_0.sql');
    $pdo->exec("INSERT IGNORE INTO settings(setting_key,setting_value,updated_at) VALUES ('ai_judging_queue_enabled','0',NOW())");
    if(!$columnExists('room_messages','mafia_session_id'))$pdo->exec('ALTER TABLE room_messages ADD COLUMN mafia_session_id BIGINT UNSIGNED NULL');
    $pdo->exec("UPDATE game_contents SET content_json=REPLACE(REPLACE(REPLACE(content_json,'2c7e91a5.wav','2c7e91a5.mp3'),'8a4bd221.wav','8a4bd221.mp3'),'4de7c903.wav','4de7c903.mp3') WHERE game_slug='guess_song'");
    // The updater is the only authority that marks app_db_version after the
    // migration, file copy and installed-manifest verification have succeeded.
    // DDL cannot be rolled back on MySQL; do not claim a completed release here.
    $report[] = 'تغییرات افزایشی اسکیما اجرا شدند؛ ثبت نسخه نهایی پس از تأیید فایل‌ها انجام می‌شود.';

    return $report;
    } finally {
        $release=$pdo->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$migrationLock]);
    }
};
