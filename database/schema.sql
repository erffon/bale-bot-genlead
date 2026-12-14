-- MySQL 8.0+ (InnoDB, utf8mb4). Import once before enabling webhook delivery.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  user_id BIGINT NOT NULL,
  username VARCHAR(255) NULL,
  first_name VARCHAR(255) NULL,
  last_name VARCHAR(255) NULL,
  language_code VARCHAR(32) NULL,
  is_bot TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (user_id), KEY idx_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chats (
  chat_id BIGINT NOT NULL,
  type VARCHAR(32) NOT NULL,
  title VARCHAR(255) NULL,
  username VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (chat_id), KEY idx_chats_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conversations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  chat_id BIGINT NOT NULL,
  user_id BIGINT NULL,
  update_id BIGINT NOT NULL,
  event_type VARCHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_conversation_update (update_id),
  KEY idx_conversations_chat_created (chat_id, created_at), KEY idx_conversations_user_created (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_states (
  scope_key VARCHAR(191) NOT NULL,
  state_json JSON NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (scope_key), KEY idx_user_states_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leads (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT NOT NULL,
  phone VARCHAR(32) NOT NULL,
  name VARCHAR(100) NOT NULL,
  consented TINYINT(1) NOT NULL DEFAULT 0,
  channel_join_verified TINYINT(1) NOT NULL DEFAULT 0,
  discount_code VARCHAR(64) NULL,
  channel_joined_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_leads_user_id (user_id),
  KEY idx_leads_created_at (created_at),
  KEY idx_leads_channel_verified (channel_join_verified, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS updates (
  update_id BIGINT NOT NULL,
  payload JSON NOT NULL,
  source ENUM('webhook','polling') NOT NULL DEFAULT 'webhook',
  status ENUM('pending','processing','processed','failed') NOT NULL DEFAULT 'pending',
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  lease_until DATETIME NULL,
  last_error VARCHAR(500) NULL,
  created_at DATETIME NOT NULL,
  processed_at DATETIME NULL,
  PRIMARY KEY (update_id), KEY idx_updates_work (status, lease_until, update_id), KEY idx_updates_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  level ENUM('debug','info','warning','error','critical') NOT NULL,
  event VARCHAR(191) NOT NULL,
  context JSON NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id), KEY idx_event_logs_level_created (level, created_at), KEY idx_event_logs_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
