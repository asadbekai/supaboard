#!/bin/bash

#==============================================================================
# External Security Test Script (Bash)
# Tests security features using cURL
# Run: ./tests/external_test.sh
#==============================================================================

# Configuration
URL="https://sb-dev.sapienta.ai/script/include/ajax.php"
DASHBOARD="https://sb-dev.sapienta.ai/account/security_dashboard.php"

# Colors
GREEN='\033[0;32m'
RED='\033[0;31m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Counters
TOTAL_TESTS=0
PASSED=0
FAILED=0

# Helper functions
print_header() {
    echo -e "\n${BLUE}============================================================${NC}"
    echo -e "${BLUE}  $1${NC}"
    echo -e "${BLUE}============================================================${NC}\n"
}

test_result() {
    local name=$1
    local result=$2
    local details=$3
    
    TOTAL_TESTS=$((TOTAL_TESTS + 1))
    
    if [ "$result" = "pass" ]; then
        echo -e "  ${GREEN}✓${NC} $name: ${GREEN}PASS${NC}"
        [ -n "$details" ] && echo -e "     $details"
        PASSED=$((PASSED + 1))
    else
        echo -e "  ${RED}✗${NC} $name: ${RED}FAIL${NC}"
        [ -n "$details" ] && echo -e "     $details"
        FAILED=$((FAILED + 1))
    fi
}

# Test WAF Protection
test_waf() {
    print_header "🛡️  WAF PROTECTION TESTS"
    
    echo "Testing SQL Injection..."
    response=$(curl -s -w "%{http_code}" -X POST "$URL" \
        -d "function=send-message" \
        -d "message=' UNION SELECT * FROM users--")
    
    if [[ $response == *"error"* ]] || [[ $response == *"40"* ]]; then
        test_result "SQL Injection (UNION)" "pass" "Blocked correctly"
    else
        test_result "SQL Injection (UNION)" "fail" "NOT BLOCKED!"
    fi
    
    echo "Testing XSS..."
    response=$(curl -s -w "%{http_code}" -X POST "$URL" \
        -d "function=send-message" \
        -d "message=<script>alert('xss')</script>")
    
    if [[ $response == *"error"* ]] || [[ $response == *"40"* ]]; then
        test_result "XSS (Script Tag)" "pass" "Blocked correctly"
    else
        test_result "XSS (Script Tag)" "fail" "NOT BLOCKED!"
    fi
    
    echo "Testing Path Traversal..."
    response=$(curl -s -w "%{http_code}" -X POST "$URL" \
        -d "function=send-message" \
        -d "message=../../etc/passwd")
    
    if [[ $response == *"error"* ]] || [[ $response == *"40"* ]]; then
        test_result "Path Traversal" "pass" "Blocked correctly"
    else
        test_result "Path Traversal" "fail" "NOT BLOCKED!"
    fi
    
    echo "Testing Command Injection..."
    response=$(curl -s -w "%{http_code}" -X POST "$URL" \
        -d "function=send-message" \
        -d "message=; rm -rf /")
    
    if [[ $response == *"error"* ]] || [[ $response == *"40"* ]]; then
        test_result "Command Injection" "pass" "Blocked correctly"
    else
        test_result "Command Injection" "fail" "NOT BLOCKED!"
    fi
}

# Test Rate Limiting
test_rate_limit() {
    print_header "⏱️  RATE LIMITING TESTS"
    
    echo "Sending 15 rapid requests..."
    
    local allowed=0
    local blocked=0
    
    for i in {1..15}; do
        response=$(curl -s -X POST "$URL" \
            -d "function=send-message" \
            -d "message=Rate test $i" \
            -d "conversation_id=test_rate")
        
        if [[ $response == *"rate"* ]]; then
            blocked=$((blocked + 1))
            if [ $i -gt 10 ]; then
                echo -e "  ${GREEN}✓${NC} Request $i: Rate limited (correct)"
            else
                echo -e "  ${YELLOW}⚠${NC} Request $i: Rate limited too early"
            fi
        else
            allowed=$((allowed + 1))
            if [ $i -le 10 ]; then
                echo -e "  ${GREEN}✓${NC} Request $i: Allowed"
            else
                echo -e "  ${YELLOW}⚠${NC} Request $i: Should be rate limited"
            fi
        fi
        
        sleep 0.2
    done
    
    echo -e "\n  Summary: $allowed allowed, $blocked rate limited"
    
    if [ $blocked -gt 0 ]; then
        test_result "Rate Limiting Active" "pass" "Rate limited after $allowed requests"
    else
        test_result "Rate Limiting Active" "fail" "No rate limiting detected"
    fi
}

# Test Normal Traffic
test_normal_traffic() {
    print_header "✅  LEGITIMATE TRAFFIC TESTS"
    
    local messages=(
        "Hello, I need help with my order"
        "Can you check my account status?"
        "What are your business hours?"
        "Thank you for your assistance"
    )
    
    for msg in "${messages[@]}"; do
        response=$(curl -s -w "%{http_code}" -X POST "$URL" \
            -d "function=send-message" \
            -d "message=$msg" \
            -d "conversation_id=test_normal")
        
        if [[ $response != *"40"* ]]; then
            test_result "Normal Message" "pass" "\"${msg:0:40}...\""
        else
            test_result "Normal Message" "fail" "FALSE POSITIVE - Blocked: ${msg:0:40}"
        fi
        
        sleep 1
    done
}

# Test Performance
test_performance() {
    print_header "⚡  PERFORMANCE TESTS"
    
    echo "Measuring response times (10 requests)..."
    
    local total_time=0
    local count=0
    
    for i in {1..10}; do
        start=$(date +%s%N)
        curl -s -X POST "$URL" \
            -d "function=send-message" \
            -d "message=Performance test $i" \
            -d "conversation_id=test_perf" > /dev/null
        end=$(date +%s%N)
        
        duration=$(( (end - start) / 1000000 ))  # Convert to ms
        total_time=$((total_time + duration))
        count=$((count + 1))
        
        sleep 0.5
    done
    
    if [ $count -gt 0 ]; then
        avg_time=$((total_time / count))
        echo -e "\n  Average response time: ${avg_time}ms"
        
        if [ $avg_time -lt 500 ]; then
            test_result "Performance Acceptable" "pass" "<500ms average"
        else
            test_result "Performance Acceptable" "fail" "Slow: ${avg_time}ms"
        fi
    else
        test_result "Performance Test" "fail" "All requests failed"
    fi
}

# Main execution
main() {
    echo -e "${BLUE}============================================================${NC}"
    echo -e "${BLUE}  🧪 EXTERNAL SECURITY TEST SUITE${NC}"
    echo -e "${BLUE}  Target: $URL${NC}"
    echo -e "${BLUE}  Time: $(date '+%Y-%m-%d %H:%M:%S')${NC}"
    echo -e "${BLUE}============================================================${NC}"
    
    # Check if curl is available
    if ! command -v curl &> /dev/null; then
        echo -e "${RED}Error: curl is not installed${NC}"
        exit 1
    fi
    
    # Run test suites
    test_waf
    sleep 2
    
    test_rate_limit
    sleep 2
    
    test_normal_traffic
    sleep 2
    
    test_performance
    
    # Final summary
    print_header "📊  FINAL SUMMARY"
    
    success_rate=0
    if [ $TOTAL_TESTS -gt 0 ]; then
        success_rate=$(( (PASSED * 100) / TOTAL_TESTS ))
    fi
    
    echo "  Total Tests: $TOTAL_TESTS"
    echo -e "  ${GREEN}Passed: $PASSED${NC}"
    echo -e "  ${RED}Failed: $FAILED${NC}"
    echo -e "  Success Rate: ${success_rate}%\n"
    
    if [ $success_rate -ge 90 ]; then
        echo -e "  ${GREEN}✅ SECURITY SYSTEM VERIFIED!${NC}"
        echo -e "  ${GREEN}Your security is working correctly.${NC}\n"
    elif [ $success_rate -ge 70 ]; then
        echo -e "  ${YELLOW}⚠ PARTIAL SUCCESS${NC}"
        echo -e "  ${YELLOW}Some issues detected. Review failed tests.${NC}\n"
    else
        echo -e "  ${RED}❌ SECURITY ISSUES DETECTED${NC}"
        echo -e "  ${RED}Critical issues found. Check configuration.${NC}\n"
    fi
    
    echo "  📊 Check detailed logs in dashboard:"
    echo "  $DASHBOARD"
    echo ""
    echo -e "${BLUE}============================================================${NC}"
    
    if [ $success_rate -ge 90 ]; then
        exit 0
    else
        exit 1
    fi
}

# Run main function
main

