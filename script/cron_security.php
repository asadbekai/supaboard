<?php

/*
 * ==========================================================
 * CRON_SECURITY.PHP
 * ==========================================================
 *
 * Security system cron job entry point
 * Run this file via cron every hour
 *
 * Cron example:
 * 0 * * * * php /home/azureuser/supa-board/script/cron_security.php
 * 
 * © 2017-2025 board.support. All rights reserved.
 *
 */

// Set execution time limit
set_time_limit(300); // 5 minutes

// Load Support Board
if (file_exists('../config.php')) {
    require_once('../config.php');
}
require_once('include/functions.php');

// Load security maintenance
require_once('include/security_maintenance.php');

// Log start
error_log('[Security Cron] Starting security maintenance at ' . date('Y-m-d H:i:s'));

try {
    // Run all maintenance tasks
    $results = sb_security_maintenance_run_all();
    
    // Check for auto-ban candidates
    $auto_ban_results = sb_security_check_auto_ban();
    $results['auto_ban'] = $auto_ban_results;
    
    // Log results
    error_log('[Security Cron] Maintenance completed successfully');
    error_log('[Security Cron] Logs cleaned: ' . $results['logs']['deleted']);
    error_log('[Security Cron] Rate limits reset: ' . $results['rate_limits']['cleared']);
    error_log('[Security Cron] Blacklist expired: ' . $results['blacklist']['expired']);
    error_log('[Security Cron] CAPTCHA challenges cleared: ' . $results['captcha']['deleted']);
    error_log('[Security Cron] Auto-banned: ' . $auto_ban_results['banned']);
    
    // Save last run timestamp
    sb_save_external_setting('security_cron_last_run', time());
    sb_save_external_setting('security_cron_last_result', json_encode($results));
    
    echo "Security maintenance completed successfully\n";
    print_r($results);
    
} catch (Exception $e) {
    error_log('[Security Cron] Error: ' . $e->getMessage());
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}

?>

