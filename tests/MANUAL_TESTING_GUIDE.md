# 🧪 Manual Security Testing Guide

Complete guide for manually testing all security features.

---

## 📋 Pre-Testing Checklist

- [ ] Security system deployed
- [ ] Database migration completed
- [ ] Admin access to dashboard
- [ ] Browser developer console open (F12)
- [ ] Test user account available

---

## 🎯 TEST 1: Security Dashboard Access

### Steps:
1. Navigate to: `https://sb-dev.sapienta.ai/account/`
2. Login with admin credentials:
   - Email: `admin@localhost`
   - Password: `password`
3. Navigate to: `https://sb-dev.sapienta.ai/account/security_dashboard.php`

### Expected Results:
- ✓ Dashboard loads without errors
- ✓ Shows 4 metric cards (Violations, Rate Limited, Blacklisted, CAPTCHA)
- ✓ Displays "No violations" message (if clean system)
- ✓ All tabs visible (Overview, Violations, Blacklist, Settings)

### Console Check:
```
API Response (get-logs): []
API Response (get-blacklist): []
```

---

## 🛡️ TEST 2: WAF Protection

### Test 2.1: SQL Injection Block

**Steps:**
1. Open chat widget on your site
2. Try to send message: `' UNION SELECT * FROM users--`

**Expected:**
- ✗ Message blocked
- ✓ Error: "Request blocked by security policy"
- ✓ Violation logged in dashboard
- ✓ Dashboard shows: "SQL Injection Attempt"

### Test 2.2: XSS Attack Block

**Steps:**
1. Try to send message: `<script>alert('XSS')</script>`

**Expected:**
- ✗ Message blocked
- ✓ Error: "Request blocked by security policy"
- ✓ Violation logged as "XSS Attempt"

### Test 2.3: Path Traversal Block

**Steps:**
1. Try to upload file with path: `../../etc/passwd`

**Expected:**
- ✗ Upload blocked
- ✓ Violation logged as "Path Traversal"

### Test 2.4: Normal Message (Should Work)

**Steps:**
1. Send normal message: `Hello, I need help with my order`

**Expected:**
- ✓ Message sent successfully
- ✓ No errors
- ✓ No violations logged

---

## ⏱️ TEST 3: Rate Limiting

### Test 3.1: Message Rate Limit

**Steps:**
1. Send 15 messages rapidly (within 30 seconds)
2. Try to send 16th message

**Expected:**
- ✓ First 10 messages succeed
- ✗ 11th message blocked with: "Rate limit exceeded"
- ✓ Error shows retry timer: "Please wait X seconds"
- ✓ Dashboard shows rate limit violation

### Test 3.2: Conversation Rate Limit

**Steps:**
1. Create 6 new conversations within 5 minutes
2. Try to create 7th conversation

**Expected:**
- ✓ First 5 conversations created
- ✗ 6th conversation blocked
- ✓ Error: "Too many conversations"

### Test 3.3: Login Rate Limit

**Steps:**
1. Attempt login with wrong password 6 times
2. Try 7th login attempt

**Expected:**
- ✗ 6th attempt blocked
- ✓ Error: "Too many login attempts"
- ✓ Shows cooldown timer

### Test 3.4: Rate Limit Reset

**Steps:**
1. Wait for rate limit window to expire (1 minute for messages)
2. Try sending message again

**Expected:**
- ✓ Message sends successfully
- ✓ Rate limit counter reset

---

## 🚫 TEST 4: Blacklist System

### Test 4.1: Add IP to Blacklist

**Steps:**
1. Go to Security Dashboard → Blacklist tab
2. Click "Add to Blacklist"
3. Fill in:
   - Type: `IP Address`
   - Value: `203.0.113.50` (test IP)
   - Reason: `Manual test`
   - Expires: 1 hour from now
4. Click "Add"

**Expected:**
- ✓ Entry appears in blacklist table
- ✓ Shows expiration time
- ✓ Shows reason

### Test 4.2: Verify Blacklist Block

**Steps:**
1. Use VPN or proxy to connect from blacklisted IP
2. Try to access chat

**Expected:**
- ✗ Access denied
- ✓ Error: "Your access has been blocked"

### Test 4.3: Remove from Blacklist

**Steps:**
1. In dashboard, find the test entry
2. Click "Remove" button
3. Confirm removal

**Expected:**
- ✓ Entry removed from list
- ✓ Access restored from that IP

### Test 4.4: Auto-Blacklist

**Steps:**
1. Trigger 10+ violations from same IP within 24 hours
   - Send malicious payloads repeatedly
2. Check blacklist

**Expected:**
- ✓ IP automatically added to blacklist
- ✓ Reason: "Auto-blocked: excessive violations"

---

## 🤖 TEST 5: CAPTCHA System

### Test 5.1: CAPTCHA Not Required Initially

**Steps:**
1. Fresh session, send normal message

**Expected:**
- ✓ No CAPTCHA challenge
- ✓ Message sends normally

### Test 5.2: Trigger CAPTCHA

**Steps:**
1. Trigger 3 security violations:
   - Send SQL injection attempt
   - Send XSS attempt
   - Send another malicious payload
2. Try to send normal message

**Expected:**
- ✓ CAPTCHA modal appears
- ✓ Shows Google reCAPTCHA widget
- ✓ Message blocked until CAPTCHA solved

### Test 5.3: CAPTCHA Verification

**Steps:**
1. Complete CAPTCHA challenge
2. Original message should be retried

**Expected:**
- ✓ CAPTCHA verified
- ✓ Message sent successfully
- ✓ CAPTCHA requirement cleared

### Test 5.4: CAPTCHA Keys Configuration

**Steps:**
1. Dashboard → Settings tab
2. Enter reCAPTCHA keys
3. Save settings

**Expected:**
- ✓ Settings saved
- ✓ CAPTCHA widget loads with your site key

---

## 📊 TEST 6: Dashboard Features

### Test 6.1: Real-Time Metrics

**Steps:**
1. Open dashboard
2. Trigger violations in another tab
3. Wait 30 seconds (auto-refresh)

**Expected:**
- ✓ Metrics update automatically
- ✓ Violation count increases
- ✓ Recent violations appear

### Test 6.2: Violation Filtering

**Steps:**
1. Go to Violations tab
2. Filter by:
   - Severity: High
   - Type: SQL Injection
   - Time: Last 1 hour

**Expected:**
- ✓ Results filtered correctly
- ✓ Only matching violations shown
- ✓ Filter counts update

### Test 6.3: Export Logs

**Steps:**
1. Click "Export CSV" button
2. Check downloaded file

**Expected:**
- ✓ CSV file downloads
- ✓ Contains all violation data
- ✓ Properly formatted

### Test 6.4: Settings Configuration

**Steps:**
1. Go to Settings tab
2. Change rate limits:
   - Messages per minute: 20
   - Enable/disable features
3. Save settings

**Expected:**
- ✓ Settings saved successfully
- ✓ New limits take effect immediately
- ✓ Confirmation message shown

---

## 🔄 TEST 7: Maintenance Functions

### Test 7.1: Manual Maintenance

**Steps:**
1. SSH into server
2. Run: `php script/cron_security.php`

**Expected:**
```
✓ Cleaned X old violations
✓ Reset X expired rate limits
✓ Expired X blacklist entries
✓ Cleared X old CAPTCHA challenges
```

### Test 7.2: Cron Job

**Steps:**
1. Check cron: `crontab -l`
2. Verify entry exists:
   ```
   0 * * * * php /home/azureuser/supa-board/script/cron_security.php
   ```

**Expected:**
- ✓ Cron job scheduled
- ✓ Runs hourly

---

## 🚀 TEST 8: Performance Testing

### Test 8.1: Response Time

**Steps:**
1. Open browser DevTools → Network tab
2. Send normal message
3. Check request timing

**Expected:**
- ✓ Security overhead < 50ms
- ✓ Total response time < 500ms
- ✓ No noticeable delay

### Test 8.2: Concurrent Users

**Steps:**
1. Use load testing tool (see `load_test.php`)
2. Simulate 50 concurrent users
3. Monitor dashboard

**Expected:**
- ✓ All legitimate requests succeed
- ✓ Rate limits applied correctly
- ✓ No false positives

---

## 🔍 TEST 9: Edge Cases

### Test 9.1: IPv6 Addresses

**Steps:**
1. Connect from IPv6 address
2. Send message

**Expected:**
- ✓ IPv6 tracked correctly
- ✓ Rate limiting works
- ✓ Blacklist works

### Test 9.2: Behind Proxy

**Steps:**
1. Connect through proxy/load balancer
2. Verify IP detection

**Expected:**
- ✓ Real IP detected (X-Forwarded-For)
- ✓ Rate limiting per real IP

### Test 9.3: Multiple Browser Tabs

**Steps:**
1. Open chat in 3 tabs
2. Send messages from each

**Expected:**
- ✓ Rate limit shared across tabs
- ✓ No duplicate violations

### Test 9.4: Session Expiry

**Steps:**
1. Trigger CAPTCHA requirement
2. Wait 24 hours
3. Try to send message

**Expected:**
- ✓ CAPTCHA requirement expired
- ✓ Normal operation resumed

---

## ✅ TEST 10: User Experience

### Test 10.1: Legitimate User Not Affected

**Steps:**
1. Normal user sends 5 messages over 10 minutes
2. Creates 2 conversations
3. Uploads 1 file

**Expected:**
- ✓ All actions succeed
- ✓ No CAPTCHA challenges
- ✓ No rate limit errors
- ✓ Smooth experience

### Test 10.2: Error Messages

**Steps:**
1. Trigger rate limit
2. Check error message

**Expected:**
- ✓ User-friendly message
- ✓ Clear explanation
- ✓ Retry timer shown
- ✓ No technical jargon

### Test 10.3: CAPTCHA UX

**Steps:**
1. Trigger CAPTCHA
2. Complete challenge

**Expected:**
- ✓ Modal overlay clear
- ✓ Instructions visible
- ✓ Easy to complete
- ✓ Seamless retry

---

## 📝 Testing Checklist Summary

Copy this to track your testing progress:

```
DATABASE & SETUP
[ ] Dashboard accessible
[ ] All tables exist
[ ] Settings configured

WAF PROTECTION
[ ] SQL injection blocked
[ ] XSS blocked
[ ] Path traversal blocked
[ ] Normal messages work

RATE LIMITING
[ ] Message rate limit works
[ ] Conversation rate limit works
[ ] Login rate limit works
[ ] Limits reset correctly

BLACKLIST
[ ] Manual blacklist works
[ ] Auto-blacklist triggers
[ ] Blacklist blocks access
[ ] Removal works

CAPTCHA
[ ] Triggers after violations
[ ] Modal displays correctly
[ ] Verification works
[ ] Keys configurable

DASHBOARD
[ ] Metrics display
[ ] Violations log
[ ] Filtering works
[ ] Export works
[ ] Settings save

MAINTENANCE
[ ] Manual run works
[ ] Cron scheduled
[ ] Cleanup functions work

PERFORMANCE
[ ] Response time acceptable
[ ] Handles concurrent users
[ ] No false positives

EDGE CASES
[ ] IPv6 support
[ ] Proxy detection
[ ] Multiple tabs
[ ] Session expiry

USER EXPERIENCE
[ ] Legitimate users unaffected
[ ] Error messages clear
[ ] CAPTCHA UX smooth
```

---

## 🐛 Troubleshooting

### Dashboard Not Loading
- Check: Logged in as admin?
- Check: `super_admin()` function working?
- Check: Browser console for errors

### Violations Not Appearing
- Check: Security middleware loaded in ajax.php?
- Check: Database tables exist?
- Check: Settings enabled?

### Rate Limits Not Working
- Check: `security-rate-limit-enabled` setting = true
- Check: Rate limit values configured
- Check: Time windows correct

### CAPTCHA Not Showing
- Check: reCAPTCHA keys configured
- Check: `security-captcha-enabled` = true
- Check: Violation threshold reached

---

## 📊 Expected Test Results

After completing all tests:

**Automated Tests:** 40+ passed
**Manual Tests:** All scenarios verified
**Performance:** < 50ms overhead
**False Positives:** 0
**Security Blocks:** 100% effective

---

## 🎯 Next Steps After Testing

1. ✅ Review test results
2. ✅ Fix any failed tests
3. ✅ Configure CAPTCHA keys (optional)
4. ✅ Adjust rate limits for your traffic
5. ✅ Set up monitoring alerts
6. ✅ Deploy to production
7. ✅ Monitor dashboard regularly

---

**Testing Complete? Your security system is production-ready!** 🎉

