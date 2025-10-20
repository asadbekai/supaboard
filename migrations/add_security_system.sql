-- =========================================================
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

