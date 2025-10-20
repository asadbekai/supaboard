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








