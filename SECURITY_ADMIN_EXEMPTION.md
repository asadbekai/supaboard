# Security System - Admin/Agent Exemption

## Overview

The security system (CAPTCHA, rate limiting, WAF) is now configured to apply **ONLY** to:
- ✅ Chat widget users (visitors/customers)
- ✅ WhatsApp message sending
- ❌ **NOT** admin panel
- ❌ **NOT** agent users
- ❌ **NOT** backend operations

This ensures admins and agents can work without interruption while keeping chat interactions secure.

---

## What Changed

### 1. Backend Security Logic (`/script/include/ajax.php`)

**Before:**
- Security checks applied to ALL AJAX functions except a small whitelist
- Admin panel functions like `get-conversations` were being checked
- Caused reCAPTCHA domain errors in admin panel

**After:**
- Security ONLY applies to specific chat functions: `send-message`, `login`, `update-user-details`
- Admin and agent users are automatically exempted from all security checks
- All admin panel functions bypass security entirely

**Code Change (Lines 72-90):**
```php
// Security-exempt functions (don't apply security checks)
// Only apply security to chat widget and WhatsApp message sending
$security_enabled_functions = ['send-message', 'login', 'update-user-details'];

// Check if current user is admin/agent (exempt from security)
$is_admin_or_agent = false;
$active_user = sb_get_active_user();
if ($active_user && isset($active_user['user_type']) && in_array($active_user['user_type'], ['agent', 'admin'])) {
    $is_admin_or_agent = true;
}

// Apply security ONLY to chat functions AND when user is not admin/agent
$apply_security = !$is_admin_or_agent && in_array($function, $security_enabled_functions);

if ($apply_security) {
    // Security checks here...
}
```

---

### 2. Frontend Security Script (`/script/js/security.js`)

**Before:**
- `security.js` initialized on every page load
- Tried to load reCAPTCHA script even in admin panel
- Caused "AppID doesn't match" errors

**After:**
- `security.js` detects if it's running in admin panel
- Only initializes for chat widget
- No reCAPTCHA loading or AJAX interception in admin panel

**Code Change (Lines 432-456):**
```javascript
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
}
```

---

## Security Coverage

### ✅ Protected (Security Applies)

| Function | Checks Applied | Who |
|----------|---------------|-----|
| `send-message` | CAPTCHA, Rate Limit, WAF, Blacklist | Chat widget users only |
| `login` | Rate Limit, WAF | All users (but admins skip other checks) |
| `update-user-details` | Rate Limit, WAF | Chat widget users only |

### ❌ Not Protected (Security Bypassed)

| Function | Why Exempted |
|----------|--------------|
| `get-conversations` | Admin panel function |
| `get-users` | Admin panel function |
| `update-user` | Admin panel function |
| `get-settings` | Admin panel function |
| `save-settings` | Admin panel function |
| All other AJAX | Not chat-related or admin-only |

**Note:** Admin/agent users are **always** exempted from security checks, even for `send-message`.

---

## User Type Detection

The system identifies users by `user_type`:

```php
$active_user = sb_get_active_user();
if ($active_user['user_type'] === 'admin') {
    // Bypass all security
}
if ($active_user['user_type'] === 'agent') {
    // Bypass all security
}
if ($active_user['user_type'] === 'user' || $active_user['user_type'] === 'lead') {
    // Apply security checks
}
```

---

## Benefits

### For Admins/Agents:
- ✅ No CAPTCHA challenges
- ✅ No rate limiting (send unlimited messages)
- ✅ No WAF false positives
- ✅ No domain configuration required
- ✅ Works from any IP address
- ✅ Admin panel loads faster (no security.js)

### For Chat Users:
- ✅ Still protected from spam
- ✅ CAPTCHA appears after suspicious activity
- ✅ Rate limiting prevents abuse
- ✅ WAF blocks malicious input
- ✅ Blacklist blocks banned IPs

### For System:
- ✅ Reduces false positives
- ✅ Better performance (less processing)
- ✅ Cleaner logs (only real threats)
- ✅ No reCAPTCHA domain issues

---

## Testing

### Test Admin Panel Works:
1. Log in to admin panel at `/account/index.php`
2. Go to Conversations tab
3. ✅ Should load without errors
4. ✅ No "AppID doesn't match" error in console
5. ✅ No CAPTCHA prompts

### Test Chat Security Still Works:
1. Open chat widget (as anonymous user)
2. Send 10+ messages rapidly
3. ✅ CAPTCHA should appear (if configured)
4. ✅ Rate limit should trigger
5. After completing CAPTCHA, chat should work normally

### Test Agent Exemption:
1. Log in as agent in admin panel
2. Reply to conversations rapidly
3. ✅ No rate limiting
4. ✅ No CAPTCHA
5. ✅ No security blocks

---

## Configuration

### Current Security Settings:

All security features remain **enabled** but only apply to chat users:

```sql
SELECT name, value FROM sb_settings WHERE name LIKE 'security-%';
```

| Setting | Value | Effect |
|---------|-------|--------|
| `security-captcha-enabled` | `true` | CAPTCHA for chat users only |
| `security-rate-limit-enabled` | `true` | Rate limits for chat users only |
| `security-waf-enabled` | `true` | WAF for chat users only |
| `security-blacklist-enabled` | `true` | Blacklist for all (including admins) |

**Note:** Blacklist is always enforced (highest priority), even for admins, as an extra safety measure.

---

## Troubleshooting

### Admin Panel Still Shows Errors?

1. **Hard refresh:** Ctrl+Shift+R or Cmd+Shift+R
2. **Clear cache:** Browser settings → Clear browsing data
3. **Check user type:** Make sure you're logged in as admin/agent

### Security Not Working in Chat?

1. **Check settings:**
   ```bash
   docker exec sapienta_db mysql -u _Csc5387r -p'Y85nz8p@9' sb_39581905 -e "
   SELECT value FROM sb_settings WHERE name = 'security-captcha-enabled';
   "
   ```
   Should return: `true`

2. **Check user type:** Security only applies to `user` and `lead` types
3. **Trigger security:** Send 10+ messages rapidly in chat widget

### Still Getting CAPTCHA in Admin?

This shouldn't happen, but if it does:

1. Check if you're logged in as admin (not as regular user)
2. Clear browser cache and refresh
3. Check console for `security.js` errors
4. Verify `ajax.php` changes were applied correctly

---

## Files Modified

| File | Lines Changed | Purpose |
|------|---------------|---------|
| `/script/include/ajax.php` | 72-90 | Limit security to chat functions only |
| `/script/js/security.js` | 432-456 | Don't initialize in admin panel |

---

## Rollback Instructions

If you need to revert to applying security to all endpoints:

### Rollback `ajax.php`:
```php
// Old behavior: apply to all except whitelist
$security_exempt = ['verify-captcha', 'get-captcha-status', 'installation', 'verification-cookie'];

if (!in_array($function, $security_exempt)) {
    // Apply security...
}
```

### Rollback `security.js`:
```javascript
// Old behavior: always initialize
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function() {
        SBSecurity.init();
    });
} else {
    SBSecurity.init();
}
```

---

## Summary

**Old Behavior:**
- Security applied to all AJAX functions
- Admin panel affected by CAPTCHA/rate limits
- Domain configuration required
- More false positives

**New Behavior:**
- Security applies ONLY to chat widget users
- Admins/agents completely exempt
- No domain configuration needed
- Focused protection where it matters

This configuration matches your requirement: **"Security only for chat widget and WhatsApp, not for admin panel."**

