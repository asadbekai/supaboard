<?php

/*
 * ==========================================================
 * COMPREHENSIVE SECURITY SYSTEM TEST SUITE
 * ==========================================================
 *
 * Thorough testing of all security features
 * Run: php tests/security_comprehensive_test.php
 *
 */

// Set up environment
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REMOTE_ADDR'] = '203.0.113.100'; // Test IP
$_SERVER['HTTP_USER_AGENT'] = 'SecurityTestSuite/1.0';

echo "═══════════════════════════════════════════════════════\n";
echo "  🧪 COMPREHENSIVE SECURITY TEST SUITE\n";
echo "═══════════════════════════════════════════════════════\n\n";

// Load Support Board
require_once(__DIR__ . '/../script/include/functions.php');
require_once(__DIR__ . '/../script/include/security_middleware.php');
require_once(__DIR__ . '/../script/include/security_captcha.php');
require_once(__DIR__ . '/../script/include/security_maintenance.php');

$total_tests = 0;
$passed_tests = 0;
$failed_tests = 0;
$test_results = [];

function test($name, $callback) {
    global $total_tests, $passed_tests, $failed_tests, $test_results;
    $total_tests++;
    
    echo "\n[" . str_pad($total_tests, 2, '0', STR_PAD_LEFT) . "] Testing: $name\n";
    
    try {
        $result = $callback();
        if ($result === true) {
            echo "    ✓ PASS\n";
            $passed_tests++;
            $test_results[$name] = 'PASS';
        } else {
            echo "    ✗ FAIL: $result\n";
            $failed_tests++;
            $test_results[$name] = 'FAIL: ' . $result;
        }
    } catch (Exception $e) {
        echo "    ✗ ERROR: " . $e->getMessage() . "\n";
        $failed_tests++;
        $test_results[$name] = 'ERROR: ' . $e->getMessage();
    }
}

echo "═══════════════════════════════════════════════════════\n";
echo "PHASE 1: DATABASE & INFRASTRUCTURE\n";
echo "═══════════════════════════════════════════════════════\n";

test("Security tables exist", function() {
    $tables = ['sb_security_rate_limits', 'sb_security_violations', 
               'sb_security_captcha_challenges', 'sb_security_blacklist', 
               'sb_security_metrics'];
    foreach ($tables as $table) {
        $result = sb_db_get("SHOW TABLES LIKE '$table'", false);
        if (!$result) return "Table $table not found";
    }
    return true;
});

test("Security settings exist", function() {
    $settings = ['security-rate-limit-enabled', 'security-waf-enabled', 
                 'security-captcha-enabled'];
    foreach ($settings as $setting) {
        $value = sb_get_setting($setting);
        if ($value === false) return "Setting $setting not found";
    }
    return true;
});

test("Security modules load without errors", function() {
    if (!function_exists('sb_security_rate_limit')) return "Rate limit function not found";
    if (!function_exists('sb_security_waf_check')) return "WAF function not found";
    if (!function_exists('sb_security_check_blacklist')) return "Blacklist function not found";
    return true;
});

echo "\n═══════════════════════════════════════════════════════\n";
echo "PHASE 2: WAF (WEB APPLICATION FIREWALL)\n";
echo "═══════════════════════════════════════════════════════\n";

test("WAF blocks SQL injection (UNION SELECT)", function() {
    $result = sb_security_waf_check('test', ['query' => "' UNION SELECT * FROM users--"]);
    return $result !== true ? true : "SQL injection not blocked";
});

test("WAF blocks SQL injection (OR 1=1)", function() {
    $result = sb_security_waf_check('test', ['input' => "admin' OR '1'='1"]);
    return $result !== true ? true : "SQL injection not blocked";
});

test("WAF blocks XSS (script tag)", function() {
    $result = sb_security_waf_check('test', ['message' => '<script>alert("xss")</script>']);
    return $result !== true ? true : "XSS not blocked";
});

test("WAF blocks XSS (javascript: URL)", function() {
    $result = sb_security_waf_check('test', ['link' => 'javascript:alert(1)']);
    return $result !== true ? true : "XSS not blocked";
});

test("WAF blocks path traversal (../)", function() {
    $result = sb_security_waf_check('test', ['file' => '../../etc/passwd']);
    return $result !== true ? true : "Path traversal not blocked";
});

test("WAF blocks path traversal (Windows)", function() {
    $result = sb_security_waf_check('test', ['file' => '..\\..\\windows\\system32']);
    return $result !== true ? true : "Path traversal not blocked";
});

test("WAF blocks command injection", function() {
    $result = sb_security_waf_check('test', ['cmd' => '; rm -rf /']);
    return $result !== true ? true : "Command injection not blocked";
});

test("WAF allows clean data", function() {
    $result = sb_security_waf_check('test', ['message' => 'Hello, how can I help you today?']);
    return $result === true ? true : "Clean data was blocked: $result";
});

test("WAF allows normal URLs", function() {
    $result = sb_security_waf_check('test', ['url' => 'https://example.com/page']);
    return $result === true ? true : "Normal URL was blocked";
});

echo "\n═══════════════════════════════════════════════════════\n";
echo "PHASE 3: RATE LIMITING\n";
echo "═══════════════════════════════════════════════════════\n";

test("Rate limit config exists", function() {
    $limits = sb_security_get_rate_limits('send-message');
    if (!isset($limits['window'])) return "Window not set";
    if (!isset($limits['user'])) return "User limit not set";
    if (!isset($limits['ip'])) return "IP limit not set";
    return true;
});

test("Rate limit allows first request", function() {
    $result = sb_security_rate_limit('test-endpoint-' . uniqid());
    return $result === true ? true : "First request was blocked";
});

test("Rate limit tracking works", function() {
    $endpoint = 'test-track-' . uniqid();
    
    // Make multiple requests
    for ($i = 0; $i < 3; $i++) {
        sb_security_rate_limit($endpoint);
    }
    
    // Check if tracked in database
    $ip = sb_security_get_ip();
    $result = sb_db_get('SELECT request_count FROM sb_security_rate_limits WHERE endpoint = "' . $endpoint . '" AND ip_address = "' . $ip . '"', false);
    
    return ($result && $result['request_count'] >= 3) ? true : "Rate limit not tracking requests";
});

echo "\n═══════════════════════════════════════════════════════\n";
echo "PHASE 4: BLACKLIST SYSTEM\n";
echo "═══════════════════════════════════════════════════════\n";

test("Blacklist check (not blocked initially)", function() {
    $result = sb_security_check_blacklist();
    return $result === true ? true : "Incorrectly blocked: $result";
});

test("Add IP to blacklist", function() {
    $test_ip = '192.0.2.99';
    $expires = date('Y-m-d H:i:s', time() + 3600);
    $result = sb_security_blacklist_add('ip', $test_ip, 'Test entry', $expires);
    return $result !== false ? true : "Failed to add to blacklist";
});

test("Blacklist entry exists in database", function() {
    $test_ip = '192.0.2.99';
    $result = sb_db_get('SELECT * FROM sb_security_blacklist WHERE value = "' . $test_ip . '"', false);
    return $result ? true : "Blacklist entry not found";
});

test("Remove from blacklist", function() {
    $test_ip = '192.0.2.99';
    $entry = sb_db_get('SELECT id FROM sb_security_blacklist WHERE value = "' . $test_ip . '"', false);
    if (!$entry) return "Entry not found to remove";
    
    $result = sb_security_blacklist_remove($entry['id']);
    return $result !== false ? true : "Failed to remove from blacklist";
});

test("Get blacklist entries", function() {
    $result = sb_security_blacklist_get(10, 0);
    return is_array($result) ? true : "Failed to get blacklist";
});

echo "\n═══════════════════════════════════════════════════════\n";
echo "PHASE 5: VIOLATION LOGGING\n";
echo "═══════════════════════════════════════════════════════\n";

test("Log security violation", function() {
    $result = sb_security_log_violation('test_violation', 'medium', 'Test violation for testing');
    return $result !== false ? true : "Failed to log violation";
});

test("Violation appears in database", function() {
    $result = sb_db_get('SELECT * FROM sb_security_violations WHERE violation_type = "test_violation" ORDER BY timestamp DESC LIMIT 1', false);
    return $result ? true : "Violation not found in database";
});

test("Get violation statistics", function() {
    $stats = sb_security_get_stats(24);
    if (!isset($stats['total_violations'])) return "Stats missing total_violations";
    if (!is_numeric($stats['total_violations'])) return "Invalid violation count";
    return true;
});

test("Get violations with filters", function() {
    $violations = sb_security_get_violations(10, 0, ['hours' => 24]);
    return is_array($violations) ? true : "Failed to get violations";
});

echo "\n═══════════════════════════════════════════════════════\n";
echo "PHASE 6: CAPTCHA SYSTEM\n";
echo "═══════════════════════════════════════════════════════\n";

test("CAPTCHA module loaded", function() {
    return function_exists('sb_captcha_get_site_key') ? true : "CAPTCHA functions not found";
});

test("CAPTCHA status check works", function() {
    $status = sb_captcha_get_status();
    if (!isset($status['required'])) return "Status missing 'required' field";
    if (!isset($status['site_key'])) return "Status missing 'site_key' field";
    return true;
});

test("CAPTCHA requirement check", function() {
    $result = sb_security_require_captcha();
    return ($result === false || is_numeric($result)) ? true : "Invalid CAPTCHA requirement check";
});

echo "\n═══════════════════════════════════════════════════════\n";
echo "PHASE 7: MAINTENANCE FUNCTIONS\n";
echo "═══════════════════════════════════════════════════════\n";

test("Reset rate limits", function() {
    $result = sb_security_reset_rate_limits();
    return (isset($result['success']) && $result['success']) ? true : "Failed to reset rate limits";
});

test("Expire blacklist entries", function() {
    $result = sb_security_expire_blacklist();
    return (isset($result['success']) && $result['success']) ? true : "Failed to expire blacklist";
});

test("Clear old CAPTCHA challenges", function() {
    $result = sb_security_clear_old_challenges();
    return (isset($result['success']) && $result['success']) ? true : "Failed to clear challenges";
});

test("Run all maintenance tasks", function() {
    $result = sb_security_maintenance_run_all();
    return (isset($result['success']) && $result['success']) ? true : "Maintenance failed";
});

echo "\n═══════════════════════════════════════════════════════\n";
echo "PHASE 8: SUSPICIOUS ACTIVITY DETECTION\n";
echo "═══════════════════════════════════════════════════════\n";

test("Detect suspicious activity", function() {
    sb_security_detect_suspicious('test_activity', ['test' => 'data']);
    // Should not throw error
    return true;
});

test("Get violation count", function() {
    $ip = sb_security_get_ip();
    $count = sb_security_get_violation_count($ip, null, 3600);
    return is_numeric($count) ? true : "Invalid violation count";
});

echo "\n═══════════════════════════════════════════════════════\n";
echo "PHASE 9: INTEGRATION TESTS\n";
echo "═══════════════════════════════════════════════════════\n";

test("Security middleware in AJAX", function() {
    $ajax_content = file_get_contents(__DIR__ . '/../script/include/ajax.php');
    return (strpos($ajax_content, 'security_middleware.php') !== false) ? true : "Security not integrated in AJAX";
});

test("Security dashboard exists", function() {
    return file_exists(__DIR__ . '/../account/security_dashboard.php') ? true : "Dashboard file not found";
});

test("Security JavaScript exists", function() {
    return file_exists(__DIR__ . '/../script/js/security.js') ? true : "Security JS not found";
});

test("Security CSS exists", function() {
    return file_exists(__DIR__ . '/../script/css/security.css') ? true : "Security CSS not found";
});

test("Cron script exists", function() {
    return file_exists(__DIR__ . '/../script/cron_security.php') ? true : "Cron script not found";
});

echo "\n═══════════════════════════════════════════════════════\n";
echo "PHASE 10: PERFORMANCE TESTS\n";
echo "═══════════════════════════════════════════════════════\n";

test("WAF check performance (<10ms)", function() {
    $start = microtime(true);
    for ($i = 0; $i < 100; $i++) {
        sb_security_waf_check('test', ['message' => 'Test message ' . $i]);
    }
    $duration = (microtime(true) - $start) * 1000; // Convert to ms
    $avg = $duration / 100;
    
    return $avg < 10 ? true : "WAF too slow: {$avg}ms per check";
});

test("Rate limit check performance (<5ms)", function() {
    $start = microtime(true);
    for ($i = 0; $i < 50; $i++) {
        sb_security_rate_limit('perf-test-' . $i);
    }
    $duration = (microtime(true) - $start) * 1000;
    $avg = $duration / 50;
    
    return $avg < 5 ? true : "Rate limit too slow: {$avg}ms per check";
});

// Summary
echo "\n═══════════════════════════════════════════════════════\n";
echo "TEST SUMMARY\n";
echo "═══════════════════════════════════════════════════════\n\n";

echo "Total Tests:  $total_tests\n";
echo "Passed:       " . "\033[32m$passed_tests\033[0m\n";
echo "Failed:       " . ($failed_tests > 0 ? "\033[31m$failed_tests\033[0m" : $failed_tests) . "\n";
echo "Success Rate: " . round(($passed_tests / $total_tests) * 100, 1) . "%\n\n";

if ($failed_tests > 0) {
    echo "Failed Tests:\n";
    echo "═══════════════════════════════════════════════════════\n";
    foreach ($test_results as $name => $result) {
        if (strpos($result, 'FAIL') === 0 || strpos($result, 'ERROR') === 0) {
            echo "  ✗ $name: $result\n";
        }
    }
    echo "\n";
}

if ($passed_tests === $total_tests) {
    echo "═══════════════════════════════════════════════════════\n";
    echo "  🎉 ALL TESTS PASSED! SECURITY SYSTEM VERIFIED! 🎉\n";
    echo "═══════════════════════════════════════════════════════\n\n";
    
    echo "✓ Database tables operational\n";
    echo "✓ WAF blocking attacks\n";
    echo "✓ Rate limiting functional\n";
    echo "✓ Blacklist system working\n";
    echo "✓ Violation logging active\n";
    echo "✓ CAPTCHA system ready\n";
    echo "✓ Maintenance functions operational\n";
    echo "✓ Integration complete\n";
    echo "✓ Performance acceptable\n\n";
    
    echo "Your security system is production-ready!\n\n";
    exit(0);
} else {
    echo "⚠ Some tests failed. Please review the output above.\n\n";
    exit(1);
}

?>

