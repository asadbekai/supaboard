<?php

/*
 * ==========================================================
 * SECURITY_MAINTENANCE.PHP
 * ==========================================================
 *
 * Maintenance and cleanup functions for security system
 * © 2017-2025 board.support. All rights reserved.
 *
 */

require_once('security_middleware.php');

/*
 * ==========================================================
 * CLEANUP FUNCTIONS
 * ==========================================================
 */

// Clean up old security logs based on retention policy
function sb_security_cleanup_old_logs() {
    $retention_days = intval(sb_get_setting('security-log-retention-days', 30));
    
    if ($retention_days <= 0) {
        return ['success' => true, 'message' => 'Log cleanup disabled'];
    }
    
    $query = 'DELETE FROM sb_security_violations WHERE timestamp < DATE_SUB(NOW(), INTERVAL ' . $retention_days . ' DAY)';
    $result = sb_db_query($query);
    
    $affected_rows = sb_db_get('SELECT ROW_COUNT() as count', false);
    $count = $affected_rows ? intval($affected_rows['count']) : 0;
    
    return [
        'success' => true,
        'deleted' => $count,
        'message' => 'Deleted ' . $count . ' old log entries'
    ];
}

// Reset expired rate limit windows
function sb_security_reset_rate_limits() {
    // Delete old rate limit entries (older than 1 hour)
    $query = 'DELETE FROM sb_security_rate_limits WHERE window_start < DATE_SUB(NOW(), INTERVAL 1 HOUR) AND (blocked_until IS NULL OR blocked_until < NOW())';
    $result = sb_db_query($query);
    
    // Clear expired blocks
    $query2 = 'UPDATE sb_security_rate_limits SET blocked_until = NULL WHERE blocked_until < NOW()';
    $result2 = sb_db_query($query2);
    
    $affected_rows = sb_db_get('SELECT ROW_COUNT() as count', false);
    $count = $affected_rows ? intval($affected_rows['count']) : 0;
    
    return [
        'success' => true,
        'cleared' => $count,
        'message' => 'Reset ' . $count . ' rate limit entries'
    ];
}

// Remove expired blacklist entries
function sb_security_expire_blacklist() {
    $query = 'DELETE FROM sb_security_blacklist WHERE expires_at IS NOT NULL AND expires_at < NOW()';
    $result = sb_db_query($query);
    
    $affected_rows = sb_db_get('SELECT ROW_COUNT() as count', false);
    $count = $affected_rows ? intval($affected_rows['count']) : 0;
    
    return [
        'success' => true,
        'expired' => $count,
        'message' => 'Removed ' . $count . ' expired blacklist entries'
    ];
}

// Clear old CAPTCHA challenges
function sb_security_clear_old_challenges() {
    // Delete challenges older than 24 hours
    $query = 'DELETE FROM sb_security_captcha_challenges WHERE created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)';
    $result = sb_db_query($query);
    
    $affected_rows = sb_db_get('SELECT ROW_COUNT() as count', false);
    $count = $affected_rows ? intval($affected_rows['count']) : 0;
    
    return [
        'success' => true,
        'deleted' => $count,
        'message' => 'Deleted ' . $count . ' old CAPTCHA challenges'
    ];
}

/*
 * ==========================================================
 * AGGREGATION & STATISTICS
 * ==========================================================
 */

// Aggregate security metrics for dashboard performance
function sb_security_aggregate_metrics($hours = 24) {
    $period_start = date('Y-m-d H:i:s', time() - ($hours * 3600));
    $period_end = date('Y-m-d H:i:s');
    
    // Count violations by type
    $violations = sb_db_get('SELECT violation_type, COUNT(*) as count FROM sb_security_violations WHERE timestamp >= "' . $period_start . '" GROUP BY violation_type', false);
    
    if ($violations) {
        foreach ($violations as $violation) {
            $query = 'INSERT INTO sb_security_metrics (metric_type, metric_value, period_start, period_end) VALUES ("violation_' . sb_db_escape($violation['violation_type']) . '", ' . intval($violation['count']) . ', "' . $period_start . '", "' . $period_end . '")';
            sb_db_query($query);
        }
    }
    
    return [
        'success' => true,
        'message' => 'Metrics aggregated successfully'
    ];
}

// Clean up old aggregated metrics
function sb_security_cleanup_old_metrics() {
    // Keep metrics for 90 days
    $query = 'DELETE FROM sb_security_metrics WHERE period_end < DATE_SUB(NOW(), INTERVAL 90 DAY)';
    $result = sb_db_query($query);
    
    $affected_rows = sb_db_get('SELECT ROW_COUNT() as count', false);
    $count = $affected_rows ? intval($affected_rows['count']) : 0;
    
    return [
        'success' => true,
        'deleted' => $count,
        'message' => 'Deleted ' . $count . ' old metric entries'
    ];
}

/*
 * ==========================================================
 * MAINTENANCE RUNNER
 * ==========================================================
 */

// Run all maintenance tasks
function sb_security_maintenance_run_all() {
    $results = [];
    
    $results['logs'] = sb_security_cleanup_old_logs();
    $results['rate_limits'] = sb_security_reset_rate_limits();
    $results['blacklist'] = sb_security_expire_blacklist();
    $results['captcha'] = sb_security_clear_old_challenges();
    $results['metrics_cleanup'] = sb_security_cleanup_old_metrics();
    
    return [
        'success' => true,
        'results' => $results,
        'timestamp' => date('Y-m-d H:i:s')
    ];
}

/*
 * ==========================================================
 * AUTO-BAN MANAGEMENT
 * ==========================================================
 */

// Check and auto-ban repeat offenders
function sb_security_check_auto_ban() {
    if (!sb_security_is_enabled('blacklist-auto')) {
        return ['success' => false, 'message' => 'Auto-ban disabled'];
    }
    
    $threshold = intval(sb_get_setting('security-blacklist-threshold', 10));
    $timeframe = 86400; // 24 hours in seconds
    
    // Find IPs with violations exceeding threshold
    $query = 'SELECT ip_address, COUNT(*) as count FROM sb_security_violations WHERE timestamp > DATE_SUB(NOW(), INTERVAL ' . $timeframe . ' SECOND) GROUP BY ip_address HAVING count >= ' . $threshold;
    $offenders = sb_db_get($query, false);
    
    $banned_count = 0;
    
    if ($offenders) {
        foreach ($offenders as $offender) {
            // Check if already banned
            $existing = sb_db_get('SELECT id FROM sb_security_blacklist WHERE type = "ip" AND value = "' . sb_db_escape($offender['ip_address']) . '" AND (expires_at IS NULL OR expires_at > NOW())', false);
            
            if (!$existing) {
                // Auto-ban for 24 hours
                $expires = date('Y-m-d H:i:s', time() + 86400);
                $reason = 'Auto-banned: ' . $offender['count'] . ' violations in 24 hours';
                sb_security_blacklist_add('ip', $offender['ip_address'], $reason, $expires);
                $banned_count++;
            }
        }
    }
    
    return [
        'success' => true,
        'banned' => $banned_count,
        'message' => 'Auto-banned ' . $banned_count . ' IPs'
    ];
}

/*
 * ==========================================================
 * REPORTING
 * ==========================================================
 */

// Generate security report
function sb_security_generate_report($hours = 24) {
    $stats = sb_security_get_stats($hours);
    
    $report = [
        'period' => $hours . ' hours',
        'generated_at' => date('Y-m-d H:i:s'),
        'summary' => [
            'total_violations' => $stats['total_violations'],
            'active_captcha' => $stats['active_captcha'],
            'blacklisted' => $stats['blacklisted'],
            'rate_limited' => $stats['rate_limited']
        ],
        'by_severity' => $stats['by_severity'],
        'by_type' => $stats['by_type'],
        'top_ips' => $stats['top_ips']
    ];
    
    return $report;
}

// Export security logs to CSV
function sb_security_export_logs_csv($hours = 24, $filters = []) {
    $logs = sb_security_get_violations(10000, 0, array_merge($filters, ['hours' => $hours]));
    
    if (!$logs) {
        return false;
    }
    
    $csv = "ID,Timestamp,IP Address,User ID,Violation Type,Severity,Details,Endpoint\n";
    
    foreach ($logs as $log) {
        $csv .= implode(',', [
            $log['id'],
            $log['timestamp'],
            '"' . $log['ip_address'] . '"',
            $log['user_id'] ?: 'N/A',
            '"' . $log['violation_type'] . '"',
            $log['severity'],
            '"' . str_replace('"', '""', $log['details']) . '"',
            '"' . $log['endpoint'] . '"'
        ]) . "\n";
    }
    
    return $csv;
}

/*
 * ==========================================================
 * CRON INTEGRATION
 * ==========================================================
 */

// This function should be called by the main cron job
function sb_security_cron() {
    $results = [];
    
    // Run every hour
    $last_run = sb_get_external_setting('security_cron_last_run');
    $current_time = time();
    
    if (!$last_run || ($current_time - intval($last_run)) > 3600) {
        $results = sb_security_maintenance_run_all();
        $results['auto_ban'] = sb_security_check_auto_ban();
        
        sb_save_external_setting('security_cron_last_run', $current_time);
    }
    
    return $results;
}

?>

