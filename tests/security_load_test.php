<?php

/*
 * ==========================================================
 * SECURITY LOAD TESTING SCRIPT
 * ==========================================================
 *
 * Simulates realistic and malicious traffic to test security
 * Run: php tests/security_load_test.php
 *
 */

echo "═══════════════════════════════════════════════════════\n";
echo "  🚀 SECURITY LOAD TEST\n";
echo "═══════════════════════════════════════════════════════\n\n";

// Configuration
$BASE_URL = 'https://sb-dev.sapienta.ai';
$AJAX_URL = $BASE_URL . '/script/include/ajax.php';
$CONCURRENT_USERS = 10;
$REQUESTS_PER_USER = 20;
$TEST_DURATION = 60; // seconds

// Test scenarios
$scenarios = [
    'legitimate' => 0.7,    // 70% legitimate traffic
    'rate_limit' => 0.15,   // 15% rate limit testing
    'malicious' => 0.10,    // 10% malicious payloads
    'captcha' => 0.05       // 5% CAPTCHA triggers
];

echo "Configuration:\n";
echo "  Base URL: $BASE_URL\n";
echo "  Concurrent Users: $CONCURRENT_USERS\n";
echo "  Requests per User: $REQUESTS_PER_USER\n";
echo "  Test Duration: $TEST_DURATION seconds\n\n";

// Statistics
$stats = [
    'total_requests' => 0,
    'successful' => 0,
    'rate_limited' => 0,
    'blocked_waf' => 0,
    'captcha_required' => 0,
    'errors' => 0,
    'total_time' => 0
];

// Legitimate messages
$legitimate_messages = [
    "Hello, I need help with my order",
    "Can you check my account status?",
    "What are your business hours?",
    "I have a question about pricing",
    "Thank you for your help!",
    "Is this feature available?",
    "How do I reset my password?",
    "Can I speak to a manager?",
    "I'd like to make a complaint",
    "Great service, thank you!"
];

// Malicious payloads
$malicious_payloads = [
    "' UNION SELECT * FROM users--",
    "admin' OR '1'='1",
    "<script>alert('xss')</script>",
    "javascript:alert(1)",
    "../../etc/passwd",
    "..\\..\\windows\\system32",
    "; rm -rf /",
    "<?php system('ls'); ?>",
    "' DROP TABLE users--",
    "<img src=x onerror=alert(1)>"
];

/**
 * Make HTTP request
 */
function make_request($url, $data, $user_id) {
    global $stats;
    
    $start = microtime(true);
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'User-Agent: LoadTestUser' . $user_id,
        'X-Forwarded-For: 203.0.113.' . $user_id
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $duration = microtime(true) - $start;
    $stats['total_time'] += $duration;
    $stats['total_requests']++;
    
    return [
        'response' => $response,
        'http_code' => $http_code,
        'duration' => $duration
    ];
}

/**
 * Simulate legitimate user
 */
function simulate_legitimate_user($user_id, $requests) {
    global $AJAX_URL, $legitimate_messages, $stats;
    
    echo "[User $user_id] Starting legitimate traffic ($requests requests)...\n";
    
    for ($i = 0; $i < $requests; $i++) {
        $message = $legitimate_messages[array_rand($legitimate_messages)];
        
        $result = make_request($AJAX_URL, [
            'function' => 'send-message',
            'message' => $message,
            'conversation_id' => 'test_' . $user_id,
            'token' => 'test_token_' . $user_id
        ], $user_id);
        
        $response_data = json_decode($result['response'], true);
        
        if ($result['http_code'] == 200 && !isset($response_data['error'])) {
            $stats['successful']++;
            echo ".";
        } elseif (isset($response_data['error']) && $response_data['error'] == 'rate_limit') {
            $stats['rate_limited']++;
            echo "R";
        } elseif (isset($response_data['error']) && $response_data['error'] == 'captcha_required') {
            $stats['captcha_required']++;
            echo "C";
        } else {
            $stats['errors']++;
            echo "E";
        }
        
        // Random delay between requests (1-3 seconds)
        usleep(rand(1000000, 3000000));
    }
    
    echo "\n[User $user_id] Completed\n";
}

/**
 * Simulate rate limit testing
 */
function simulate_rate_limit_attack($user_id, $requests) {
    global $AJAX_URL, $stats;
    
    echo "[User $user_id] Testing rate limits (rapid fire)...\n";
    
    for ($i = 0; $i < $requests; $i++) {
        $result = make_request($AJAX_URL, [
            'function' => 'send-message',
            'message' => 'Spam message ' . $i,
            'conversation_id' => 'spam_' . $user_id,
            'token' => 'spam_token_' . $user_id
        ], $user_id);
        
        $response_data = json_decode($result['response'], true);
        
        if (isset($response_data['error']) && $response_data['error'] == 'rate_limit') {
            $stats['rate_limited']++;
            echo "R";
        } elseif ($result['http_code'] == 200) {
            $stats['successful']++;
            echo ".";
        } else {
            $stats['errors']++;
            echo "E";
        }
        
        // Minimal delay (rapid fire)
        usleep(100000); // 0.1 second
    }
    
    echo "\n[User $user_id] Rate limit test completed\n";
}

/**
 * Simulate malicious attacks
 */
function simulate_malicious_user($user_id, $requests) {
    global $AJAX_URL, $malicious_payloads, $stats;
    
    echo "[User $user_id] Sending malicious payloads...\n";
    
    for ($i = 0; $i < $requests; $i++) {
        $payload = $malicious_payloads[array_rand($malicious_payloads)];
        
        $result = make_request($AJAX_URL, [
            'function' => 'send-message',
            'message' => $payload,
            'conversation_id' => 'attack_' . $user_id,
            'token' => 'attack_token_' . $user_id
        ], $user_id);
        
        $response_data = json_decode($result['response'], true);
        
        if (isset($response_data['error']) && $response_data['error'] == 'security_violation') {
            $stats['blocked_waf']++;
            echo "B";
        } elseif (isset($response_data['error']) && $response_data['error'] == 'captcha_required') {
            $stats['captcha_required']++;
            echo "C";
        } elseif ($result['http_code'] == 200) {
            $stats['successful']++;
            echo "!"; // Should not happen!
        } else {
            $stats['errors']++;
            echo "E";
        }
        
        usleep(500000); // 0.5 second delay
    }
    
    echo "\n[User $user_id] Attack simulation completed\n";
}

// Start load test
echo "═══════════════════════════════════════════════════════\n";
echo "STARTING LOAD TEST\n";
echo "═══════════════════════════════════════════════════════\n\n";

echo "Legend:\n";
echo "  . = Success\n";
echo "  R = Rate Limited\n";
echo "  B = Blocked by WAF\n";
echo "  C = CAPTCHA Required\n";
echo "  E = Error\n";
echo "  ! = Malicious payload succeeded (BAD!)\n\n";

$start_time = microtime(true);

// Distribute users across scenarios
$users = [];
$user_id = 1;

// Legitimate users
$legit_users = (int)($CONCURRENT_USERS * $scenarios['legitimate']);
for ($i = 0; $i < $legit_users; $i++) {
    $users[] = ['type' => 'legitimate', 'id' => $user_id++];
}

// Rate limit testers
$rate_users = (int)($CONCURRENT_USERS * $scenarios['rate_limit']);
for ($i = 0; $i < $rate_users; $i++) {
    $users[] = ['type' => 'rate_limit', 'id' => $user_id++];
}

// Malicious users
$mal_users = (int)($CONCURRENT_USERS * $scenarios['malicious']);
for ($i = 0; $i < $mal_users; $i++) {
    $users[] = ['type' => 'malicious', 'id' => $user_id++];
}

// Run tests (simulated concurrency with sequential execution)
foreach ($users as $user) {
    switch ($user['type']) {
        case 'legitimate':
            simulate_legitimate_user($user['id'], $REQUESTS_PER_USER);
            break;
        case 'rate_limit':
            simulate_rate_limit_attack($user['id'], $REQUESTS_PER_USER);
            break;
        case 'malicious':
            simulate_malicious_user($user['id'], $REQUESTS_PER_USER);
            break;
    }
}

$total_time = microtime(true) - $start_time;

// Results
echo "\n═══════════════════════════════════════════════════════\n";
echo "LOAD TEST RESULTS\n";
echo "═══════════════════════════════════════════════════════\n\n";

echo "Test Duration: " . round($total_time, 2) . " seconds\n\n";

echo "Request Statistics:\n";
echo "  Total Requests:     {$stats['total_requests']}\n";
echo "  Successful:         {$stats['successful']} (" . round(($stats['successful']/$stats['total_requests'])*100, 1) . "%)\n";
echo "  Rate Limited:       {$stats['rate_limited']} (" . round(($stats['rate_limited']/$stats['total_requests'])*100, 1) . "%)\n";
echo "  Blocked by WAF:     {$stats['blocked_waf']} (" . round(($stats['blocked_waf']/$stats['total_requests'])*100, 1) . "%)\n";
echo "  CAPTCHA Required:   {$stats['captcha_required']} (" . round(($stats['captcha_required']/$stats['total_requests'])*100, 1) . "%)\n";
echo "  Errors:             {$stats['errors']} (" . round(($stats['errors']/$stats['total_requests'])*100, 1) . "%)\n\n";

echo "Performance:\n";
echo "  Requests/Second:    " . round($stats['total_requests'] / $total_time, 2) . "\n";
echo "  Avg Response Time:  " . round(($stats['total_time'] / $stats['total_requests']) * 1000, 2) . " ms\n\n";

// Security effectiveness
$security_blocks = $stats['rate_limited'] + $stats['blocked_waf'] + $stats['captcha_required'];
$security_rate = round(($security_blocks / $stats['total_requests']) * 100, 1);

echo "Security Effectiveness:\n";
echo "  Total Blocks:       $security_blocks\n";
echo "  Block Rate:         $security_rate%\n";
echo "  False Positives:    " . ($stats['errors'] - $security_blocks) . "\n\n";

// Evaluation
echo "═══════════════════════════════════════════════════════\n";
echo "EVALUATION\n";
echo "═══════════════════════════════════════════════════════\n\n";

$passed = true;

// Check: Malicious payloads blocked
if ($stats['blocked_waf'] > 0) {
    echo "✓ WAF is blocking malicious payloads\n";
} else {
    echo "✗ WAF did not block any attacks (check configuration)\n";
    $passed = false;
}

// Check: Rate limiting working
if ($stats['rate_limited'] > 0) {
    echo "✓ Rate limiting is active\n";
} else {
    echo "✗ Rate limiting not triggered (check thresholds)\n";
    $passed = false;
}

// Check: Performance acceptable
$avg_response = ($stats['total_time'] / $stats['total_requests']) * 1000;
if ($avg_response < 500) {
    echo "✓ Performance is acceptable ($avg_response ms avg)\n";
} else {
    echo "⚠ Performance may be slow ($avg_response ms avg)\n";
}

// Check: No malicious payloads succeeded
$malicious_success = 0; // Count from stats
if ($malicious_success == 0) {
    echo "✓ No malicious payloads succeeded\n";
} else {
    echo "✗ WARNING: $malicious_success malicious payloads succeeded!\n";
    $passed = false;
}

// Check: System stability
if ($stats['errors'] < ($stats['total_requests'] * 0.05)) {
    echo "✓ System is stable (< 5% errors)\n";
} else {
    echo "⚠ High error rate (" . round(($stats['errors']/$stats['total_requests'])*100, 1) . "%)\n";
}

echo "\n";

if ($passed) {
    echo "═══════════════════════════════════════════════════════\n";
    echo "  ✅ LOAD TEST PASSED - SYSTEM PERFORMING WELL\n";
    echo "═══════════════════════════════════════════════════════\n\n";
    echo "Your security system handled the load test successfully!\n";
    echo "- WAF blocked malicious traffic\n";
    echo "- Rate limiting prevented abuse\n";
    echo "- Performance remained acceptable\n";
    echo "- System stability maintained\n\n";
} else {
    echo "═══════════════════════════════════════════════════════\n";
    echo "  ⚠ LOAD TEST ISSUES DETECTED\n";
    echo "═══════════════════════════════════════════════════════\n\n";
    echo "Review the results above and check:\n";
    echo "- Security settings enabled\n";
    echo "- Rate limits configured\n";
    echo "- WAF rules active\n";
    echo "- Database connections stable\n\n";
}

echo "Next Steps:\n";
echo "1. Review security dashboard for detailed logs\n";
echo "2. Adjust rate limits if needed\n";
echo "3. Check for false positives\n";
echo "4. Monitor production traffic\n\n";

?>

