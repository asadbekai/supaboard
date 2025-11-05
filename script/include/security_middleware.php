<?php

/*
 * ==========================================================
 * SECURITY_MIDDLEWARE.PHP
 * ==========================================================
 *
 * Security middleware for rate limiting, WAF, and threat detection
 * © 2017-2025 board.support. All rights reserved.
 *
 */

// Initialize security tables if they don't exist
function sb_security_init() {
    // Try multiple possible paths for the migration file
    $possible_paths = [
        SB_PATH . '/migrations/add_security_system.sql',
        dirname(SB_PATH) . '/migrations/add_security_system.sql',
        dirname(dirname(__FILE__)) . '/../migrations/add_security_system.sql'
    ];
    
    $migrations_file = null;
    foreach ($possible_paths as $path) {
        if (file_exists($path)) {
            $migrations_file = $path;
            break;
        }
    }
    
    if ($migrations_file && file_exists($migrations_file)) {
        $sql = file_get_contents($migrations_file);
        $queries = array_filter(array_map('trim', explode(';', $sql)));
        foreach ($queries as $query) {
            if (!empty($query) && stripos($query, 'CREATE TABLE') !== false) {
                sb_db_query($query);
            }
        }
    }
}

// Get client IP address (handle proxies and load balancers)
function sb_security_get_ip() {
    $ip = '';
    if (isset($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
    } elseif (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
    } elseif (isset($_SERVER['HTTP_X_REAL_IP'])) {
        $ip = $_SERVER['HTTP_X_REAL_IP'];
    } else {
        $ip = $_SERVER['REMOTE_ADDR'];
    }
    return filter_var(trim($ip), FILTER_VALIDATE_IP) ? trim($ip) : '0.0.0.0';
}

// Get current user ID
function sb_security_get_user_id() {
    $user = sb_get_active_user();
    return $user && isset($user['id']) ? intval($user['id']) : null;
}

// Check if security feature is enabled
function sb_security_is_enabled($feature) {
    return sb_get_setting('security-' . $feature . '-enabled', true);
}

/*
 * ==========================================================
 * BLACKLIST MANAGEMENT
 * ==========================================================
 */

function sb_security_check_blacklist() {
    if (!sb_security_is_enabled('blacklist-auto')) {
        return true;
    }
    
    $ip = sb_security_get_ip();
    $user_id = sb_security_get_user_id();
    
    // Check IP blacklist
    $ip_check = sb_db_get('SELECT * FROM sb_security_blacklist WHERE type = "ip" AND value = "' . sb_db_escape($ip) . '" AND (expires_at IS NULL OR expires_at > NOW())', false);
    if ($ip_check) {
        sb_security_log_violation('blacklist_access_attempt', 'high', 'Blacklisted IP attempted access: ' . $ip_check['reason']);
        return 'Your access has been blocked. Reason: ' . $ip_check['reason'];
    }
    
    // Check user blacklist
    if ($user_id) {
        $user_check = sb_db_get('SELECT * FROM sb_security_blacklist WHERE type = "user" AND value = "' . $user_id . '" AND (expires_at IS NULL OR expires_at > NOW())', false);
        if ($user_check) {
            sb_security_log_violation('blacklist_access_attempt', 'high', 'Blacklisted user attempted access: ' . $user_check['reason']);
            return 'Your account has been blocked. Reason: ' . $user_check['reason'];
        }
    }
    
    return true;
}

function sb_security_blacklist_add($type, $value, $reason, $expires_at = null) {
    $created_by = sb_security_get_user_id();
    $query = 'INSERT INTO sb_security_blacklist (type, value, reason, expires_at, created_at, created_by) VALUES ("' . sb_db_escape($type) . '", "' . sb_db_escape($value) . '", "' . sb_db_escape($reason) . '", ' . ($expires_at ? '"' . sb_db_escape($expires_at) . '"' : 'NULL') . ', NOW(), ' . ($created_by ? $created_by : 'NULL') . ')';
    return sb_db_query($query, true);
}

function sb_security_blacklist_remove($id) {
    return sb_db_query('DELETE FROM sb_security_blacklist WHERE id = ' . intval($id));
}

function sb_security_blacklist_get($limit = 100, $offset = 0) {
    return sb_db_get('SELECT * FROM sb_security_blacklist ORDER BY created_at DESC LIMIT ' . intval($limit) . ' OFFSET ' . intval($offset), false);
}

/*
 * ==========================================================
 * RATE LIMITING
 * ==========================================================
 */

function sb_security_rate_limit($endpoint) {
    if (!sb_security_is_enabled('rate-limit')) {
        return true;
    }
    
    $ip = sb_security_get_ip();
    $user_id = sb_security_get_user_id();
    
    // Get rate limit configuration
    $limits = sb_security_get_rate_limits($endpoint);
    if (!$limits) {
        return true; // No limits defined for this endpoint
    }
    
    $window_seconds = $limits['window'];
    $max_requests_user = $limits['user'];
    $max_requests_ip = $limits['ip'];
    
    // Check user-based rate limit
    if ($user_id && $max_requests_user) {
        $result = sb_security_check_rate_limit_entry($user_id, null, $endpoint, $window_seconds, $max_requests_user);
        if ($result !== true) {
            return $result; // Return retry_after seconds
        }
    }
    
    // Check IP-based rate limit
    if ($max_requests_ip) {
        $result = sb_security_check_rate_limit_entry(null, $ip, $endpoint, $window_seconds, $max_requests_ip);
        if ($result !== true) {
            return $result; // Return retry_after seconds
        }
    }
    
    return true;
}

function sb_security_get_rate_limits($endpoint) {
    // Map endpoints to rate limit configurations
    $configs = [
        'send-message' => [
            'window' => 60, // 1 minute
            'user' => intval(sb_get_setting('security-rate-limit-messages-per-min', 10)),
            'ip' => intval(sb_get_setting('security-rate-limit-messages-per-min-ip', 20))
        ],
        'new-conversation' => [
            'window' => 600, // 10 minutes
            'user' => intval(sb_get_setting('security-rate-limit-conversations-per-10min', 5)),
            'ip' => intval(sb_get_setting('security-rate-limit-conversations-per-10min-ip', 10))
        ],
        'login' => [
            'window' => 900, // 15 minutes
            'user' => 0, // No user limit for login
            'ip' => intval(sb_get_setting('security-rate-limit-login-per-15min-ip', 5))
        ],
        'default' => [
            'window' => 60, // 1 minute
            'user' => intval(sb_get_setting('security-rate-limit-api-per-min', 60)),
            'ip' => intval(sb_get_setting('security-rate-limit-api-per-min', 60))
        ]
    ];
    
    return isset($configs[$endpoint]) ? $configs[$endpoint] : $configs['default'];
}

function sb_security_check_rate_limit_entry($user_id, $ip, $endpoint, $window_seconds, $max_requests) {
    // Build WHERE clause
    $where = 'endpoint = "' . sb_db_escape($endpoint) . '"';
    if ($user_id) {
        $where .= ' AND user_id = ' . intval($user_id);
    } else {
        $where .= ' AND ip_address = "' . sb_db_escape($ip) . '" AND user_id IS NULL';
    }
    
    // Check if currently blocked
    $blocked = sb_db_get('SELECT blocked_until FROM sb_security_rate_limits WHERE ' . $where . ' AND blocked_until > NOW()', false);
    if ($blocked) {
        $retry_after = strtotime($blocked['blocked_until']) - time();
        return max(1, $retry_after);
    }
    
    // Get or create rate limit entry
    $entry = sb_db_get('SELECT * FROM sb_security_rate_limits WHERE ' . $where . ' AND window_start > DATE_SUB(NOW(), INTERVAL ' . $window_seconds . ' SECOND)', false);
    
    if ($entry && is_array($entry) && isset($entry['id'])) {
        // Update existing entry
        $new_count = intval($entry['request_count']) + 1;
        
        if ($new_count > $max_requests) {
            // Rate limit exceeded - block for window duration
            $block_until = date('Y-m-d H:i:s', time() + $window_seconds);
            sb_db_query('UPDATE sb_security_rate_limits SET request_count = ' . $new_count . ', last_request = NOW(), blocked_until = "' . $block_until . '" WHERE id = ' . intval($entry['id']));
            
            sb_security_log_violation('rate_limit_exceeded', 'medium', 'Endpoint: ' . $endpoint . ', Requests: ' . $new_count . '/' . $max_requests);
            
            return $window_seconds; // Return retry_after seconds
        } else {
            // Increment counter
            sb_db_query('UPDATE sb_security_rate_limits SET request_count = ' . $new_count . ', last_request = NOW() WHERE id = ' . intval($entry['id']));
        }
    } else {
        // Create new entry
        $query = 'INSERT INTO sb_security_rate_limits (user_id, ip_address, endpoint, request_count, window_start, last_request) VALUES (' . ($user_id ? $user_id : 'NULL') . ', "' . sb_db_escape($ip) . '", "' . sb_db_escape($endpoint) . '", 1, NOW(), NOW())';
        sb_db_query($query);
    }
    
    return true;
}

/*
 * ==========================================================
 * WAF (Web Application Firewall)
 * ==========================================================
 */

function sb_security_waf_check($endpoint, $data) {
    if (!sb_security_is_enabled('waf')) {
        return true;
    }
    
    // SQL Injection patterns
    $sql_patterns = [
        '/(\bUNION\b.*\bSELECT\b)/i',
        '/(\bSELECT\b.*\bFROM\b.*\bWHERE\b)/i',
        '/(\bINSERT\b.*\bINTO\b)/i',
        '/(\bDELETE\b.*\bFROM\b)/i',
        '/(\bDROP\b.*\bTABLE\b)/i',
        '/(\bUPDATE\b.*\bSET\b)/i',
        '/(--|\#|\/\*|\*\/)/i',
        '/(\bOR\b.*=.*\bOR\b)/i',
        "/([\'\"]).*(\bOR\b|\bAND\b).*\\1.*=/i"
    ];
    
    // XSS patterns
    $xss_patterns = [
        '/<script[^>]*>.*<\/script>/is',
        '/javascript:/i',
        '/on\w+\s*=/i', // onclick, onerror, etc.
        '/<iframe/i',
        '/<embed/i',
        '/<object/i',
        '/eval\s*\(/i',
        '/expression\s*\(/i'
    ];
    
    // Path traversal patterns
    $path_patterns = [
        '/\.\.[\/\\\\]/',
        '/\/etc\/passwd/',
        '/\/etc\/shadow/',
        '/\\\\windows\\\\system32/',
        '/\/proc\/self\/environ/'
    ];
    
    // Command injection patterns
    $cmd_patterns = [
        '/;\s*(ls|cat|wget|curl|chmod|rm|mv|cp|id|uname|whoami|passwd)/i',
        '/\|\s*(ls|cat|wget|curl|chmod|rm|mv|cp|id|uname|whoami|passwd)/i',
        '/`[^`]*`/',
        '/\$\([^\)]*\)/'
    ];
    
    // Combine all data into string for checking
    $check_string = json_encode($data);
    
    // Check SQL injection
    foreach ($sql_patterns as $pattern) {
        if (preg_match($pattern, $check_string)) {
            return 'SQL injection attempt detected';
        }
    }
    
    // Check XSS
    foreach ($xss_patterns as $pattern) {
        if (preg_match($pattern, $check_string)) {
            return 'XSS attempt detected';
        }
    }
    
    // Check path traversal
    foreach ($path_patterns as $pattern) {
        if (preg_match($pattern, $check_string)) {
            return 'Path traversal attempt detected';
        }
    }
    
    // Check command injection
    foreach ($cmd_patterns as $pattern) {
        if (preg_match($pattern, $check_string)) {
            return 'Command injection attempt detected';
        }
    }
    
    // Check suspicious user agents
    $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    $suspicious_agents = ['curl', 'wget', 'python', 'java', 'bot', 'crawler', 'spider', 'scraper'];
    foreach ($suspicious_agents as $agent) {
        if (stripos($user_agent, $agent) !== false) {
            // Allow legitimate crawlers
            $allowed_bots = ['googlebot', 'bingbot', 'slackbot', 'facebookexternalhit'];
            $is_allowed = false;
            foreach ($allowed_bots as $allowed) {
                if (stripos($user_agent, $allowed) !== false) {
                    $is_allowed = true;
                    break;
                }
            }
            if (!$is_allowed) {
                return 'Suspicious user agent detected';
            }
        }
    }
    
    // Check payload size
    $max_size = 1048576; // 1MB
    if (strlen($check_string) > $max_size) {
        return 'Payload too large';
    }
    
    return true;
}

/*
 * ==========================================================
 * SUSPICIOUS ACTIVITY DETECTION
 * ==========================================================
 */

function sb_security_detect_suspicious($activity_type, $data = []) {
    if (!sb_security_is_enabled('suspicious-detection')) {
        return;
    }
    
    $ip = sb_security_get_ip();
    $user_id = sb_security_get_user_id();
    
    $suspicious = false;
    $reason = '';
    
    switch ($activity_type) {
        case 'message_send':
            // Check for rapid messages
            $recent = sb_db_get('SELECT COUNT(*) as count FROM sb_security_rate_limits WHERE ' . 
                ($user_id ? 'user_id = ' . $user_id : 'ip_address = "' . sb_db_escape($ip) . '"') . 
                ' AND endpoint = "send-message" AND last_request > DATE_SUB(NOW(), INTERVAL 10 SECOND)', false);
            
            if ($recent && $recent['count'] > 5) {
                $suspicious = true;
                $reason = 'Rapid message sending detected';
            }
            
            // Check for identical messages
            if (isset($data['message'])) {
                $duplicate = sb_db_get('SELECT COUNT(*) as count FROM sb_messages WHERE message = "' . sb_db_escape($data['message']) . '" AND creation_time > DATE_SUB(NOW(), INTERVAL 1 MINUTE)', false);
                if ($duplicate && $duplicate['count'] > 2) {
                    $suspicious = true;
                    $reason = 'Duplicate message spam detected';
                }
            }
            
            // Check for suspicious patterns in message
            if (isset($data['message'])) {
                $spam_keywords = ['viagra', 'cialis', 'casino', 'lottery', 'winner', 'congratulations', 'click here', 'free money'];
                $message_lower = strtolower($data['message']);
                foreach ($spam_keywords as $keyword) {
                    if (strpos($message_lower, $keyword) !== false) {
                        $suspicious = true;
                        $reason = 'Spam keyword detected: ' . $keyword;
                        break;
                    }
                }
            }
            break;
            
        case 'rate_limit_exceeded':
            $suspicious = true;
            $reason = 'Rate limit exceeded multiple times';
            break;
            
        case 'failed_login':
            $recent_failures = sb_db_get('SELECT COUNT(*) as count FROM sb_security_violations WHERE ip_address = "' . sb_db_escape($ip) . '" AND violation_type = "failed_login" AND timestamp > DATE_SUB(NOW(), INTERVAL 15 MINUTE)', false);
            if ($recent_failures && $recent_failures['count'] > 3) {
                $suspicious = true;
                $reason = 'Multiple failed login attempts';
            }
            break;
    }
    
    if ($suspicious) {
        sb_security_log_violation('suspicious_activity', 'medium', $reason . ' - Activity: ' . $activity_type);
        
        // Check if should require CAPTCHA
        $violation_count = sb_security_get_violation_count($ip, $user_id, 3600); // Last hour
        $threshold = intval(sb_get_setting('security-captcha-threshold', 3));
        
        if ($violation_count >= $threshold) {
            sb_security_require_captcha_for('suspicious_activity', 1800); // 30 minutes
        }
        
        // Check if should auto-blacklist
        if (sb_security_is_enabled('blacklist-auto')) {
            $blacklist_threshold = intval(sb_get_setting('security-blacklist-threshold', 10));
            $violation_count_24h = sb_security_get_violation_count($ip, $user_id, 86400); // Last 24 hours
            
            if ($violation_count_24h >= $blacklist_threshold) {
                $expires = date('Y-m-d H:i:s', time() + 86400); // 24 hour ban
                sb_security_blacklist_add('ip', $ip, 'Auto-blocked: ' . $violation_count_24h . ' violations in 24 hours', $expires);
            }
        }
    }
}

function sb_security_get_violation_count($ip, $user_id, $seconds) {
    $where = 'timestamp > DATE_SUB(NOW(), INTERVAL ' . intval($seconds) . ' SECOND)';
    $where .= ' AND (ip_address = "' . sb_db_escape($ip) . '"';
    if ($user_id) {
        $where .= ' OR user_id = ' . intval($user_id);
    }
    $where .= ')';
    
    $result = sb_db_get('SELECT COUNT(*) as count FROM sb_security_violations WHERE ' . $where, false);
    return $result ? intval($result['count']) : 0;
}

/*
 * ==========================================================
 * CAPTCHA MANAGEMENT
 * ==========================================================
 */

function sb_security_require_captcha() {
    if (!sb_security_is_enabled('captcha')) {
        return false;
    }
    
    $ip = sb_security_get_ip();
    $user_id = sb_security_get_user_id();
    
    $where = 'ip_address = "' . sb_db_escape($ip) . '" AND required_until > NOW() AND solved = 0';
    if ($user_id) {
        $where .= ' OR (user_id = ' . intval($user_id) . ' AND required_until > NOW() AND solved = 0)';
    }
    
    $challenge = sb_db_get('SELECT id FROM sb_security_captcha_challenges WHERE ' . $where . ' ORDER BY created_at DESC LIMIT 1', false);
    return $challenge ? $challenge['id'] : false;
}

function sb_security_require_captcha_for($reason, $duration_seconds = 1800) {
    $ip = sb_security_get_ip();
    $user_id = sb_security_get_user_id();
    
    $required_until = date('Y-m-d H:i:s', time() + $duration_seconds);
    $query = 'INSERT INTO sb_security_captcha_challenges (user_id, ip_address, reason, required_until, created_at) VALUES (' . ($user_id ? $user_id : 'NULL') . ', "' . sb_db_escape($ip) . '", "' . sb_db_escape($reason) . '", "' . $required_until . '", NOW())';
    return sb_db_query($query, true);
}

function sb_security_captcha_solved($challenge_id) {
    return sb_db_query('UPDATE sb_security_captcha_challenges SET solved = 1 WHERE id = ' . intval($challenge_id));
}

/*
 * ==========================================================
 * VIOLATION LOGGING
 * ==========================================================
 */

function sb_security_log_violation($type, $severity, $details, $endpoint = null) {
    $ip = sb_security_get_ip();
    $user_id = sb_security_get_user_id();
    $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 500) : '';
    
    if (!$endpoint) {
        $endpoint = isset($_POST['function']) ? $_POST['function'] : (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '');
    }
    
    // Sanitize request data for logging
    $request_data = $_POST;
    if (isset($request_data['password'])) {
        $request_data['password'] = '[REDACTED]';
    }
    if (isset($request_data['token'])) {
        $request_data['token'] = '[REDACTED]';
    }
    $request_json = json_encode($request_data);
    
    $query = 'INSERT INTO sb_security_violations (user_id, ip_address, violation_type, severity, details, user_agent, endpoint, request_data, timestamp) VALUES (' . ($user_id ? $user_id : 'NULL') . ', "' . sb_db_escape($ip) . '", "' . sb_db_escape($type) . '", "' . sb_db_escape($severity) . '", "' . sb_db_escape($details) . '", "' . sb_db_escape($user_agent) . '", "' . sb_db_escape($endpoint) . '", "' . sb_db_escape($request_json) . '", NOW())';
    
    return sb_db_query($query);
}

function sb_security_get_violations($limit = 100, $offset = 0, $filters = []) {
    $where = '1=1';
    
    if (isset($filters['severity'])) {
        $where .= ' AND severity = "' . sb_db_escape($filters['severity']) . '"';
    }
    if (isset($filters['type'])) {
        $where .= ' AND violation_type = "' . sb_db_escape($filters['type']) . '"';
    }
    if (isset($filters['ip'])) {
        $where .= ' AND ip_address = "' . sb_db_escape($filters['ip']) . '"';
    }
    if (isset($filters['user_id'])) {
        $where .= ' AND user_id = ' . intval($filters['user_id']);
    }
    if (isset($filters['hours'])) {
        $where .= ' AND timestamp > DATE_SUB(NOW(), INTERVAL ' . intval($filters['hours']) . ' HOUR)';
    }
    
    return sb_db_get('SELECT * FROM sb_security_violations WHERE ' . $where . ' ORDER BY timestamp DESC LIMIT ' . intval($limit) . ' OFFSET ' . intval($offset), false);
}

function sb_security_get_stats($hours = 24) {
    $stats = [];
    
    // Total violations
    $result = sb_db_get('SELECT COUNT(*) as count FROM sb_security_violations WHERE timestamp > DATE_SUB(NOW(), INTERVAL ' . intval($hours) . ' HOUR)', false);
    $stats['total_violations'] = $result ? intval($result['count']) : 0;
    
    // By severity
    $result = sb_db_get('SELECT severity, COUNT(*) as count FROM sb_security_violations WHERE timestamp > DATE_SUB(NOW(), INTERVAL ' . intval($hours) . ' HOUR) GROUP BY severity', false);
    $stats['by_severity'] = $result ? $result : [];
    
    // By type
    $result = sb_db_get('SELECT violation_type, COUNT(*) as count FROM sb_security_violations WHERE timestamp > DATE_SUB(NOW(), INTERVAL ' . intval($hours) . ' HOUR) GROUP BY violation_type ORDER BY count DESC LIMIT 10', false);
    $stats['by_type'] = $result ? $result : [];
    
    // Top IPs
    $result = sb_db_get('SELECT ip_address, COUNT(*) as count FROM sb_security_violations WHERE timestamp > DATE_SUB(NOW(), INTERVAL ' . intval($hours) . ' HOUR) GROUP BY ip_address ORDER BY count DESC LIMIT 10', false);
    $stats['top_ips'] = $result ? $result : [];
    
    // Active CAPTCHA challenges
    $result = sb_db_get('SELECT COUNT(*) as count FROM sb_security_captcha_challenges WHERE required_until > NOW() AND solved = 0', false);
    $stats['active_captcha'] = $result ? intval($result['count']) : 0;
    
    // Blacklisted entries
    $result = sb_db_get('SELECT COUNT(*) as count FROM sb_security_blacklist WHERE expires_at IS NULL OR expires_at > NOW()', false);
    $stats['blacklisted'] = $result ? intval($result['count']) : 0;
    
    // Rate limit blocks (last hour)
    $result = sb_db_get('SELECT COUNT(*) as count FROM sb_security_rate_limits WHERE blocked_until > NOW()', false);
    $stats['rate_limited'] = $result ? intval($result['count']) : 0;
    
    return $stats;
}

