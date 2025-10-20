<?php

/*
 * ==========================================================
 * SECURITY_TEST.PHP
 * ==========================================================
 *
 * Test script to validate security system implementation
 * 
 * Usage: php security_test.php
 *
 * © 2017-2025 board.support. All rights reserved.
 *
 */

// Load Support Board
require_once(__DIR__ . '/../script/include/functions.php');
require_once(__DIR__ . '/../script/include/security_middleware.php');
require_once(__DIR__ . '/../script/include/security_captcha.php');
require_once(__DIR__ . '/../script/include/security_maintenance.php');

class SecuritySystemTest {
    private $results = [];
    private $passed = 0;
    private $failed = 0;

    public function run() {
        echo "===========================================\n";
        echo "Security System Test Suite\n";
        echo "===========================================\n\n";

        // Run all tests
        $this->testDatabaseTables();
        $this->testIPDetection();
        $this->testRateLimiting();
        $this->testWAF();
        $this->testBlacklist();
        $this->testCaptcha();
        $this->testMaintenance();
        
        // Summary
        $this->printSummary();
    }

    private function test($name, $callback) {
        echo "Testing: $name... ";
        try {
            $result = $callback();
            if ($result) {
                echo "✓ PASS\n";
                $this->passed++;
            } else {
                echo "✗ FAIL\n";
                $this->failed++;
            }
            return $result;
        } catch (Exception $e) {
            echo "✗ ERROR: " . $e->getMessage() . "\n";
            $this->failed++;
            return false;
        }
    }

    private function testDatabaseTables() {
        echo "\n[1] Database Tables\n";
        echo "-------------------\n";
        
        $tables = [
            'sb_security_rate_limits',
            'sb_security_violations',
            'sb_security_captcha_challenges',
            'sb_security_blacklist',
            'sb_security_metrics'
        ];
        
        foreach ($tables as $table) {
            $this->test("Table: $table", function() use ($table) {
                $result = sb_db_get("SHOW TABLES LIKE '$table'", false);
                return !empty($result);
            });
        }
    }

    private function testIPDetection() {
        echo "\n[2] IP Detection\n";
        echo "----------------\n";
        
        $this->test("Get client IP", function() {
            $ip = sb_security_get_ip();
            return filter_var($ip, FILTER_VALIDATE_IP) !== false;
        });
    }

    private function testRateLimiting() {
        echo "\n[3] Rate Limiting\n";
        echo "-----------------\n";
        
        $this->test("Get rate limits config", function() {
            $limits = sb_security_get_rate_limits('send-message');
            return isset($limits['window']) && isset($limits['user']) && isset($limits['ip']);
        });
        
        $this->test("Rate limit check (should pass)", function() {
            // First request should always pass
            $result = sb_security_rate_limit('test-endpoint');
            return $result === true;
        });
    }

    private function testWAF() {
        echo "\n[4] WAF Protection\n";
        echo "------------------\n";
        
        $this->test("Block SQL injection", function() {
            $result = sb_security_waf_check('test', ['query' => "' OR '1'='1"]);
            return $result !== true; // Should be blocked
        });
        
        $this->test("Block XSS attempt", function() {
            $result = sb_security_waf_check('test', ['message' => '<script>alert("xss")</script>']);
            return $result !== true; // Should be blocked
        });
        
        $this->test("Allow clean data", function() {
            $result = sb_security_waf_check('test', ['message' => 'Hello, how are you?']);
            return $result === true; // Should be allowed
        });
    }

    private function testBlacklist() {
        echo "\n[5] Blacklist Management\n";
        echo "------------------------\n";
        
        $test_ip = '192.0.2.1'; // TEST-NET-1 IP
        
        $this->test("Check blacklist (not blocked)", function() {
            $result = sb_security_check_blacklist();
            return $result === true;
        });
        
        $this->test("Add IP to blacklist", function() use ($test_ip) {
            $result = sb_security_blacklist_add('ip', $test_ip, 'Test entry', date('Y-m-d H:i:s', time() + 3600));
            return $result !== false;
        });
        
        $this->test("Remove from blacklist", function() use ($test_ip) {
            $entry = sb_db_get('SELECT id FROM sb_security_blacklist WHERE value = "' . $test_ip . '"', false);
            if ($entry) {
                return sb_security_blacklist_remove($entry['id']) !== false;
            }
            return true;
        });
    }

    private function testCaptcha() {
        echo "\n[6] CAPTCHA System\n";
        echo "------------------\n";
        
        $this->test("Get CAPTCHA site key", function() {
            $key = sb_captcha_get_site_key();
            return is_string($key); // May be empty if not configured
        });
        
        $this->test("Check CAPTCHA status", function() {
            $status = sb_captcha_get_status();
            return isset($status['required']) && isset($status['site_key']);
        });
    }

    private function testMaintenance() {
        echo "\n[7] Maintenance Functions\n";
        echo "-------------------------\n";
        
        $this->test("Reset rate limits", function() {
            $result = sb_security_reset_rate_limits();
            return isset($result['success']) && $result['success'] === true;
        });
        
        $this->test("Expire blacklist entries", function() {
            $result = sb_security_expire_blacklist();
            return isset($result['success']) && $result['success'] === true;
        });
        
        $this->test("Clear old CAPTCHA challenges", function() {
            $result = sb_security_clear_old_challenges();
            return isset($result['success']) && $result['success'] === true;
        });
        
        $this->test("Get security stats", function() {
            $stats = sb_security_get_stats(24);
            return isset($stats['total_violations']);
        });
    }

    private function printSummary() {
        echo "\n===========================================\n";
        echo "Test Summary\n";
        echo "===========================================\n";
        echo "Passed: $this->passed\n";
        echo "Failed: $this->failed\n";
        echo "Total:  " . ($this->passed + $this->failed) . "\n";
        
        if ($this->failed === 0) {
            echo "\n✓ All tests passed!\n";
        } else {
            echo "\n⚠ Some tests failed. Please review the output above.\n";
        }
        
        echo "\n";
    }
}

// Run tests
$tester = new SecuritySystemTest();
$tester->run();

?>

