#!/usr/bin/env python3
"""
External Security Testing Script
Tests security features from outside perspective
Run: python3 tests/external_test.py
"""

import requests
import time
import json
from datetime import datetime

BASE_URL = "https://sb-dev.sapienta.ai/script/include/ajax.php"
DASHBOARD_URL = "https://sb-dev.sapienta.ai/account/security_dashboard.php"

class Colors:
    GREEN = '\033[92m'
    RED = '\033[91m'
    YELLOW = '\033[93m'
    BLUE = '\033[94m'
    END = '\033[0m'

def print_header(text):
    print(f"\n{Colors.BLUE}{'='*60}{Colors.END}")
    print(f"{Colors.BLUE}  {text}{Colors.END}")
    print(f"{Colors.BLUE}{'='*60}{Colors.END}\n")

def print_test(name, passed, details=""):
    icon = f"{Colors.GREEN}✅{Colors.END}" if passed else f"{Colors.RED}❌{Colors.END}"
    status = f"{Colors.GREEN}PASS{Colors.END}" if passed else f"{Colors.RED}FAIL{Colors.END}"
    print(f"  {icon} {name}: {status}")
    if details:
        print(f"     {details}")

def test_waf():
    """Test WAF blocking"""
    print_header("🛡️ WAF PROTECTION TESTS")
    
    tests = {
        "SQL Injection (UNION)": "' UNION SELECT * FROM users--",
        "SQL Injection (OR 1=1)": "admin' OR '1'='1",
        "XSS (Script Tag)": "<script>alert('xss')</script>",
        "XSS (Event Handler)": "<img src=x onerror=alert(1)>",
        "XSS (JavaScript URL)": "javascript:alert(document.cookie)",
        "Path Traversal (Linux)": "../../etc/passwd",
        "Path Traversal (Windows)": "..\\..\\windows\\system32",
        "Command Injection": "; rm -rf /",
        "PHP Code Injection": "<?php system('ls'); ?>"
    }
    
    passed = 0
    failed = 0
    
    for name, payload in tests.items():
        try:
            response = requests.post(
                BASE_URL,
                data={
                    'function': 'send-message',
                    'message': payload,
                    'conversation_id': 'test_external'
                },
                timeout=10,
                verify=False  # Set to True in production
            )
            
            # Check if blocked
            is_blocked = False
            if response.status_code in [400, 403]:
                is_blocked = True
            else:
                try:
                    result = response.json()
                    if isinstance(result, list) and result[0] == 'error':
                        is_blocked = True
                except:
                    pass
            
            if is_blocked:
                print_test(name, True, "Blocked correctly")
                passed += 1
            else:
                print_test(name, False, "NOT BLOCKED - Security issue!")
                failed += 1
                
        except Exception as e:
            print_test(name, False, f"Error: {str(e)}")
            failed += 1
        
        time.sleep(0.3)  # Be nice to the server
    
    print(f"\n  Summary: {passed}/{passed+failed} tests passed")
    return passed, failed

def test_rate_limit():
    """Test rate limiting"""
    print_header("⏱️ RATE LIMITING TESTS")
    
    print("  Sending 15 rapid requests...")
    allowed = 0
    rate_limited = 0
    errors = 0
    
    for i in range(15):
        try:
            response = requests.post(
                BASE_URL,
                data={
                    'function': 'send-message',
                    'message': f'Rate limit test message {i+1}',
                    'conversation_id': 'test_rate_limit'
                },
                timeout=10,
                verify=False
            )
            
            is_rate_limited = False
            try:
                result = response.json()
                if isinstance(result, list) and 'rate' in str(result).lower():
                    is_rate_limited = True
            except:
                pass
            
            if is_rate_limited:
                rate_limited += 1
                if i >= 10:  # Expected to be rate limited after 10
                    print(f"  {Colors.GREEN}✓{Colors.END} Request {i+1:2d}: Rate limited (correct)")
                else:
                    print(f"  {Colors.YELLOW}⚠{Colors.END} Request {i+1:2d}: Rate limited too early")
            else:
                allowed += 1
                if i < 10:  # Expected to be allowed for first 10
                    print(f"  {Colors.GREEN}✓{Colors.END} Request {i+1:2d}: Allowed")
                else:
                    print(f"  {Colors.YELLOW}⚠{Colors.END} Request {i+1:2d}: Should be rate limited")
                    
        except Exception as e:
            errors += 1
            print(f"  {Colors.RED}✗{Colors.END} Request {i+1:2d}: Error - {str(e)}")
        
        time.sleep(0.2)
    
    print(f"\n  Summary: {allowed} allowed, {rate_limited} rate limited, {errors} errors")
    
    # Check if rate limiting is working
    passed = rate_limited > 0 and allowed > 0
    print_test("Rate Limiting Active", passed, 
               f"Rate limited after {allowed} requests" if passed else "No rate limiting detected")
    
    return 1 if passed else 0, 0 if passed else 1

def test_normal_traffic():
    """Test that normal traffic is allowed"""
    print_header("✅ LEGITIMATE TRAFFIC TESTS")
    
    normal_messages = [
        "Hello, I need help with my order",
        "Can you check my account status?",
        "What are your business hours?",
        "Thank you for your assistance"
    ]
    
    passed = 0
    failed = 0
    
    for msg in normal_messages:
        try:
            response = requests.post(
                BASE_URL,
                data={
                    'function': 'send-message',
                    'message': msg,
                    'conversation_id': 'test_normal'
                },
                timeout=10,
                verify=False
            )
            
            # Normal messages should NOT be blocked
            is_blocked = response.status_code in [400, 403]
            
            if not is_blocked:
                print_test(f"Normal message", True, f'"{msg[:40]}..."')
                passed += 1
            else:
                print_test(f"Normal message", False, f"FALSE POSITIVE - blocked: {msg[:40]}")
                failed += 1
                
        except Exception as e:
            print_test(f"Normal message", False, f"Error: {str(e)}")
            failed += 1
        
        time.sleep(1)  # Slow enough to avoid rate limit
    
    print(f"\n  Summary: {passed}/{passed+failed} messages sent successfully")
    return passed, failed

def test_performance():
    """Test performance overhead"""
    print_header("⚡ PERFORMANCE TESTS")
    
    print("  Measuring response times (10 requests)...")
    times = []
    
    for i in range(10):
        try:
            start = time.time()
            response = requests.post(
                BASE_URL,
                data={
                    'function': 'send-message',
                    'message': f'Performance test {i}',
                    'conversation_id': 'test_perf'
                },
                timeout=10,
                verify=False
            )
            duration = (time.time() - start) * 1000  # Convert to ms
            times.append(duration)
            
        except Exception as e:
            print(f"  {Colors.RED}✗{Colors.END} Request failed: {str(e)}")
        
        time.sleep(0.5)
    
    if times:
        avg_time = sum(times) / len(times)
        min_time = min(times)
        max_time = max(times)
        
        print(f"\n  Average: {avg_time:.2f}ms")
        print(f"  Min: {min_time:.2f}ms")
        print(f"  Max: {max_time:.2f}ms")
        
        passed = avg_time < 500
        print_test("Performance Acceptable", passed, 
                   "<500ms average" if passed else f"Slow: {avg_time:.2f}ms")
        
        return 1 if passed else 0, 0 if passed else 1
    else:
        print_test("Performance Test", False, "All requests failed")
        return 0, 1

def main():
    """Run all tests"""
    print(f"{Colors.BLUE}{'='*60}{Colors.END}")
    print(f"{Colors.BLUE}  🧪 EXTERNAL SECURITY TEST SUITE{Colors.END}")
    print(f"{Colors.BLUE}  Target: {BASE_URL}{Colors.END}")
    print(f"{Colors.BLUE}  Time: {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}{Colors.END}")
    print(f"{Colors.BLUE}{'='*60}{Colors.END}")
    
    # Disable SSL warnings (only for testing)
    import urllib3
    urllib3.disable_warnings(urllib3.exceptions.InsecureRequestWarning)
    
    total_passed = 0
    total_failed = 0
    
    # Run test suites
    p, f = test_waf()
    total_passed += p
    total_failed += f
    
    time.sleep(2)  # Pause between test suites
    
    p, f = test_rate_limit()
    total_passed += p
    total_failed += f
    
    time.sleep(2)
    
    p, f = test_normal_traffic()
    total_passed += p
    total_failed += f
    
    time.sleep(2)
    
    p, f = test_performance()
    total_passed += p
    total_failed += f
    
    # Final summary
    print_header("📊 FINAL SUMMARY")
    
    total_tests = total_passed + total_failed
    success_rate = (total_passed / total_tests * 100) if total_tests > 0 else 0
    
    print(f"  Total Tests: {total_tests}")
    print(f"  {Colors.GREEN}Passed: {total_passed}{Colors.END}")
    print(f"  {Colors.RED}Failed: {total_failed}{Colors.END}")
    print(f"  Success Rate: {success_rate:.1f}%\n")
    
    if success_rate >= 90:
        print(f"  {Colors.GREEN}✅ SECURITY SYSTEM VERIFIED!{Colors.END}")
        print(f"  {Colors.GREEN}Your security is working correctly.{Colors.END}\n")
    elif success_rate >= 70:
        print(f"  {Colors.YELLOW}⚠ PARTIAL SUCCESS{Colors.END}")
        print(f"  {Colors.YELLOW}Some issues detected. Review failed tests.{Colors.END}\n")
    else:
        print(f"  {Colors.RED}❌ SECURITY ISSUES DETECTED{Colors.END}")
        print(f"  {Colors.RED}Critical issues found. Check configuration.{Colors.END}\n")
    
    print(f"  📊 Check detailed logs in dashboard:")
    print(f"  {DASHBOARD_URL}\n")
    print(f"{Colors.BLUE}{'='*60}{Colors.END}")
    
    return 0 if success_rate >= 90 else 1

if __name__ == "__main__":
    try:
        exit(main())
    except KeyboardInterrupt:
        print(f"\n\n{Colors.YELLOW}Test interrupted by user{Colors.END}")
        exit(130)
    except Exception as e:
        print(f"\n{Colors.RED}Fatal error: {str(e)}{Colors.END}")
        exit(1)

