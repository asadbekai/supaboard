-- --------------------------------------------------------
-- COMPLETE SQL SCHEMA FOR SUPPORT BOARD CLOUD
-- --------------------------------------------------------
-- This includes both:
-- 1. Cloud management tables (without sb_ prefix)  
-- 2. Support Board application tables (with sb_ prefix)
-- --------------------------------------------------------

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET NAMES utf8 */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

-- ========================================
-- CLOUD MANAGEMENT TABLES (without sb_ prefix)
-- Used by account/functions.php
-- ========================================

-- Cloud messenger management
CREATE TABLE IF NOT EXISTS `messenger` (
  `token` varchar(255) NOT NULL,
  `page_id` varchar(255) NOT NULL,
  `page_token` varchar(500) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cloud settings 
CREATE TABLE IF NOT EXISTS `settings` (
  `name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` longtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cloud users (customers)
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `first_name` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
  `last_name` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `phone` varchar(15) COLLATE utf8_unicode_ci DEFAULT '',
  `password` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
  `membership` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `membership_expiration` varchar(10) COLLATE utf8_unicode_ci NOT NULL,
  `token` varchar(50) COLLATE utf8_unicode_ci NOT NULL,
  `last_activity` datetime NOT NULL,
  `creation_time` datetime NOT NULL,
  `email_confirmed` tinyint(1) NOT NULL,
  `phone_confirmed` tinyint(1) NOT NULL,
  `customer_id` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `extra` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `token_balance` BIGINT NOT NULL DEFAULT 0 COMMENT 'User token wallet balance (actual tokens, not USD)',
  `credits` float NOT NULL DEFAULT 0 COMMENT 'DEPRECATED - Legacy USD credits field, kept for backward compatibility only. Use token_balance instead.',
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `phone` (`phone`),
  KEY `idx_token_balance` (`token_balance`)
) ENGINE=InnoDB AUTO_INCREMENT=52 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

-- Cloud user data
CREATE TABLE IF NOT EXISTS `users_data` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0',
  `value` text COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `UD1` (`user_id`),
  CONSTRAINT `UD1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=311 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cloud WhatsApp
CREATE TABLE IF NOT EXISTS `whatsapp` (
  `token` varchar(255) NOT NULL,
  `phone_number_id` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cloud agents
CREATE TABLE IF NOT EXISTS `agents` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) NOT NULL DEFAULT 0,
  `email` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  KEY `FK_agents_users` (`admin_id`),
  CONSTRAINT `FK_agents_users` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci ROW_FORMAT=COMPACT;

-- Cloud membership counter
CREATE TABLE IF NOT EXISTS `membership_counter` (
  `user_id` int(11) DEFAULT NULL,
  `count` int(11) NOT NULL,
  `date` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL,
  KEY `FK_membership_counter_users` (`user_id`),
  CONSTRAINT `FK_membership_counter_users` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cloud token usage log (tracks actual AI token consumption)
CREATE TABLE IF NOT EXISTS `token_usage_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `conversation_id` int(11) DEFAULT NULL,
  `operation_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tokens_used` int(11) NOT NULL DEFAULT 0,
  `cost` decimal(10,6) NULL DEFAULT NULL COMMENT 'Cost in USD (deprecated - for backward compatibility only)',
  `timestamp` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `FK_token_usage_users` (`user_id`),
  KEY `idx_timestamp` (`timestamp`),
  KEY `idx_user_timestamp` (`user_id`, `timestamp`),
  CONSTRAINT `FK_token_usage_users` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cloud audio transcription log (tracks audio duration in seconds)
CREATE TABLE IF NOT EXISTS `audio_transcription_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `conversation_id` int(11) DEFAULT NULL,
  `duration_seconds` decimal(10,2) NOT NULL DEFAULT 0 COMMENT 'Audio duration in seconds',
  `file_size` int(11) DEFAULT NULL COMMENT 'File size in bytes',
  `model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT 'whisper-1',
  `timestamp` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `FK_audio_transcription_users` (`user_id`),
  KEY `idx_timestamp` (`timestamp`),
  KEY `idx_user_timestamp` (`user_id`, `timestamp`),
  CONSTRAINT `FK_audio_transcription_users` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- SUPPORT BOARD APPLICATION TABLES (with sb_ prefix)
-- Used by script/include/functions.php
-- ========================================

-- Support Board users
CREATE TABLE IF NOT EXISTS `sb_users` (
  `id` INT NOT NULL AUTO_INCREMENT, 
  `first_name` VARCHAR(100) NOT NULL, 
  `last_name` VARCHAR(100) NOT NULL, 
  `password` VARCHAR(100), 
  `email` VARCHAR(191) UNIQUE, 
  `profile_image` VARCHAR(191), 
  `user_type` VARCHAR(10) NOT NULL, 
  `creation_time` DATETIME NOT NULL, 
  `token` VARCHAR(50) NOT NULL UNIQUE, 
  `last_activity` DATETIME, 
  `typing` INT DEFAULT -1, 
  `department` TINYINT, 
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Support Board user data
CREATE TABLE IF NOT EXISTS `sb_users_data` (
  `id` INT NOT NULL AUTO_INCREMENT, 
  `user_id` INT NOT NULL, 
  `slug` VARCHAR(191) NOT NULL, 
  `name` VARCHAR(191) NOT NULL, 
  `value` TEXT NOT NULL, 
  PRIMARY KEY (id), 
  FOREIGN KEY (user_id) REFERENCES sb_users(id) ON DELETE CASCADE, 
  UNIQUE INDEX sb_users_data_index (user_id, slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Support Board conversations
CREATE TABLE IF NOT EXISTS `sb_conversations` (
  `id` int NOT NULL AUTO_INCREMENT, 
  `user_id` INT NOT NULL, 
  `title` VARCHAR(191), 
  `creation_time` DATETIME NOT NULL, 
  `status_code` TINYINT DEFAULT 0, 
  `department` SMALLINT, 
  `agent_id` INT, 
  `source` VARCHAR(2), 
  `extra` VARCHAR(191), 
  `extra_2` VARCHAR(191), 
  `extra_3` VARCHAR(191), 
  `tags` VARCHAR(191), 
  PRIMARY KEY (id), 
  FOREIGN KEY (agent_id) REFERENCES sb_users(id) ON DELETE CASCADE, 
  FOREIGN KEY (user_id) REFERENCES sb_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Support Board messages
CREATE TABLE IF NOT EXISTS `sb_messages` (
  `id` int NOT NULL AUTO_INCREMENT, 
  `user_id` INT NOT NULL, 
  `message` TEXT NOT NULL, 
  `creation_time` DATETIME NOT NULL, 
  `status_code` TINYINT DEFAULT 0, 
  `attachments` TEXT, 
  `payload` TEXT, 
  `conversation_id` INT NOT NULL, 
  PRIMARY KEY (id), 
  FOREIGN KEY (user_id) REFERENCES sb_users(id) ON DELETE CASCADE, 
  FOREIGN KEY (conversation_id) REFERENCES sb_conversations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Support Board settings
CREATE TABLE IF NOT EXISTS `sb_settings` (
  `name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` longtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Support Board reports
CREATE TABLE IF NOT EXISTS `sb_reports` (
  `id` INT NOT NULL AUTO_INCREMENT, 
  `name` VARCHAR(100) NOT NULL, 
  `value` TEXT NOT NULL, 
  `creation_time` DATETIME NOT NULL, 
  `external_id` VARCHAR(100), 
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Support Board messaging platforms (duplicated with sb_ prefix)
CREATE TABLE IF NOT EXISTS `sb_messenger` (
  `token` varchar(255) NOT NULL,
  `page_id` varchar(255) NOT NULL,
  `page_token` varchar(500) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `sb_whatsapp` (
  `token` varchar(255) NOT NULL,
  `phone_number_id` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Data exporting was unselected.

/*!40103 SET TIME_ZONE=IFNULL(@OLD_TIME_ZONE, 'system') */;
/*!40101 SET SQL_MODE=IFNULL(@OLD_SQL_MODE, '') */;
/*!40014 SET FOREIGN_KEY_CHECKS=IFNULL(@OLD_FOREIGN_KEY_CHECKS, 1) */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40111 SET SQL_NOTES=IFNULL(@OLD_SQL_NOTES, 1) */;-- =========================================================
-- SECURITY SYSTEM DATABASE MIGRATION
-- =========================================================
-- This migration adds comprehensive security features including
-- rate limiting, WAF, CAPTCHA challenges, and security monitoring
-- =========================================================

-- Table: sb_security_rate_limits
-- Purpose: Track request rates per user and IP address
CREATE TABLE IF NOT EXISTS `sb_security_rate_limits` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT DEFAULT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `endpoint` VARCHAR(100) NOT NULL,
  `request_count` INT NOT NULL DEFAULT 1,
  `window_start` DATETIME NOT NULL,
  `last_request` DATETIME NOT NULL,
  `blocked_until` DATETIME DEFAULT NULL,
  INDEX `idx_user_id` (`user_id`),
  INDEX `idx_ip_address` (`ip_address`),
  INDEX `idx_window_start` (`window_start`),
  INDEX `idx_endpoint` (`endpoint`),
  INDEX `idx_blocked_until` (`blocked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: sb_security_violations
-- Purpose: Log all security events and violations
CREATE TABLE IF NOT EXISTS `sb_security_violations` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT DEFAULT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `violation_type` VARCHAR(50) NOT NULL,
  `severity` ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'medium',
  `details` TEXT,
  `user_agent` VARCHAR(500),
  `endpoint` VARCHAR(100),
  `request_data` TEXT,
  `timestamp` DATETIME NOT NULL,
  INDEX `idx_timestamp` (`timestamp`),
  INDEX `idx_ip_address` (`ip_address`),
  INDEX `idx_user_id` (`user_id`),
  INDEX `idx_violation_type` (`violation_type`),
  INDEX `idx_severity` (`severity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: sb_security_captcha_challenges
-- Purpose: Track CAPTCHA requirements for users/IPs
CREATE TABLE IF NOT EXISTS `sb_security_captcha_challenges` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT DEFAULT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `reason` VARCHAR(100) NOT NULL,
  `required_until` DATETIME NOT NULL,
  `attempts` INT NOT NULL DEFAULT 0,
  `solved` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  INDEX `idx_user_id` (`user_id`),
  INDEX `idx_ip_address` (`ip_address`),
  INDEX `idx_required_until` (`required_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: sb_security_blacklist
-- Purpose: Manage permanent and temporary bans
CREATE TABLE IF NOT EXISTS `sb_security_blacklist` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `type` ENUM('ip', 'user', 'ip_range') NOT NULL,
  `value` VARCHAR(100) NOT NULL,
  `reason` VARCHAR(255) NOT NULL,
  `expires_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `created_by` INT DEFAULT NULL,
  INDEX `idx_type_value` (`type`, `value`),
  INDEX `idx_expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: sb_security_metrics
-- Purpose: Store aggregated security metrics for dashboard
CREATE TABLE IF NOT EXISTS `sb_security_metrics` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `metric_type` VARCHAR(50) NOT NULL,
  `metric_value` INT NOT NULL DEFAULT 0,
  `period_start` DATETIME NOT NULL,
  `period_end` DATETIME NOT NULL,
  INDEX `idx_metric_type` (`metric_type`),
  INDEX `idx_period` (`period_start`, `period_end`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default security settings
INSERT INTO `sb_settings` (`name`, `value`) VALUES
('security-rate-limit-enabled', 'true'),
('security-rate-limit-messages-per-min', '10'),
('security-rate-limit-messages-per-min-ip', '20'),
('security-rate-limit-conversations-per-10min', '5'),
('security-rate-limit-conversations-per-10min-ip', '10'),
('security-rate-limit-login-per-15min-ip', '5'),
('security-rate-limit-api-per-min', '60'),
('security-waf-enabled', 'true'),
('security-captcha-enabled', 'true'),
('security-captcha-threshold', '3'),
('security-captcha-site-key', ''),
('security-captcha-secret-key', ''),
('security-suspicious-detection', 'true'),
('security-blacklist-auto', 'true'),
('security-blacklist-threshold', '10'),
('security-log-retention-days', '30')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

-- ========================================
-- MIGRATION: Add Audio Transcription Duration Tracking
-- ========================================
-- Date: October 13, 2025
-- Purpose: Replace token-based transcription tracking with duration-based tracking
-- 
-- This migration adds the audio_transcription_log table to track
-- audio transcription usage by duration (seconds/minutes) instead of tokens.
-- 
-- SAFE TO RUN: Uses IF NOT EXISTS - won't fail if table already exists
-- ========================================

-- Check if table already exists
SELECT 'Checking if audio_transcription_log table exists...' as Status;

-- Create audio transcription log table
CREATE TABLE IF NOT EXISTS `audio_transcription_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `conversation_id` int(11) DEFAULT NULL,
  `duration_seconds` decimal(10,2) NOT NULL DEFAULT 0 COMMENT 'Audio duration in seconds',
  `file_size` int(11) DEFAULT NULL COMMENT 'File size in bytes',
  `model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT 'whisper-1',
  `timestamp` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `FK_audio_transcription_users` (`user_id`),
  KEY `idx_timestamp` (`timestamp`),
  KEY `idx_user_timestamp` (`user_id`, `timestamp`),
  CONSTRAINT `FK_audio_transcription_users` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'Migration complete! audio_transcription_log table created successfully.' as Status;

-- Verify table structure
SELECT 'Verifying table structure...' as Status;
DESCRIBE audio_transcription_log;

-- Show row count (should be 0 for new installations)
SELECT COUNT(*) as initial_row_count FROM audio_transcription_log;

SELECT '✅ Migration completed successfully!' as Status;
SELECT 'Audio transcription will now be tracked by duration (minutes) instead of tokens.' as Info;








