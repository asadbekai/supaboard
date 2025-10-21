<?php

/**
 * Simple Logging Utility - Separates errors from chatbot tracking
 * 
 * Usage:
 * - error_log() with ERROR/WARN → php_errors.log (real errors only)
 * - sb_chatbot_log() → php_chatbot.log (all tracking/debug)
 */

/**
 * Log to chatbot log file (all tracking, debug, AI operations)
 * Use this instead of error_log() for non-error tracking
 * CRITICAL: Only logs to file, never echoes output to prevent JSON pollution
 */
function sb_chatbot_log($message) {
    $log_file = '/var/log/apache2/php_chatbot.log';
    $timestamp = date('d-M-Y H:i:s T');
    // Use error_log with file destination (3) - never echoes to output
    error_log("[{$timestamp}] {$message}\n", 3, $log_file);
}

/**
 * Conditional chatbot log (only if debug mode enabled)
 */
function sb_chatbot_log_debug($message) {
    if (sb_is_logging_enabled()) {
        sb_chatbot_log($message);
    }
}

/**
 * Check if verbose logging is enabled
 */
function sb_is_logging_enabled() {
    // Check if debug/verbose logging is enabled
    static $enabled = null;
    
    if ($enabled === null) {
        // Check environment variable
        $enabled = getenv('CHATBOT_LOGGING') !== 'false';
        
        // Or check a settings file
        $settings = sb_get_setting('chatbot_logging');
        if ($settings === 'false' || $settings === false) {
            $enabled = false;
        }
    }
    
    return $enabled;
}

/**
 * Helper to check if we should log batch operations
 * (Reduces spam from empty checks)
 */
function sb_should_log_batch() {
    static $last_log_time = 0;
    static $consecutive_empty = 0;
    
    $current_time = time();
    
    // If it's been more than 30 seconds, reset
    if ($current_time - $last_log_time > 30) {
        $consecutive_empty = 0;
    }
    
    $last_log_time = $current_time;
    $consecutive_empty++;
    
    // Only log every 15th consecutive empty check (reduces spam)
    return $consecutive_empty % 15 === 1;
}

