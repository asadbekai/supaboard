-- ============================================================
-- COMPLETE MIGRATION: Pure Token System
-- ============================================================
-- Purpose: Migrate from USD credits to pure token-based system
-- Date: 2025-10-10
-- Author: Support Board Cloud Team
-- 
-- This migration is IDEMPOTENT - safe to run multiple times
-- ============================================================

-- Set database
-- USE your_database_name;  -- Uncomment and set your database name

SET @dbname = DATABASE();
SET @tablename = 'users';
SET @log_tablename = 'token_usage_log';

SELECT CONCAT('Starting migration for database: ', @dbname) AS status;

-- ============================================================
-- STEP 1: Add token_balance column (if it doesn't exist)
-- ============================================================
SELECT '1. Adding token_balance column...' AS step;

SET @columnname = 'token_balance';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (TABLE_SCHEMA = @dbname)
      AND (TABLE_NAME = @tablename)
      AND (COLUMN_NAME = @columnname)
  ) > 0,
  'SELECT ''✓ token_balance column already exists'' AS status;',
  'ALTER TABLE `users` ADD COLUMN `token_balance` BIGINT NOT NULL DEFAULT 0 COMMENT ''User token wallet balance (actual tokens, not USD)'' AFTER `credits`;'
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- ============================================================
-- STEP 2: Add performance index (if it doesn't exist)
-- ============================================================
SELECT '2. Adding performance index...' AS step;

SET @indexname = 'idx_token_balance';
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE
      (TABLE_SCHEMA = @dbname)
      AND (TABLE_NAME = @tablename)
      AND (INDEX_NAME = @indexname)
  ) > 0,
  'SELECT ''✓ Index already exists'' AS status;',
  'ALTER TABLE `users` ADD INDEX `idx_token_balance` (`token_balance`);'
));
PREPARE addIndexIfNotExists FROM @preparedStatement;
EXECUTE addIndexIfNotExists;
DEALLOCATE PREPARE addIndexIfNotExists;

-- ============================================================
-- STEP 3: Convert existing USD credits to tokens
-- ============================================================
SELECT '3. Converting existing credits to tokens...' AS step;

-- Check if credits column exists
SET @credits_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
                       WHERE TABLE_SCHEMA = @dbname 
                       AND TABLE_NAME = @tablename 
                       AND COLUMN_NAME = 'credits');

SET @conversion_statement = (SELECT IF(
  @credits_exists > 0,
  'UPDATE `users` 
   SET `token_balance` = FLOOR(credits / 0.00003) 
   WHERE credits > 0 AND token_balance = 0;',
  'SELECT ''✓ No credits column to convert'' AS status;'
));

PREPARE convertCredits FROM @conversion_statement;
EXECUTE convertCredits;
DEALLOCATE PREPARE convertCredits;

SELECT CONCAT('✓ Converted credits to tokens for ', ROW_COUNT(), ' users') AS status;

-- ============================================================
-- STEP 4: Make token_usage_log.cost nullable
-- ============================================================
SELECT '4. Updating token_usage_log table...' AS step;

SET @cost_nullable = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES 
   WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = @log_tablename) > 0,
  IF(
    (SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS 
     WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = @log_tablename AND COLUMN_NAME = 'cost') = 'YES',
    'SELECT ''✓ Cost column is already nullable'' AS status;',
    'ALTER TABLE `token_usage_log` 
     MODIFY COLUMN `cost` DECIMAL(10,6) NULL DEFAULT NULL 
     COMMENT ''Cost in USD (deprecated - for backward compatibility only)'';'
  ),
  'SELECT ''✓ token_usage_log table does not exist (will be created automatically)'' AS status;'
));
PREPARE modifyCostColumn FROM @cost_nullable;
EXECUTE modifyCostColumn;
DEALLOCATE PREPARE modifyCostColumn;

-- ============================================================
-- STEP 5: Add comment to credits column marking it as deprecated
-- ============================================================
SELECT '5. Marking credits column as deprecated...' AS step;

SET @deprecate_credits = (SELECT IF(
  @credits_exists > 0,
  'ALTER TABLE `users` 
   MODIFY COLUMN `credits` FLOAT NOT NULL DEFAULT 0 
   COMMENT ''DEPRECATED - Legacy USD credits field, kept for backward compatibility only. Use token_balance instead.'';',
  'SELECT ''✓ No credits column to deprecate'' AS status;'
));

PREPARE deprecateCredits FROM @deprecate_credits;
EXECUTE deprecateCredits;
DEALLOCATE PREPARE deprecateCredits;

-- ============================================================
-- VERIFICATION
-- ============================================================
SELECT '============================================================' AS '';
SELECT 'MIGRATION VERIFICATION' AS '';
SELECT '============================================================' AS '';

SELECT 
    'token_balance column' as item,
    IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
        WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = @tablename AND COLUMN_NAME = 'token_balance') > 0,
       '✓ EXISTS', '✗ MISSING') as status;

SELECT 
    'idx_token_balance index' as item,
    IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS 
        WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = @tablename AND INDEX_NAME = 'idx_token_balance') > 0,
       '✓ EXISTS', '✗ MISSING') as status;

SELECT 
    'token_usage_log.cost nullable' as item,
    IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES 
        WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = @log_tablename) = 0,
       '⚠ TABLE DOES NOT EXIST YET',
       IF((SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS 
           WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = @log_tablename AND COLUMN_NAME = 'cost') = 'YES',
          '✓ NULLABLE', '✗ NOT NULL')) as status;

-- User statistics
SELECT 
    COUNT(*) as total_users,
    SUM(IF(token_balance > 0, 1, 0)) as users_with_tokens,
    SUM(token_balance) as total_tokens,
    ROUND(AVG(token_balance), 0) as avg_tokens_per_user
FROM users;

SELECT '============================================================' AS '';
SELECT '✓ MIGRATION COMPLETED SUCCESSFULLY!' AS '';
SELECT '============================================================' AS '';
SELECT 'Next steps:' AS '';
SELECT '1. Verify token balances are correct' AS '';
SELECT '2. Test token purchase flow' AS '';
SELECT '3. Test token deduction on AI operations' AS '';
SELECT '4. Monitor token_usage_log for proper tracking' AS '';
SELECT '============================================================' AS '';

