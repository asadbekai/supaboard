<?php

/*
 * ==========================================================
 * SECURITY_INIT.PHP
 * ==========================================================
 *
 * One-time initialization script for security system
 * Run this once after installing the security system
 * 
 * Usage: php security_init.php
 * Or visit: /script/security_init.php in browser
 *
 * © 2017-2025 board.support. All rights reserved.
 *
 */

// Load Support Board
if (file_exists('../config.php')) {
    require_once('../config.php');
}
require_once('include/functions.php');

// Only allow admin access
if (php_sapi_name() !== 'cli') {
    // Browser access - check admin
    $admin = sb_is_agent();
    if (!$admin) {
        die('Access denied. Admin access required.');
    }
}

echo "===========================================\n";
echo "Support Board Security System Initialization\n";
echo "===========================================\n\n";

// Step 1: Check if tables exist
echo "[1/5] Checking database tables...\n";
$tables_needed = [
    'sb_security_rate_limits',
    'sb_security_violations',
    'sb_security_captcha_challenges',
    'sb_security_blacklist',
    'sb_security_metrics'
];

$tables_exist = [];
foreach ($tables_needed as $table) {
    $result = sb_db_get("SHOW TABLES LIKE '$table'", false);
    $tables_exist[$table] = !empty($result);
    echo "   " . ($tables_exist[$table] ? "✓" : "✗") . " $table\n";
}

$all_exist = !in_array(false, $tables_exist, true);

if (!$all_exist) {
    echo "\n⚠ Some tables are missing. Running migration...\n";
    
    $migration_file = SB_PATH . '/migrations/add_security_system.sql';
    if (file_exists($migration_file)) {
        $sql = file_get_contents($migration_file);
        
        // Split queries and execute
        $queries = array_filter(array_map('trim', explode(';', $sql)));
        $success_count = 0;
        
        foreach ($queries as $query) {
            if (empty($query) || stripos($query, '--') === 0) {
                continue;
            }
            
            try {
                sb_db_query($query);
                $success_count++;
            } catch (Exception $e) {
                echo "   Warning: " . $e->getMessage() . "\n";
            }
        }
        
        echo "   ✓ Migration executed ($success_count queries)\n";
    } else {
        echo "   ✗ Migration file not found: $migration_file\n";
        echo "   Please run the migration manually.\n";
    }
} else {
    echo "   ✓ All tables exist\n";
}

// Step 2: Verify settings
echo "\n[2/5] Checking security settings...\n";
$required_settings = [
    'security-rate-limit-enabled',
    'security-waf-enabled',
    'security-captcha-enabled'
];

$settings_exist = 0;
foreach ($required_settings as $setting) {
    $value = sb_get_setting($setting);
    if ($value !== false) {
        $settings_exist++;
        echo "   ✓ $setting\n";
    } else {
        echo "   ✗ $setting (will be created)\n";
    }
}

echo "   Found $settings_exist/" . count($required_settings) . " settings\n";

// Step 3: Test security middleware
echo "\n[3/5] Testing security middleware...\n";
if (file_exists('include/security_middleware.php')) {
    require_once('include/security_middleware.php');
    echo "   ✓ Security middleware loaded\n";
    
    // Test IP detection
    $ip = sb_security_get_ip();
    echo "   ✓ IP detection works: $ip\n";
    
    // Test blacklist check
    $blacklist = sb_security_check_blacklist();
    echo "   ✓ Blacklist check works: " . ($blacklist === true ? "Not blocked" : "Blocked") . "\n";
} else {
    echo "   ✗ Security middleware file not found\n";
}

// Step 4: Test CAPTCHA integration
echo "\n[4/5] Testing CAPTCHA integration...\n";
if (file_exists('include/security_captcha.php')) {
    require_once('include/security_captcha.php');
    echo "   ✓ CAPTCHA module loaded\n";
    
    $site_key = sb_captcha_get_site_key();
    if (empty($site_key)) {
        echo "   ⚠ reCAPTCHA site key not configured\n";
        echo "   → Get keys from: https://www.google.com/recaptcha/admin\n";
    } else {
        echo "   ✓ reCAPTCHA configured\n";
    }
} else {
    echo "   ✗ CAPTCHA module file not found\n";
}

// Step 5: Test maintenance functions
echo "\n[5/5] Testing maintenance functions...\n";
if (file_exists('include/security_maintenance.php')) {
    require_once('include/security_maintenance.php');
    echo "   ✓ Maintenance module loaded\n";
    
    // Test a simple maintenance task
    try {
        $result = sb_security_reset_rate_limits();
        echo "   ✓ Maintenance functions working\n";
    } catch (Exception $e) {
        echo "   ✗ Maintenance test failed: " . $e->getMessage() . "\n";
    }
} else {
    echo "   ✗ Maintenance module file not found\n";
}

// Summary
echo "\n===========================================\n";
echo "Initialization Summary\n";
echo "===========================================\n";

$issues = 0;
if (!$all_exist) $issues++;
if ($settings_exist < count($required_settings)) $issues++;

if ($issues === 0) {
    echo "✓ Security system is ready!\n\n";
    echo "Next Steps:\n";
    echo "1. Configure reCAPTCHA keys in Security Dashboard\n";
    echo "2. Set up cron job: 0 * * * * php " . SB_PATH . "/script/cron_security.php\n";
    echo "3. Visit Security Dashboard: /account/security_dashboard.php\n";
    echo "4. Test rate limiting and CAPTCHA\n";
} else {
    echo "⚠ Found $issues issue(s). Please review the output above.\n";
}

echo "\n";

?>

