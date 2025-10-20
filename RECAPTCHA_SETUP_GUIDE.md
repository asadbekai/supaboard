# reCAPTCHA Setup Guide

## Quick Steps

### 1. Get reCAPTCHA Keys

🔗 Visit: https://www.google.com/recaptcha/admin

**Registration Details:**
- Label: `Sapienta Chat Security` (or any name you want)
- Type: **reCAPTCHA v3** (important: NOT v2!)
- Domains: `sb-dev.sapienta.ai`, `localhost` (add your domain)
- Accept Terms of Service

**You'll get 2 keys:**
- **Site Key** (public) - starts with `6L...`
- **Secret Key** (private) - starts with `6L...`

### 2. Configure Keys

**Option A: Via Dashboard (Recommended)**

1. Go to: `https://sb-dev.sapienta.ai/account/security_dashboard.php`
2. Click "Settings" tab
3. Find "CAPTCHA" section
4. Paste Site Key and Secret Key
5. Click "Save Settings"

**Option B: Via Command Line**

```bash
docker exec sapienta_db mysql -u _Csc5387r -p'Y85nz8p@9' sb_39581905 -e "
UPDATE sb_settings SET value = 'YOUR_SITE_KEY_HERE' WHERE name = 'security-captcha-site-key';
UPDATE sb_settings SET value = 'YOUR_SECRET_KEY_HERE' WHERE name = 'security-captcha-secret-key';
"
```

### 3. Verify Configuration

```bash
docker exec sapienta_db mysql -u _Csc5387r -p'Y85nz8p@9' sb_39581905 -e "
SELECT name, 
       IF(LENGTH(value) > 0, CONCAT(LEFT(value, 10), '...'), 'NOT SET') as status,
       LENGTH(value) as length
FROM sb_settings WHERE name LIKE 'security-captcha-%';
"
```

Expected: Both keys should show ~40 characters

### 4. Test CAPTCHA

**CAPTCHA will appear when:**
- User has 3+ security violations in 1 hour (default)
- Rapid message sending detected (>5 messages in 10 seconds)
- Duplicate/spam messages detected
- Multiple failed login attempts

**To test manually:**

1. Send 10+ messages rapidly in chat
2. CAPTCHA modal should appear
3. Complete verification
4. Chat should work normally after passing

## Troubleshooting

### CAPTCHA Not Appearing

**Check 1: Keys are configured**
```bash
docker exec sapienta_db mysql -u _Csc5387r -p'Y85nz8p@9' sb_39581905 -e "
SELECT name, LENGTH(value) as length FROM sb_settings 
WHERE name LIKE 'security-captcha-%';
"
```
Both should show length > 30

**Check 2: CAPTCHA is enabled**
```bash
docker exec sapienta_db mysql -u _Csc5387r -p'Y85nz8p@9' sb_39581905 -e "
SELECT value FROM sb_settings WHERE name = 'security-captcha-enabled';
"
```
Should return: `true`

**Check 3: Domain is registered**
- Go to https://www.google.com/recaptcha/admin
- Verify your domain is in the list
- Add `localhost` for testing

**Check 4: JavaScript console**
- Open browser console (F12)
- Check for reCAPTCHA errors
- Make sure security.js is loaded

### CAPTCHA Always Appearing

**Lower the threshold:**
```bash
docker exec sapienta_db mysql -u _Csc5387r -p'Y85nz8p@9' sb_39581905 -e "
UPDATE sb_settings SET value = '5' WHERE name = 'security-captcha-threshold';
"
```
(Increases threshold from 3 to 5 violations)

**Or disable temporarily:**
```bash
docker exec sapienta_db mysql -u _Csc5387r -p'Y85nz8p@9' sb_39581905 -e "
UPDATE sb_settings SET value = 'false' WHERE name = 'security-captcha-enabled';
"
```

### Wrong reCAPTCHA Version

**If you accidentally registered v2:**
1. Go to https://www.google.com/recaptcha/admin
2. Delete the v2 site
3. Create a NEW site
4. Select **reCAPTCHA v3** (not v2!)
5. Update the keys

## Configuration Values

**Current Settings:**

| Setting | Default | Description |
|---------|---------|-------------|
| `security-captcha-enabled` | `true` | Enable/disable CAPTCHA system |
| `security-captcha-threshold` | `3` | Violations before CAPTCHA required |
| `security-captcha-site-key` | `""` | Public key (frontend) |
| `security-captcha-secret-key` | `""` | Private key (backend) |

**Adjust threshold:**
```bash
# Make CAPTCHA appear after 5 violations instead of 3
docker exec sapienta_db mysql -u _Csc5387r -p'Y85nz8p@9' sb_39581905 -e "
UPDATE sb_settings SET value = '5' WHERE name = 'security-captcha-threshold';
"
```

## Testing Checklist

- [ ] reCAPTCHA keys obtained from Google
- [ ] Keys configured (via dashboard or CLI)
- [ ] Keys verified (both ~40 chars)
- [ ] Domain registered in reCAPTCHA console
- [ ] Triggered CAPTCHA by rapid messaging
- [ ] Successfully completed CAPTCHA
- [ ] Chat works normally after passing
- [ ] Security dashboard shows CAPTCHA challenges

## Support

**View CAPTCHA statistics:**
- Dashboard: `/account/security_dashboard.php` → Overview tab
- Look for "Active CAPTCHA" metric

**View who got CAPTCHA challenges:**
```bash
docker exec sapienta_db mysql -u _Csc5387r -p'Y85nz8p@9' sb_39581905 -e "
SELECT * FROM sb_security_captcha_challenges 
ORDER BY created_at DESC LIMIT 10;
"
```

## Additional Resources

- **reCAPTCHA Admin**: https://www.google.com/recaptcha/admin
- **reCAPTCHA Docs**: https://developers.google.com/recaptcha/docs/v3
- **Security Dashboard**: `/account/security_dashboard.php`
- **Full Guide**: `/docs/SECURITY_IMPLEMENTATION_GUIDE.md`

