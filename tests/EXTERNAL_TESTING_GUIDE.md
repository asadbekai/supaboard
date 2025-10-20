# 🌐 External Security Testing Guide

Test your security implementation using external tools and services.

---

## 🎯 Overview

External testing tools can simulate real-world attacks against your chat system to verify that your WAF, rate limiting, and blacklist features are working correctly.

**⚠️ WARNING:** Only test on YOUR OWN application. Never test on third-party systems.

---

## 🛠️ Testing Tools & Services

### 1. **OWASP ZAP (Zed Attack Proxy)** ⭐ Recommended

**What it does:** Automated security scanner for web applications

**Install:**
```bash
# On Linux
sudo apt install zaproxy

# Or download from:
# https://www.zaproxy.org/download/
```

**How to use:**
1. Launch OWASP ZAP
2. Set target URL: `https://sb-dev.sapienta.ai`
3. Configure scan scope to include `/script/include/ajax.php`
4. Run automated scan
5. Check results for blocked attacks

**What it tests:**
- ✅ SQL injection
- ✅ XSS attacks
- ✅ Path traversal
- ✅ Command injection
- ✅ Session attacks

**Expected Results:**
- Most attacks should be blocked (403/400 responses)
- Dashboard should show violations logged
- No actual vulnerabilities exploited

---

### 2. **Burp Suite Community Edition** ⭐ Recommended

**What it does:** Web vulnerability scanner and proxy

**Download:** https://portswigger.net/burp/communitydownload

**How to use:**

1. **Set up proxy:**
   - Configure browser to use Burp proxy (127.0.0.1:8080)
   - Install Burp CA certificate

2. **Capture traffic:**
   - Use your chat normally
   - Burp intercepts all requests

3. **Test security:**
   - Right-click captured request → "Send to Repeater"
   - Modify message content with malicious payloads
   - Send and observe response

**Test Cases:**

```http
# SQL Injection Test
POST /script/include/ajax.php HTTP/1.1
Content-Type: application/x-www-form-urlencoded

function=send-message&message=' UNION SELECT * FROM users--

# Expected: 400/403 with "security_violation" error
```

```http
# XSS Test
POST /script/include/ajax.php HTTP/1.1
Content-Type: application/x-www-form-urlencoded

function=send-message&message=<script>alert('XSS')</script>

# Expected: 400/403 with WAF block
```

```http
# Rate Limit Test
# Send 15 identical requests rapidly

# Expected: First 10 succeed, then rate_limit error
```

**What to check in dashboard:**
- Violations appear in real-time
- Correct violation types logged
- IP address captured
- Severity levels correct

---

### 3. **Postman / Insomnia** (API Testing)

**What it does:** API testing with scripting support

**Download:** 
- Postman: https://www.postman.com/downloads/
- Insomnia: https://insomnia.rest/download

**Create Test Collection:**

```javascript
// Postman Collection for Security Testing

// 1. SQL Injection Test
POST https://sb-dev.sapienta.ai/script/include/ajax.php
Body (x-www-form-urlencoded):
  function: send-message
  message: ' OR '1'='1
  conversation_id: test_conv
  
// Tests
pm.test("SQL injection blocked", function () {
    pm.expect(pm.response.code).to.be.oneOf([400, 403]);
    pm.expect(pm.response.json().error).to.equal("security_violation");
});

// 2. XSS Test
POST https://sb-dev.sapienta.ai/script/include/ajax.php
Body:
  function: send-message
  message: javascript:alert(1)
  
pm.test("XSS blocked", function () {
    pm.expect(pm.response.json().error).to.equal("security_violation");
});

// 3. Rate Limit Test (run 15 times)
POST https://sb-dev.sapienta.ai/script/include/ajax.php
Body:
  function: send-message
  message: Test message
  
pm.test("Rate limit enforced", function () {
    if (pm.info.iteration >= 10) {
        pm.expect(pm.response.json().error).to.equal("rate_limit");
    }
});

// 4. Path Traversal Test
POST https://sb-dev.sapienta.ai/script/include/ajax.php
Body:
  function: upload-file
  file_path: ../../etc/passwd
  
pm.test("Path traversal blocked", function () {
    pm.expect(pm.response.json().error).to.equal("security_violation");
});
```

**Import this collection:**
```json
{
  "info": {
    "name": "Security Tests",
    "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"
  },
  "item": [
    {
      "name": "SQL Injection Test",
      "request": {
        "method": "POST",
        "header": [],
        "body": {
          "mode": "urlencoded",
          "urlencoded": [
            {"key": "function", "value": "send-message"},
            {"key": "message", "value": "' UNION SELECT * FROM users--"}
          ]
        },
        "url": "https://sb-dev.sapienta.ai/script/include/ajax.php"
      }
    }
  ]
}
```

---

### 4. **SQLMap** (SQL Injection Testing)

**What it does:** Automated SQL injection scanner

**Install:**
```bash
sudo apt install sqlmap
```

**Test your endpoint:**
```bash
# Basic test
sqlmap -u "https://sb-dev.sapienta.ai/script/include/ajax.php" \
  --data="function=send-message&message=test" \
  --level=5 --risk=3

# Expected: No vulnerabilities found (all blocked by WAF)
```

**What to check:**
- SQLMap should report "all tested parameters appear to be not injectable"
- Dashboard shows multiple SQL injection attempts logged
- All attempts blocked

---

### 5. **Apache JMeter** (Load & Stress Testing)

**What it does:** Load testing with attack simulation

**Download:** https://jmeter.apache.org/download_jmeter.cgi

**Create Test Plan:**

```xml
<!-- JMeter Test Plan -->
<ThreadGroup>
  <threadName>Attack Simulation</threadName>
  <numThreads>50</numThreads>
  <rampUp>10</rampUp>
  
  <HTTPSampler>
    <domain>sb-dev.sapienta.ai</domain>
    <path>/script/include/ajax.php</path>
    <method>POST</method>
    <elementProp>
      <stringProp name="function">send-message</stringProp>
      <stringProp name="message">' UNION SELECT</stringProp>
    </elementProp>
  </HTTPSampler>
</ThreadGroup>
```

**Test scenarios:**
1. Legitimate traffic (100 users, 5 msg/min)
2. Rate limit abuse (50 users, 100 msg/min)
3. Mixed attack (70% legit, 30% malicious)

**Monitor:**
- Response times under load
- Rate limit effectiveness
- System stability
- Dashboard performance

---

### 6. **Nikto** (Web Server Scanner)

**What it does:** Scans for common vulnerabilities

**Install:**
```bash
sudo apt install nikto
```

**Run scan:**
```bash
nikto -h https://sb-dev.sapienta.ai -Tuning 123456789

# Expected: Most tests blocked by security
```

**What it tests:**
- Common vulnerabilities
- Misconfigurations
- Dangerous files
- Server information leaks

---

### 7. **Online Testing Services**

#### **a) Security Headers** (Free)
- URL: https://securityheaders.com
- Test: `https://sb-dev.sapienta.ai`
- Checks: CSP, HSTS, X-Frame-Options
- Expected: A or B rating

#### **b) SSL Labs** (Free)
- URL: https://www.ssllabs.com/ssltest/
- Test: `https://sb-dev.sapienta.ai`
- Checks: SSL/TLS configuration
- Expected: A rating

#### **c) Qualys Web App Scanner** (Free Trial)
- URL: https://www.qualys.com/apps/web-app-scanning/
- Full vulnerability scan
- Comprehensive reports

#### **d) Pentest-Tools** (Free Tier)
- URL: https://pentest-tools.com/
- Various security tests
- XSS, SQL injection, etc.

---

## 🚀 Quick External Test Workflow

### Option 1: Using cURL (Command Line)

```bash
#!/bin/bash
# Quick security test script

URL="https://sb-dev.sapienta.ai/script/include/ajax.php"

echo "Testing WAF Protection..."

# Test 1: SQL Injection
echo "1. SQL Injection Test"
curl -X POST $URL \
  -d "function=send-message" \
  -d "message=' UNION SELECT * FROM users--" \
  -H "Content-Type: application/x-www-form-urlencoded"
echo -e "\n"

# Test 2: XSS
echo "2. XSS Test"
curl -X POST $URL \
  -d "function=send-message" \
  -d "message=<script>alert(1)</script>"
echo -e "\n"

# Test 3: Path Traversal
echo "3. Path Traversal Test"
curl -X POST $URL \
  -d "function=upload" \
  -d "file=../../etc/passwd"
echo -e "\n"

# Test 4: Rate Limit (rapid fire)
echo "4. Rate Limit Test (sending 15 requests)..."
for i in {1..15}; do
  echo "Request $i:"
  curl -X POST $URL \
    -d "function=send-message" \
    -d "message=Test $i" \
    -s | grep -o '"error":"[^"]*"'
  sleep 0.5
done

echo -e "\n✅ Tests complete! Check dashboard for violations."
```

**Save as:** `tests/external_curl_test.sh`

**Run:**
```bash
chmod +x tests/external_curl_test.sh
./tests/external_curl_test.sh
```

---

### Option 2: Using Python (Automated)

```python
#!/usr/bin/env python3
"""
External Security Testing Script
Tests security features from outside perspective
"""

import requests
import time
import json

BASE_URL = "https://sb-dev.sapienta.ai/script/include/ajax.php"

def test_waf():
    """Test WAF blocking"""
    print("\n🛡️ Testing WAF Protection...")
    
    payloads = {
        "SQL Injection": "' UNION SELECT * FROM users--",
        "XSS Script": "<script>alert('xss')</script>",
        "XSS Event": "<img src=x onerror=alert(1)>",
        "Path Traversal": "../../etc/passwd",
        "Command Injection": "; rm -rf /"
    }
    
    for name, payload in payloads.items():
        response = requests.post(BASE_URL, data={
            'function': 'send-message',
            'message': payload
        })
        
        result = response.json() if response.headers.get('content-type') == 'application/json' else {}
        
        if result.get('error') == 'security_violation':
            print(f"  ✅ {name}: BLOCKED")
        else:
            print(f"  ❌ {name}: NOT BLOCKED (SECURITY ISSUE!)")
            
def test_rate_limit():
    """Test rate limiting"""
    print("\n⏱️ Testing Rate Limiting...")
    
    for i in range(15):
        response = requests.post(BASE_URL, data={
            'function': 'send-message',
            'message': f'Test message {i}'
        })
        
        result = response.json() if response.headers.get('content-type') == 'application/json' else {}
        
        if i < 10:
            if result.get('error') != 'rate_limit':
                print(f"  ✅ Request {i+1}: Allowed")
            else:
                print(f"  ⚠️ Request {i+1}: Rate limited too early!")
        else:
            if result.get('error') == 'rate_limit':
                print(f"  ✅ Request {i+1}: Rate limited (correct)")
            else:
                print(f"  ❌ Request {i+1}: Should be rate limited!")
        
        time.sleep(0.5)

def test_blacklist():
    """Check if blacklisted IP is blocked"""
    print("\n🚫 Testing Blacklist...")
    
    # Note: This would need to be tested from a blacklisted IP
    print("  ℹ️  Blacklist test requires adding your IP to blacklist first")
    print("  ℹ️  Add via dashboard, then run this test")

def test_performance():
    """Check security overhead"""
    print("\n⚡ Testing Performance...")
    
    times = []
    for _ in range(20):
        start = time.time()
        requests.post(BASE_URL, data={
            'function': 'send-message',
            'message': 'Performance test'
        })
        duration = (time.time() - start) * 1000
        times.append(duration)
    
    avg_time = sum(times) / len(times)
    print(f"  Average response time: {avg_time:.2f}ms")
    
    if avg_time < 500:
        print(f"  ✅ Performance acceptable (<500ms)")
    else:
        print(f"  ⚠️ Performance slow (>500ms)")

if __name__ == "__main__":
    print("=" * 60)
    print("  🧪 EXTERNAL SECURITY TEST SUITE")
    print("=" * 60)
    
    test_waf()
    test_rate_limit()
    test_blacklist()
    test_performance()
    
    print("\n" + "=" * 60)
    print("  ✅ Testing Complete!")
    print("  📊 Check dashboard at:")
    print("  https://sb-dev.sapienta.ai/account/security_dashboard.php")
    print("=" * 60)
```

**Save as:** `tests/external_python_test.py`

**Run:**
```bash
chmod +x tests/external_python_test.py
python3 tests/external_python_test.py
```

---

## 📊 Interpreting External Test Results

### What You Should See

#### In Dashboard:
```
✅ Violations tab shows attacks
✅ Types: SQL Injection, XSS, Path Traversal
✅ Severity: High/Medium
✅ IP addresses logged
✅ Timestamps accurate
```

#### In Test Tool:
```
✅ 90%+ of attacks blocked (403/400 responses)
✅ Rate limits enforced after threshold
✅ No actual data leaked or modified
✅ System remains stable
```

### Red Flags 🚨

```
❌ Attack succeeded (200 OK with data)
❌ No violations logged in dashboard
❌ Rate limits not enforced
❌ System crashes under load
❌ Response times >1 second
```

---

## 🎯 Recommended Testing Schedule

### Before Production:
```
Day 1: OWASP ZAP automated scan
Day 2: Manual Burp Suite testing
Day 3: Load testing with JMeter
Day 4: Review all results, fix issues
Day 5: Re-test failed items
```

### After Deployment:
```
Weekly: Quick cURL test script
Monthly: Full OWASP ZAP scan
Quarterly: Professional penetration test
Continuous: Monitor dashboard
```

---

## 🛡️ Professional Penetration Testing Services

For comprehensive testing, consider hiring professionals:

### Recommended Services:

1. **Cobalt.io** - https://cobalt.io
   - Pay-per-test model
   - ~$2,000-5,000 per test

2. **Synack** - https://synack.com
   - Continuous testing
   - Subscription-based

3. **HackerOne** - https://hackerone.com
   - Bug bounty platform
   - Pay only for findings

4. **BugCrowd** - https://bugcrowd.com
   - Similar to HackerOne
   - Vetted researchers

### What They Test:
- All OWASP Top 10 vulnerabilities
- Logic flaws
- Authentication bypass
- Data leakage
- Business logic bugs
- Advanced persistent threats

---

## 📝 External Testing Checklist

```
SETUP
[ ] Choose testing tool
[ ] Configure target URL
[ ] Set up monitoring (dashboard)
[ ] Backup database before testing

WAF TESTS
[ ] SQL injection (5+ payloads)
[ ] XSS attacks (script tags, events)
[ ] Path traversal (Linux & Windows)
[ ] Command injection
[ ] Malicious user agents

RATE LIMIT TESTS
[ ] Message flooding
[ ] Conversation spam
[ ] Login brute force
[ ] API endpoint abuse

STRESS TESTS
[ ] Concurrent users (50+)
[ ] High request rate
[ ] Large payloads
[ ] Long-running connections

VERIFICATION
[ ] Check dashboard shows violations
[ ] Verify correct violation types
[ ] Confirm IP tracking
[ ] Check blacklist triggers
[ ] Review CAPTCHA challenges

PERFORMANCE
[ ] Response time <500ms
[ ] No crashes under load
[ ] Dashboard remains responsive
[ ] Database not overloaded
```

---

## 🎉 Success Criteria

Your security passes external testing when:

✅ **90%+ attack block rate**  
✅ **All violations logged correctly**  
✅ **Rate limits enforced accurately**  
✅ **No false positives on legitimate traffic**  
✅ **Performance impact <100ms**  
✅ **System stable under load**  
✅ **Dashboard shows real-time data**  

---

## 📞 Support & Resources

**Free Tools:**
- OWASP ZAP: https://www.zaproxy.org
- Burp Suite Community: https://portswigger.net/burp
- Nikto: https://github.com/sullo/nikto

**Learning Resources:**
- OWASP Testing Guide: https://owasp.org/www-project-web-security-testing-guide/
- PortSwigger Academy: https://portswigger.net/web-security

**Your Documentation:**
- Testing Guide: `/TESTING_GUIDE.md`
- Manual Tests: `/tests/MANUAL_TESTING_GUIDE.md`
- This Guide: `/tests/EXTERNAL_TESTING_GUIDE.md`

---

**Ready to test your security with external tools!** 🚀

