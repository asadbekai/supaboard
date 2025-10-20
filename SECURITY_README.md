# Security System

## Overview

This security system provides CAPTCHA, rate limiting, WAF, and blacklist protection **for chat widget users only**. Admin and agent users are exempt from all security checks.

## Quick Start

### For Admins/Agents
✅ No action needed - security is automatically bypassed for you

### For reCAPTCHA Setup (Chat Users)
1. Get keys from https://www.google.com/recaptcha/admin (use v3)
2. Add your domain(s) to reCAPTCHA console
3. Configure in `/account/security_dashboard.php` or via database:
   ```bash
   docker exec sapienta_db mysql -u _Csc5387r -p'Y85nz8p@9' sb_39581905 -e "
   UPDATE sb_settings SET value = 'YOUR_SITE_KEY' WHERE name = 'security-captcha-site-key';
   UPDATE sb_settings SET value = 'YOUR_SECRET_KEY' WHERE name = 'security-captcha-secret-key';
   "
   ```

## Security Coverage

| Feature | Chat Users | Admins/Agents |
|---------|-----------|---------------|
| CAPTCHA | ✅ Enabled | ❌ Bypassed |
| Rate Limiting | ✅ Enabled | ❌ Bypassed |
| WAF | ✅ Enabled | ❌ Bypassed |
| Blacklist | ✅ Enabled | ✅ Enabled* |

*Blacklist remains active for everyone as final safety measure

## Files

### Core Security
- `script/include/security_middleware.php` - Rate limiting, WAF, blacklist
- `script/include/security_captcha.php` - reCAPTCHA integration
- `script/include/ajax.php` - Security enforcement (lines 72-120)
- `script/js/security.js` - Frontend CAPTCHA handling

### Configuration
- `script/resources/json/security-settings.json` - Default settings
- `migrations/add_security_system.sql` - Database schema

### Management
- `account/security_dashboard.php` - Admin dashboard
- `script/cron_security.php` - Maintenance cron job

## Documentation

- `RECAPTCHA_SETUP_GUIDE.md` - reCAPTCHA configuration
- `SECURITY_ADMIN_EXEMPTION.md` - How admin exemption works
- `docs/SECURITY_IMPLEMENTATION_GUIDE.md` - Complete technical guide
- `docs/archive/` - Additional documentation

## Troubleshooting

### Conversations Tab Error
If you see "AppID doesn't match" error:
1. Hard refresh browser (Ctrl+Shift+R)
2. Clear cache
3. Admin panel should work without reCAPTCHA

### CAPTCHA Not Working
1. Check keys configured: `SELECT * FROM sb_settings WHERE name LIKE 'security-captcha%'`
2. Verify domain in reCAPTCHA console
3. Test as regular user (not admin)

## Maintenance

Run daily cron:
```bash
php /home/azureuser/supa-board/script/cron_security.php
```

This cleans up old rate limit entries and expired CAPTCHA challenges.

