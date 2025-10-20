/*
 * ==========================================================
 * SECURITY.JS
 * ==========================================================
 *
 * Frontend security handling for CAPTCHA and rate limiting
 * © 2017-2025 board.support. All rights reserved.
 *
 */

(function() {
    'use strict';

    var SBSecurity = {
        captchaLoaded: false,
        captchaSiteKey: null,
        pendingRequest: null,
        retryTimers: {},

        init: function() {
            // Check if CAPTCHA is required on page load
            this.checkCaptchaStatus();
            
            // Intercept AJAX responses
            this.interceptAjaxResponses();
        },

        checkCaptchaStatus: function() {
            var self = this;
            
            SBF.ajax({
                function: 'get-captcha-status'
            }, function(response) {
                if (response && response.required) {
                    self.captchaSiteKey = response.site_key;
                    self.showCaptcha(response.challenge_id, response.reason);
                } else if (response && response.site_key) {
                    self.captchaSiteKey = response.site_key;
                    // Don't load script proactively to avoid domain mismatch errors
                    // Script will be loaded on-demand when CAPTCHA is actually needed
                    // self.loadCaptchaScript();
                }
            });
        },

        loadCaptchaScript: function() {
            if (this.captchaLoaded || !this.captchaSiteKey) {
                return;
            }
            
            var script = document.createElement('script');
            script.src = 'https://www.google.com/recaptcha/api.js?render=' + this.captchaSiteKey;
            script.onload = function() {
                SBSecurity.captchaLoaded = true;
            };
            script.onerror = function() {
                console.warn('[Security] Failed to load reCAPTCHA script. Check domain configuration.');
                console.warn('[Security] See TROUBLESHOOTING_RECAPTCHA_APPID_ERROR.md for help');
            };
            document.head.appendChild(script);
        },

        showCaptcha: function(challengeId, reason) {
            var self = this;
            
            if (!this.captchaSiteKey) {
                console.error('CAPTCHA site key not configured');
                return;
            }
            
            // Create overlay if it doesn't exist
            if (!document.getElementById('sb-security-captcha-overlay')) {
                var overlay = document.createElement('div');
                overlay.id = 'sb-security-captcha-overlay';
                overlay.className = 'sb-security-overlay';
                overlay.innerHTML = `
                    <div class="sb-security-modal">
                        <div class="sb-security-header">
                            <h3>Security Verification Required</h3>
                            <p>${reason || 'Please verify you are human to continue'}</p>
                        </div>
                        <div class="sb-security-body">
                            <div class="sb-security-loading">
                                <div class="sb-loader"></div>
                                <p>Loading verification...</p>
                            </div>
                            <div class="sb-security-error" style="display: none;">
                                <p class="sb-error-message"></p>
                                <button class="sb-btn sb-btn-retry">Try Again</button>
                            </div>
                            <div class="sb-security-success" style="display: none;">
                                <p>✓ Verification successful!</p>
                            </div>
                        </div>
                    </div>
                `;
                document.body.appendChild(overlay);
                
                // Retry button handler
                overlay.querySelector('.sb-btn-retry').addEventListener('click', function() {
                    self.executeCaptcha(challengeId);
                });
            }
            
            var overlay = document.getElementById('sb-security-captcha-overlay');
            overlay.style.display = 'flex';
            
            // Load CAPTCHA and execute
            this.loadCaptchaScript();
            setTimeout(function() {
                self.executeCaptcha(challengeId);
            }, 500);
        },

        executeCaptcha: function(challengeId) {
            var self = this;
            var overlay = document.getElementById('sb-security-captcha-overlay');
            
            if (!overlay) return;
            
            overlay.querySelector('.sb-security-loading').style.display = 'block';
            overlay.querySelector('.sb-security-error').style.display = 'none';
            overlay.querySelector('.sb-security-success').style.display = 'none';
            
            if (typeof grecaptcha === 'undefined') {
                setTimeout(function() {
                    self.executeCaptcha(challengeId);
                }, 500);
                return;
            }
            
            grecaptcha.ready(function() {
                grecaptcha.execute(self.captchaSiteKey, {action: 'chat_security'})
                    .then(function(token) {
                        self.verifyCaptcha(token, challengeId);
                    })
                    .catch(function(error) {
                        self.showCaptchaError('Failed to generate verification token');
                    });
            });
        },

        verifyCaptcha: function(token, challengeId) {
            var self = this;
            
            SBF.ajax({
                function: 'verify-captcha',
                token: token,
                challenge_id: challengeId
            }, function(response) {
                if (response && response.success) {
                    self.hideCaptcha(true);
                    
                    // Retry pending request if any
                    if (self.pendingRequest) {
                        var req = self.pendingRequest;
                        self.pendingRequest = null;
                        SBF.ajax(req.data, req.callback);
                    }
                } else {
                    self.showCaptchaError(response.error || 'Verification failed. Please try again.');
                }
            });
        },

        showCaptchaError: function(message) {
            var overlay = document.getElementById('sb-security-captcha-overlay');
            if (!overlay) return;
            
            overlay.querySelector('.sb-security-loading').style.display = 'none';
            overlay.querySelector('.sb-security-error').style.display = 'block';
            overlay.querySelector('.sb-error-message').textContent = message;
        },

        hideCaptcha: function(showSuccess) {
            var overlay = document.getElementById('sb-security-captcha-overlay');
            if (!overlay) return;
            
            if (showSuccess) {
                overlay.querySelector('.sb-security-loading').style.display = 'none';
                overlay.querySelector('.sb-security-error').style.display = 'none';
                overlay.querySelector('.sb-security-success').style.display = 'block';
                
                setTimeout(function() {
                    overlay.style.display = 'none';
                }, 2000);
            } else {
                overlay.style.display = 'none';
            }
        },

        handleRateLimit: function(retryAfter) {
            var message = 'Please slow down. You can try again in ' + retryAfter + ' seconds.';
            
            // Show rate limit message in chat
            if (typeof SBChat !== 'undefined') {
                SBChat.showMessage('Rate Limit', message, 'error');
            } else {
                alert(message);
            }
            
            // Disable send button temporarily
            var sendBtn = document.querySelector('.sb-send-btn, .sb-chat-btn');
            if (sendBtn) {
                sendBtn.disabled = true;
                sendBtn.classList.add('sb-disabled');
                
                var originalText = sendBtn.textContent;
                var countdown = retryAfter;
                
                var timer = setInterval(function() {
                    countdown--;
                    sendBtn.textContent = 'Wait ' + countdown + 's';
                    
                    if (countdown <= 0) {
                        clearInterval(timer);
                        sendBtn.disabled = false;
                        sendBtn.classList.remove('sb-disabled');
                        sendBtn.textContent = originalText;
                    }
                }, 1000);
            }
        },

        handleSecurityViolation: function(message) {
            var msg = message || 'Your request was blocked by our security policy.';
            
            // Clean up the message for better user experience
            var userFriendlyMsg = '⚠️ Security Alert\n\n' +
                'Your message was blocked for security reasons.\n' +
                'Please avoid using special characters or suspicious content.\n\n' +
                'If you believe this is an error, please contact support.';
            
            // Try to show in chat widget
            if (typeof SBChat !== 'undefined' && SBChat.showMessage) {
                SBChat.showMessage('Security Alert', userFriendlyMsg, 'error');
            } else if (typeof SBF !== 'undefined' && SBF.alert) {
                SBF.alert(userFriendlyMsg, 'error');
            } else {
                // Fallback: Create a custom notification
                this.showCustomNotification('Security Alert', userFriendlyMsg, 'error');
            }
            
            // Log for debugging (visible in console)
            console.warn('[Security] Request blocked:', msg);
        },

        handleAccessDenied: function(message) {
            var msg = message || 'Your access has been denied.';
            
            if (typeof SBChat !== 'undefined') {
                SBChat.showMessage('Access Denied', msg, 'error');
            } else {
                alert(msg);
            }
            
            // Optionally redirect or disable chat
            var chatWidget = document.querySelector('.sb-chat, #sb-chat');
            if (chatWidget) {
                chatWidget.style.opacity = '0.5';
                chatWidget.style.pointerEvents = 'none';
            }
        },

        showCustomNotification: function(title, message, type) {
            // Create a custom notification element
            var notification = document.createElement('div');
            notification.className = 'sb-security-notification sb-security-notification-' + (type || 'info');
            notification.innerHTML = `
                <div class="sb-security-notification-content">
                    <div class="sb-security-notification-title">${title}</div>
                    <div class="sb-security-notification-message">${message.replace(/\n/g, '<br>')}</div>
                    <button class="sb-security-notification-close">×</button>
                </div>
            `;
            
            // Add styles if not already added
            if (!document.getElementById('sb-security-notification-styles')) {
                var style = document.createElement('style');
                style.id = 'sb-security-notification-styles';
                style.textContent = `
                    .sb-security-notification {
                        position: fixed;
                        top: 20px;
                        right: 20px;
                        max-width: 400px;
                        background: white;
                        border-radius: 8px;
                        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                        z-index: 999999;
                        animation: slideIn 0.3s ease;
                    }
                    .sb-security-notification-error {
                        border-left: 4px solid #e74c3c;
                    }
                    .sb-security-notification-content {
                        padding: 16px 20px;
                        position: relative;
                    }
                    .sb-security-notification-title {
                        font-weight: bold;
                        font-size: 16px;
                        margin-bottom: 8px;
                        color: #333;
                    }
                    .sb-security-notification-message {
                        font-size: 14px;
                        line-height: 1.5;
                        color: #666;
                    }
                    .sb-security-notification-close {
                        position: absolute;
                        top: 12px;
                        right: 12px;
                        background: none;
                        border: none;
                        font-size: 24px;
                        color: #999;
                        cursor: pointer;
                        padding: 0;
                        width: 24px;
                        height: 24px;
                        line-height: 24px;
                    }
                    .sb-security-notification-close:hover {
                        color: #333;
                    }
                    @keyframes slideIn {
                        from {
                            transform: translateX(400px);
                            opacity: 0;
                        }
                        to {
                            transform: translateX(0);
                            opacity: 1;
                        }
                    }
                `;
                document.head.appendChild(style);
            }
            
            document.body.appendChild(notification);
            
            // Close button handler
            notification.querySelector('.sb-security-notification-close').addEventListener('click', function() {
                notification.remove();
            });
            
            // Auto-remove after 8 seconds
            setTimeout(function() {
                if (notification.parentNode) {
                    notification.remove();
                }
            }, 8000);
        },

        interceptAjaxResponses: function() {
            var self = this;
            
            // Override SBF.ajax if it exists
            if (typeof SBF !== 'undefined' && SBF.ajax) {
                var originalAjax = SBF.ajax;
                
                SBF.ajax = function(data, callback) {
                    var wrappedCallback = function(response) {
                        // Check for security errors in object format
                        if (response && typeof response === 'object' && !Array.isArray(response)) {
                            if (response.error === 'captcha_required') {
                                // Store pending request
                                self.pendingRequest = {
                                    data: data,
                                    callback: callback
                                };
                                
                                self.showCaptcha(response.challenge_id, response.message);
                                return;
                            } else if (response.error === 'rate_limit') {
                                self.handleRateLimit(response.retry_after || 60);
                                return;
                            } else if (response.error === 'security_violation') {
                                self.handleSecurityViolation(response.message);
                                return;
                            } else if (response.error === 'access_denied') {
                                self.handleAccessDenied(response.message);
                                return;
                            }
                        }
                        
                        // Check for security errors in Support Board array format
                        // Format: ['error', 'error_code', 'error_message', ...]
                        if (Array.isArray(response) && response[0] === 'error') {
                            var errorCode = response[1] || '';
                            var errorMessage = response[2] || '';
                            
                            // Check for security-related errors
                            if (errorCode === 'security_violation' || 
                                errorMessage.toLowerCase().includes('security') ||
                                errorMessage.toLowerCase().includes('blocked')) {
                                self.handleSecurityViolation(errorMessage);
                                return; // Stop processing to prevent JS errors
                            }
                            
                            if (errorCode === 'rate_limit' || 
                                errorMessage.toLowerCase().includes('rate limit')) {
                                // Try to extract retry time from message
                                var retryMatch = errorMessage.match(/(\d+)\s*second/i);
                                var retryAfter = retryMatch ? parseInt(retryMatch[1]) : 60;
                                self.handleRateLimit(retryAfter);
                                return;
                            }
                            
                            if (errorCode === 'access_denied' || 
                                errorCode === 'blacklisted') {
                                self.handleAccessDenied(errorMessage);
                                return;
                            }
                        }
                        
                        // Call original callback
                        if (callback) {
                            callback(response);
                        }
                    };
                    
                    // Call original AJAX function with wrapped callback
                    originalAjax.call(SBF, data, wrappedCallback);
                };
            }
        }
    };

    // Initialize when DOM is ready
    // Only initialize for chat widget, not admin panel
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() {
            // Check if this is admin panel or chat widget
            var isAdminPanel = document.body.classList.contains('sb-admin') || 
                             document.querySelector('.sb-admin') !== null ||
                             window.location.pathname.includes('/admin') ||
                             window.location.pathname.includes('/account');
            
            if (!isAdminPanel) {
                SBSecurity.init();
            }
        });
    } else {
        // Check if this is admin panel or chat widget
        var isAdminPanel = document.body.classList.contains('sb-admin') || 
                         document.querySelector('.sb-admin') !== null ||
                         window.location.pathname.includes('/admin') ||
                         window.location.pathname.includes('/account');
        
        if (!isAdminPanel) {
            SBSecurity.init();
        }
    }

    // Expose to global scope
    window.SBSecurity = SBSecurity;

})();

