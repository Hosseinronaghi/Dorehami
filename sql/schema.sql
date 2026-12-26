SET NAMES utf8mb4;
SET time_zone = '+03:30';

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(100) PRIMARY KEY,
  setting_value TEXT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_cache (
  cache_key CHAR(64) PRIMARY KEY,
  response_json LONGTEXT NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_ai_cache_expires(expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider VARCHAR(30) NOT NULL,
  model VARCHAR(120) NOT NULL,
  task VARCHAR(80) NOT NULL,
  status VARCHAR(20) NOT NULL,
  latency_ms INT UNSIGNED NOT NULL DEFAULT 0,
  error_message VARCHAR(500) NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_ai_logs_created(created_at),
  INDEX idx_ai_logs_provider(provider),
  INDEX idx_ai_logs_task(task)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_provider_state (
  provider VARCHAR(30) PRIMARY KEY,
  fail_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  circuit_open_until DATETIME NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  display_name VARCHAR(80) NOT NULL,
  username VARCHAR(40) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NULL,
  avatar_path VARCHAR(255) NULL,
  role ENUM('user','admin','super_admin') NOT NULL DEFAULT 'user',
  is_guest TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('active','blocked','deleted') NOT NULL DEFAULT 'active',
  record_visibility ENUM('private','friends','public') NOT NULL DEFAULT 'friends',
  guest_records_visible TINYINT(1) NOT NULL DEFAULT 0,
  bio VARCHAR(300) NULL,
  auth_version INT UNSIGNED NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_users_status(status),
  INDEX idx_users_guest(is_guest),
  INDEX idx_users_last_login(last_login_at)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_assignments (
  user_id INT UNSIGNED PRIMARY KEY,
  admin_level ENUM('deputy','games_all','games_selected') NOT NULL DEFAULT 'games_all',
  game_slugs_json JSON NULL,
  updated_by_user_id INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL,
  CONSTRAINT fk_admin_assign_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_admin_assign_by FOREIGN KEY(updated_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS games (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(60) NOT NULL UNIQUE,
  title VARCHAR(100) NOT NULL,
  description VARCHAR(500) NULL,
  icon VARCHAR(60) NOT NULL,
  color VARCHAR(30) NOT NULL DEFAULT 'violet',
  min_players TINYINT UNSIGNED NOT NULL DEFAULT 2,
  max_players TINYINT UNSIGNED NOT NULL DEFAULT 20,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order SMALLINT NOT NULL DEFAULT 100,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rooms (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_code VARCHAR(12) NOT NULL UNIQUE,
  invite_token VARCHAR(80) NOT NULL UNIQUE,
  room_name VARCHAR(100) NOT NULL,
  room_icon VARCHAR(40) NOT NULL DEFAULT 'gamepad',
  game_slug VARCHAR(60) NOT NULL,
  host_user_id INT UNSIGNED NOT NULL,
  next_host_user_id INT UNSIGNED NULL,
  is_public TINYINT(1) NOT NULL DEFAULT 1,
  is_locked TINYINT(1) NOT NULL DEFAULT 0,
  password_hash VARCHAR(255) NULL,
  status ENUM('waiting','playing','paused','ended','closed') NOT NULL DEFAULT 'waiting',
  max_players TINYINT UNSIGNED NOT NULL DEFAULT 12,
  allow_spectators TINYINT(1) NOT NULL DEFAULT 1,
  spectators_can_chat TINYINT(1) NOT NULL DEFAULT 0,
  settings_json JSON NULL,
  state_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  started_at DATETIME NULL,
  ended_at DATETIME NULL,
  deleted_at DATETIME NULL,
  deleted_by_user_id INT UNSIGNED NULL,
  INDEX idx_rooms_deleted(deleted_at),
  INDEX idx_rooms_public_status(is_public,status,updated_at),
  INDEX idx_rooms_game(game_slug,status),
  INDEX idx_rooms_host(host_user_id),
  CONSTRAINT fk_rooms_game FOREIGN KEY(game_slug) REFERENCES games(slug),
  CONSTRAINT fk_rooms_host FOREIGN KEY(host_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS room_members (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_id BIGINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  display_name VARCHAR(80) NOT NULL,
  room_role ENUM('host','judge','assistant','player','spectator') NOT NULL DEFAULT 'player',
  team_id VARCHAR(40) NULL,
  is_ready TINYINT(1) NOT NULL DEFAULT 0,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(500) NULL,
  joined_at DATETIME NOT NULL,
  last_seen_at DATETIME NULL,
  left_at DATETIME NULL,
  history_deleted_at DATETIME NULL,
  history_deleted_by INT UNSIGNED NULL,
  INDEX idx_room_members_history_deleted(history_deleted_at),
  UNIQUE KEY uq_room_user(room_id,user_id),
  INDEX idx_room_members_active(room_id,left_at,room_role),
  INDEX idx_room_members_user(user_id,left_at),
  CONSTRAINT fk_room_members_room FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE CASCADE,
  CONSTRAINT fk_room_members_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS room_messages (
  mafia_session_id BIGINT UNSIGNED NULL,
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_id BIGINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  message TEXT NOT NULL,
  scope ENUM('room','mafia') NOT NULL DEFAULT 'room',
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  deleted_at DATETIME NULL,
  deleted_by_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_room_messages_room(room_id,id),
  INDEX idx_room_messages_deleted(is_deleted,id),
  CONSTRAINT fk_room_messages_room FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE CASCADE,
  CONSTRAINT fk_room_messages_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS room_role_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_id BIGINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  requested_role ENUM('player') NOT NULL DEFAULT 'player',
  status ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_role_requests(room_id,status,id),
  CONSTRAINT fk_role_requests_room FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE CASCADE,
  CONSTRAINT fk_role_requests_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS room_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_id BIGINT UNSIGNED NOT NULL,
  message VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_room_events_room(room_id,id),
  CONSTRAINT fk_room_events_room FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS game_sessions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_id BIGINT UNSIGNED NOT NULL,
  game_slug VARCHAR(60) NOT NULL,
  status ENUM('active','paused','finished','cancelled') NOT NULL DEFAULT 'active',
  current_round INT UNSIGNED NOT NULL DEFAULT 1,
  revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
  state_json JSON NOT NULL,
  started_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  ended_at DATETIME NULL,
  INDEX idx_game_sessions_room(room_id,status,id),
  CONSTRAINT fk_game_sessions_room FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE CASCADE,
  CONSTRAINT fk_game_sessions_game FOREIGN KEY(game_slug) REFERENCES games(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS game_session_players (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id BIGINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  score INT NOT NULL DEFAULT 0,
  private_state_json JSON NULL,
  snapshot_role VARCHAR(20) NULL,
  snapshot_team_id VARCHAR(40) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_session_user(session_id,user_id),
  INDEX idx_session_scores(session_id,score),
  CONSTRAINT fk_gsp_session FOREIGN KEY(session_id) REFERENCES game_sessions(id) ON DELETE CASCADE,
  CONSTRAINT fk_gsp_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS game_records (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id BIGINT UNSIGNED NOT NULL,
  room_id BIGINT UNSIGNED NULL,
  game_slug VARCHAR(60) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  score INT NOT NULL DEFAULT 0,
  rank_no INT UNSIGNED NULL,
  is_win TINYINT(1) NOT NULL DEFAULT 0,
  result_data JSON NULL,
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  deleted_at DATETIME NULL,
  deleted_by_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_records_deleted(is_deleted,deleted_at),
  UNIQUE KEY uq_record_session_user(session_id,user_id),
  INDEX idx_records_user(user_id,created_at),
  INDEX idx_records_game(game_slug,score),
  CONSTRAINT fk_records_session FOREIGN KEY(session_id) REFERENCES game_sessions(id) ON DELETE CASCADE,
  CONSTRAINT fk_records_room FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE SET NULL,
  CONSTRAINT fk_records_game FOREIGN KEY(game_slug) REFERENCES games(slug),
  CONSTRAINT fk_records_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS game_adjustments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id BIGINT UNSIGNED NOT NULL,
  room_id BIGINT UNSIGNED NOT NULL,
  actor_user_id INT UNSIGNED NOT NULL,
  target_user_id INT UNSIGNED NULL,
  action_type ENUM('adjust_score','set_winner','clear_winner') NOT NULL,
  points INT NULL,
  reason VARCHAR(240) NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_adjustments_session(session_id,id),
  INDEX idx_adjustments_room(room_id,id),
  CONSTRAINT fk_adjust_session FOREIGN KEY(session_id) REFERENCES game_sessions(id) ON DELETE CASCADE,
  CONSTRAINT fk_adjust_room FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE CASCADE,
  CONSTRAINT fk_adjust_actor FOREIGN KEY(actor_user_id) REFERENCES users(id),
  CONSTRAINT fk_adjust_target FOREIGN KEY(target_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS game_contents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  game_slug VARCHAR(60) NOT NULL,
  content_type VARCHAR(60) NOT NULL,
  title VARCHAR(255) NOT NULL,
  body TEXT NULL,
  level VARCHAR(60) NULL,
  is_adult TINYINT(1) NOT NULL DEFAULT 0,
  content_json JSON NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_game_contents_identity(game_slug,content_type,title),
  INDEX idx_game_contents_lookup(game_slug,content_type,level,is_active),
  CONSTRAINT fk_game_contents_game FOREIGN KEY(game_slug) REFERENCES games(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS friendships (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  friend_user_id INT UNSIGNED NOT NULL,
  status ENUM('pending','accepted','rejected','blocked') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_friendship(user_id,friend_user_id),
  INDEX idx_friendships_target(friend_user_id,status),
  CONSTRAINT fk_friendships_user FOREIGN KEY(user_id) REFERENCES users(id),
  CONSTRAINT fk_friendships_friend FOREIGN KEY(friend_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS private_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sender_user_id INT UNSIGNED NOT NULL,
  receiver_user_id INT UNSIGNED NOT NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  INDEX idx_private_conversation(sender_user_id,receiver_user_id,id),
  INDEX idx_private_unread(receiver_user_id,is_read,id),
  CONSTRAINT fk_private_sender FOREIGN KEY(sender_user_id) REFERENCES users(id),
  CONSTRAINT fk_private_receiver FOREIGN KEY(receiver_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(60) NOT NULL,
  title VARCHAR(160) NOT NULL,
  body VARCHAR(500) NULL,
  link VARCHAR(255) NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  INDEX idx_notifications_user(user_id,is_read,id),
  CONSTRAINT fk_notifications_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reports (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reporter_user_id INT UNSIGNED NOT NULL,
  target_user_id INT UNSIGNED NULL,
  room_id BIGINT UNSIGNED NULL,
  reason TEXT NOT NULL,
  status ENUM('open','reviewed','closed') NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_reports_status(status,created_at),
  CONSTRAINT fk_reports_reporter FOREIGN KEY(reporter_user_id) REFERENCES users(id),
  CONSTRAINT fk_reports_target FOREIGN KEY(target_user_id) REFERENCES users(id),
  CONSTRAINT fk_reports_room FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bad_words (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  word VARCHAR(100) NOT NULL UNIQUE,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_user_id INT UNSIGNED NULL,
  action VARCHAR(120) NOT NULL,
  details TEXT NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_admin_logs_admin(admin_user_id,id),
  CONSTRAINT fk_admin_logs_admin FOREIGN KEY(admin_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS game_action_requests (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,session_id BIGINT UNSIGNED NOT NULL,actor_user_id INT UNSIGNED NOT NULL,request_id VARCHAR(100) NOT NULL,action_name VARCHAR(80) NOT NULL,created_at DATETIME NOT NULL,UNIQUE KEY uq_action_request(session_id,actor_user_id,request_id),INDEX idx_action_created(created_at),CONSTRAINT fk_action_session FOREIGN KEY(session_id) REFERENCES game_sessions(id) ON DELETE CASCADE,CONSTRAINT fk_action_actor FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS rate_limits (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,bucket VARCHAR(80) NOT NULL,identity_hash CHAR(64) NOT NULL,hits INT UNSIGNED NOT NULL DEFAULT 1,window_started_at DATETIME NOT NULL,expires_at DATETIME NOT NULL,UNIQUE KEY uq_rate(bucket,identity_hash),INDEX idx_rate_exp(expires_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS user_blocks (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,blocker_user_id INT UNSIGNED NOT NULL,blocked_user_id INT UNSIGNED NOT NULL,created_at DATETIME NOT NULL,UNIQUE KEY uq_block(blocker_user_id,blocked_user_id),CONSTRAINT fk_blocker FOREIGN KEY(blocker_user_id) REFERENCES users(id) ON DELETE CASCADE,CONSTRAINT fk_blocked FOREIGN KEY(blocked_user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO settings(setting_key,setting_value,updated_at) VALUES ('room_polling_slow_interval','3000',NOW()),('adaptive_polling_enabled','1',NOW()),('trusted_proxy_headers','0',NOW()),('avatar_max_pixels','16000000',NOW()),('cron_secret','',NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW();

CREATE TABLE IF NOT EXISTS account_recovery_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  code_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  expires_at DATETIME NOT NULL,
  INDEX idx_recovery_user(user_id,used_at,expires_at),
  UNIQUE KEY uq_recovery_hash(code_hash),
  CONSTRAINT fk_recovery_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Version marker
INSERT INTO settings(setting_key,setting_value,updated_at) VALUES ('app_db_version','3.4.0-rc1',NOW())
ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW();


CREATE TABLE IF NOT EXISTS room_bans (
 room_id BIGINT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 banned_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(room_id,user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- OPG 3.2.0 operational schema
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    PRIMARY KEY (id),
    KEY idx_ai_jobs_queue (status, available_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(40) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO schema_migrations(version,applied_at) VALUES ('3.3.0-rc2',NOW())
ON DUPLICATE KEY UPDATE applied_at=VALUES(applied_at);
