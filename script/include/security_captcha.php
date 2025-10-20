<?php

/*
 * ==========================================================
 * SECURITY_CAPTCHA.PHP
 * ==========================================================
 *
 * Google reCAPTCHA v3 integration for security system
 * © 2017-2025 board.support. All rights reserved.
 *
 */

// Get reCAPTCHA site key (public)
function sb_captcha_get_site_key() {
    return sb_get_setting('security-captcha-site-key', '');
}

// Get reCAPTCHA secret key (private)
function sb_captcha_get_secret_key() {
    return sb_get_setting('security-captcha-secret-key', '');
}

// Verify reCAPTCHA response token
function sb_captcha_verify($token, $action = 'submit') {
    $secret_key = sb_captcha_get_secret_key();
    
    if (empty($secret_key)) {
        // If no secret key configured, log warning but allow request
        error_log('Security Warning: reCAPTCHA secret key not configured');
        return ['success' => true, 'score' => 1.0, 'bypass' => true];
    }
    
    if (empty($token)) {
        return ['success' => false, 'error' => 'No CAPTCHA token provided'];
    }
    
    // Verify token with Google reCAPTCHA API
    $url = 'https://www.google.com/recaptcha/api/siteverify';
    $data = [
        'secret' => $secret_key,
        'response' => $token,
        'remoteip' => sb_security_get_ip()
    ];
    
    $options = [
        'http' => [
            'header' => "Content-type: application/x-www-form-urlencoded\r\n",
            'method' => 'POST',
            'content' => http_build_query($data)
        ]
    ];
    
    $context = stream_context_create($options);
    $result = @file_get_contents($url, false, $context);
    
    if ($result === false) {
        error_log('Security Error: Failed to connect to reCAPTCHA API');
        return ['success' => false, 'error' => 'Failed to verify CAPTCHA'];
    }
    
    $response = json_decode($result, true);
    
    if (!$response) {
        error_log('Security Error: Invalid response from reCAPTCHA API');
        return ['success' => false, 'error' => 'Invalid CAPTCHA response'];
    }
    
    // Check success and score (v3 returns score 0.0-1.0)
    $success = isset($response['success']) && $response['success'] === true;
    $score = isset($response['score']) ? floatval($response['score']) : 0.0;
    $action_match = !isset($response['action']) || $response['action'] === $action;
    
    // Score threshold: 0.5 is recommended by Google
    $threshold = 0.5;
    $passed = $success && $score >= $threshold && $action_match;
    
    return [
        'success' => $passed,
        'score' => $score,
        'action' => isset($response['action']) ? $response['action'] : '',
        'challenge_ts' => isset($response['challenge_ts']) ? $response['challenge_ts'] : '',
        'hostname' => isset($response['hostname']) ? $response['hostname'] : '',
        'error_codes' => isset($response['error-codes']) ? $response['error-codes'] : []
    ];
}

// Check if CAPTCHA is required for current user/IP
function sb_captcha_is_required() {
    require_once('security_middleware.php');
    return sb_security_require_captcha();
}

// Get CAPTCHA challenge status
function sb_captcha_get_status() {
    $challenge_id = sb_captcha_is_required();
    
    if (!$challenge_id) {
        return [
            'required' => false,
            'site_key' => sb_captcha_get_site_key()
        ];
    }
    
    $challenge = sb_db_get('SELECT * FROM sb_security_captcha_challenges WHERE id = ' . intval($challenge_id), false);
    
    return [
        'required' => true,
        'challenge_id' => $challenge_id,
        'reason' => isset($challenge['reason']) ? $challenge['reason'] : 'security verification',
        'required_until' => isset($challenge['required_until']) ? $challenge['required_until'] : null,
        'site_key' => sb_captcha_get_site_key()
    ];
}

// Verify and clear CAPTCHA challenge
function sb_captcha_verify_and_clear($token, $challenge_id = null) {
    require_once('security_middleware.php');
    
    // Verify the token
    $verification = sb_captcha_verify($token, 'chat_security');
    
    if (!$verification['success']) {
        // Log failed attempt
        if ($challenge_id) {
            sb_db_query('UPDATE sb_security_captcha_challenges SET attempts = attempts + 1 WHERE id = ' . intval($challenge_id));
        }
        
        sb_security_log_violation('captcha_failed', 'low', 'CAPTCHA verification failed. Score: ' . ($verification['score'] ?? 'N/A'));
        
        return [
            'success' => false,
            'error' => 'CAPTCHA verification failed',
            'score' => $verification['score'] ?? 0
        ];
    }
    
    // Clear challenge
    if ($challenge_id) {
        sb_security_captcha_solved($challenge_id);
    } else {
        // Clear all active challenges for this user/IP
        $ip = sb_security_get_ip();
        $user_id = sb_security_get_user_id();
        
        $where = 'ip_address = "' . sb_db_escape($ip) . '"';
        if ($user_id) {
            $where .= ' OR user_id = ' . intval($user_id);
        }
        
        sb_db_query('UPDATE sb_security_captcha_challenges SET solved = 1 WHERE (' . $where . ') AND required_until > NOW() AND solved = 0');
    }
    
    return [
        'success' => true,
        'score' => $verification['score'],
        'message' => 'CAPTCHA verification successful'
    ];
}

// Generate CAPTCHA HTML widget
function sb_captcha_get_widget_html() {
    $site_key = sb_captcha_get_site_key();
    
    if (empty($site_key)) {
        return '<!-- reCAPTCHA not configured -->';
    }
    
    $html = '
    <div id="sb-captcha-container" class="sb-captcha-overlay" style="display: none;">
        <div class="sb-captcha-modal">
            <div class="sb-captcha-header">
                <h3>Security Verification</h3>
                <p>Please complete the verification to continue</p>
            </div>
            <div class="sb-captcha-body">
                <div id="sb-recaptcha-widget"></div>
                <div class="sb-captcha-loading" style="display: none;">
                    <div class="sb-loader"></div>
                    <p>Verifying...</p>
                </div>
                <div class="sb-captcha-error" style="display: none;">
                    <p class="sb-error-message"></p>
                    <button class="sb-btn sb-btn-retry">Try Again</button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://www.google.com/recaptcha/api.js?render=' . $site_key . '"></script>
    ';
    
    return $html;
}

// JavaScript for CAPTCHA handling
function sb_captcha_get_js() {
    $site_key = sb_captcha_get_site_key();
    
    if (empty($site_key)) {
        return '';
    }
    
    return "
    var SBCaptcha = {
        siteKey: '" . $site_key . "',
        challengeId: null,
        pendingRequest: null,
        
        init: function() {
            // Load reCAPTCHA script if not already loaded
            if (typeof grecaptcha === 'undefined') {
                var script = document.createElement('script');
                script.src = 'https://www.google.com/recaptcha/api.js?render=' + this.siteKey;
                document.head.appendChild(script);
            }
        },
        
        show: function(challengeId) {
            this.challengeId = challengeId;
            document.getElementById('sb-captcha-container').style.display = 'flex';
            this.execute();
        },
        
        hide: function() {
            document.getElementById('sb-captcha-container').style.display = 'none';
            this.challengeId = null;
        },
        
        execute: function() {
            var self = this;
            document.querySelector('.sb-captcha-body').style.display = 'block';
            document.querySelector('.sb-captcha-loading').style.display = 'flex';
            document.querySelector('.sb-captcha-error').style.display = 'none';
            
            grecaptcha.ready(function() {
                grecaptcha.execute(self.siteKey, {action: 'chat_security'})
                    .then(function(token) {
                        self.verify(token);
                    })
                    .catch(function(error) {
                        self.showError('Failed to generate CAPTCHA token');
                    });
            });
        },
        
        verify: function(token) {
            var self = this;
            
            fetch(SB_AJAX_URL, {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'function=verify-captcha&token=' + encodeURIComponent(token) + 
                      '&challenge_id=' + (this.challengeId || '') +
                      '&login-cookie=' + encodeURIComponent(SB.get('login-cookie') || '')
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    self.hide();
                    // Retry pending request if any
                    if (self.pendingRequest) {
                        self.pendingRequest.retry();
                        self.pendingRequest = null;
                    }
                } else {
                    self.showError(data.error || 'Verification failed. Please try again.');
                }
            })
            .catch(error => {
                self.showError('Network error. Please try again.');
            });
        },
        
        showError: function(message) {
            document.querySelector('.sb-captcha-loading').style.display = 'none';
            document.querySelector('.sb-captcha-error').style.display = 'block';
            document.querySelector('.sb-error-message').textContent = message;
        }
    };
    
    // Initialize on page load
    document.addEventListener('DOMContentLoaded', function() {
        SBCaptcha.init();
        
        // Retry button handler
        var retryBtn = document.querySelector('.sb-btn-retry');
        if (retryBtn) {
            retryBtn.addEventListener('click', function() {
                SBCaptcha.execute();
            });
        }
    });
    ";
}

?>

