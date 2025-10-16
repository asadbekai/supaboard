<?php

/**
 * ==========================================================
 * FUZZY QUALITY CHECK
 * ==========================================================
 *
 * AI response quality validation using fuzzy logic
 * Intelligently detects low-quality or unhelpful AI responses
 *
 */

/**
 * Fuzzy logic to detect low-quality or unhelpful AI responses
 * 
 * @param string $message The AI's response message
 * @param string $user_message The original user question (optional)
 * @return array [is_valid, confidence_score, reasons]
 *   - is_valid: boolean, true if response quality is acceptable
 *   - confidence_score: int 0-100, quality score
 *   - reasons: array of strings, factors affecting the score
 */
function sb_ai_response_quality_check($message, $user_message = '') {
    if (empty($message)) {
        return [false, 0, ['empty_response']];
    }
    
    $score = 100; // Start with perfect score
    $reasons = [];
    $message_lower = strtolower($message);
    $message_length = strlen($message);
    
    // Get configurable threshold (default: 50)
    $threshold = intval(sb_get_multi_setting('ai-quality-threshold', 'ai-quality-min-score', 50));
    $strict_mode = sb_get_multi_setting('ai-quality-threshold', 'ai-quality-strict-mode');
    
    if ($strict_mode) {
        $threshold = 70; // Stricter threshold in strict mode
    }
    
    // ============================================================
    // NEGATIVE FACTORS (reduce score)
    // ============================================================
    
    // Factor 0: User explicitly requested human help but AI refused (CRITICAL: -90 points)
    // This is the WORST case - user wants human, AI says "I can't do that"
    $ai_refuses_human_request = [
        'i am not able to forward', 'i cannot forward', 'i can\'t forward',
        'i am not able to connect', 'i cannot connect you', 'i can\'t connect',
        'i am not able to transfer', 'i cannot transfer', 'i can\'t transfer',
        'not able to forward you', 'unable to forward you', 'unable to connect you',
        'i do not have the ability to forward', 'i do not have the capability to connect',
        'my capabilities are limited', 'i am just an ai', 'i\'m just a bot',
        'cannot connect you with human', 'cannot connect you to human',
        'cannot forward you to', 'can\'t connect you with'
    ];
    
    // Check if this is a response refusing to connect user to human
    foreach ($ai_refuses_human_request as $phrase) {
        if (strpos($message_lower, $phrase) !== false) {
            $score -= 90;
            $reasons[] = 'refuses_human_connection';
            break;
        }
    }
    
    // Factor 1: Exact "I don't know" phrases (highest weight: -50 points)
    $unknow_phrases = [
        'i don\'t know', 'i do not know', 'don\'t know', 'do not know',
        'i can\'t help', 'i cannot help', 'unable to assist',
        'i don\'t have', 'i do not have', 'no information',
        'not included in', 'cannot provide', 'can\'t provide',
        'sorry, i don\'t', 'sorry, i cannot', 'unfortunately, i don\'t',
        'sorry, i can\'t', 'i\'m not sure', 'i am not sure'
    ];
    
    foreach ($unknow_phrases as $phrase) {
        if (strpos($message_lower, $phrase) !== false) {
            $score -= 50;
            $reasons[] = 'contains_unknow_phrase';
            break;
        }
    }
    
    // Factor 2: Response too short (medium weight: -30 points)
    if ($message_length < 20) {
        $score -= 30;
        $reasons[] = 'too_short';
    }
    
    // Factor 3: Response is just a question back (medium weight: -25 points)
    if (substr(trim($message), -1) === '?' && $message_length < 100) {
        $question_words = ['what', 'why', 'how', 'when', 'where', 'which', 'who', 'can you', 'could you', 'would you'];
        foreach ($question_words as $word) {
            if (strpos($message_lower, $word) !== false) {
                $score -= 25;
                $reasons[] = 'only_question';
                break;
            }
        }
    }
    
    // Factor 4: Generic/vague responses (low-medium weight: -20 points)
    $generic_phrases = [
        'try again', 'be more specific', 'can you clarify',
        'i\'m not sure', 'i am not sure', 'that\'s unclear',
        'need more information', 'provide more details',
        'could you elaborate', 'what do you mean',
        'i didn\'t understand', 'i don\'t understand'
    ];
    
    foreach ($generic_phrases as $phrase) {
        if (strpos($message_lower, $phrase) !== false) {
            $score -= 20;
            $reasons[] = 'generic_response';
            break;
        }
    }
    
    // Factor 4b: "No information found" responses (VERY HIGH weight: -60 points)
    // These are polite non-answers - AI doesn't have the info but phrases it nicely
    // This should almost always trigger human takeover because user needs help
    $no_info_phrases = [
        'no information', 'no specific information', 'not found',
        'no references', 'no data', 'not available',
        'no results', 'nothing found', 'no match',
        'could not find', 'couldn\'t find', 'unable to find',
        'no documentation', 'not in the', 'not included',
        'no records', 'no mention', 'does not appear'
    ];
    
    foreach ($no_info_phrases as $phrase) {
        if (strpos($message_lower, $phrase) !== false) {
            $score -= 60;
            $reasons[] = 'no_information_found';
            break;
        }
    }
    
    // Factor 5: Apologetic without solution (low weight: -15 points)
    if (preg_match('/(sorry|apologize|unfortunately)/i', $message) && $message_length < 150) {
        $has_solution_words = preg_match('/(however|but|instead|alternatively|try|can help with|let me|here\'s|here is)/i', $message);
        if (!$has_solution_words) {
            $score -= 15;
            $reasons[] = 'apologetic_no_solution';
        }
    }
    
    // Factor 6: Repetition of user's question (medium weight: -25 points)
    if (!empty($user_message)) {
        $user_lower = strtolower($user_message);
        // If AI response contains large portion of user's question verbatim
        if ($message_length > 20 && strlen($user_message) > 10) {
            $overlap = similar_text($user_lower, $message_lower, $percent);
            if ($percent > 70) {
                $score -= 25;
                $reasons[] = 'repeats_question';
            }
        }
    }
    
    // Factor 7: Redirects to external resources without context (low weight: -15 points)
    $redirect_phrases = ['visit our website', 'check the manual', 'refer to documentation', 'contact support', 'see the documentation'];
    foreach ($redirect_phrases as $phrase) {
        if (strpos($message_lower, $phrase) !== false && $message_length < 100) {
            $score -= 15;
            $reasons[] = 'redirect_only';
            break;
        }
    }
    
    // Factor 8: AI disclaimers (medium weight: -30 points)
    $disclaimer_phrases = [
        'as an ai', 'as a language model', 'i\'m just an ai',
        'i\'m an artificial intelligence', 'as a chatbot',
        'i am an ai', 'i am a language model'
    ];
    
    foreach ($disclaimer_phrases as $phrase) {
        if (strpos($message_lower, $phrase) !== false && $message_length < 150) {
            $score -= 30;
            $reasons[] = 'ai_disclaimer_only';
            break;
        }
    }
    
    // ============================================================
    // POSITIVE FACTORS (increase score)
    // ============================================================
    
    // Check if this is a critical failure response - no bonuses should apply!
    $is_no_info_response = in_array('no_information_found', $reasons);
    $refuses_human = in_array('refuses_human_connection', $reasons);
    $is_critical_failure = $is_no_info_response || $refuses_human;
    
    // Bonus 1: Detailed response (add 10 points if >200 chars)
    // BUT NOT if it's a critical failure (detail doesn't help if you refuse to help or don't have info)
    if ($message_length > 200 && !$is_critical_failure) {
        $score += 10;
        $reasons[] = 'detailed_response';
    }
    
    // Bonus 2: Contains actionable info (add 15 points)
    // BUT NOT if it's a critical failure
    $actionable_words = ['step', 'first', 'then', 'next', 'follow', 'procedure', 'solution', 'fix', 'resolve', 'to do this', 'you can', 'you should'];
    if (!$is_critical_failure) {
        foreach ($actionable_words as $word) {
            if (stripos($message, $word) !== false) {
                $score += 15;
                $reasons[] = 'actionable_content';
                break;
            }
        }
    }
    
    // Bonus 3: Contains specific technical information (add 10 points)
    // BUT NOT if it's a critical failure
    if (!$is_critical_failure && preg_match('/\d+\s*(mm|cm|inch|kg|lb|volt|amp|watt|rpm|hz|psi|bar|°c|°f|meter|liter)/i', $message)) {
        $score += 10;
        $reasons[] = 'technical_specifics';
    }
    
    // Bonus 4: Offers alternatives or multiple options (add 10 points)
    // BUT NOT if it's a critical failure (offering alternatives when refusing to help is not helpful)
    if (!$is_critical_failure && preg_match('/(alternatively|another option|you can also|or you could|either|both)/i', $message)) {
        $score += 10;
        $reasons[] = 'offers_alternatives';
    }
    
    // ============================================================
    // FINALIZE SCORE
    // ============================================================
    
    // Normalize score to 0-100 range
    $score = max(0, min(100, $score));
    
    // Determine if response is valid based on threshold
    $is_valid = $score >= $threshold;
    
    // Debug logging
    if (sb_is_debug()) {
        error_log("🧠 [FUZZY LOGIC] ========== QUALITY CHECK DETAILS ==========");
        error_log("🧠 [FUZZY LOGIC] Response quality score: {$score}/100 (threshold: {$threshold})");
        error_log("🧠 [FUZZY LOGIC] Valid: " . ($is_valid ? 'YES ✅' : 'NO ❌'));
        error_log("🧠 [FUZZY LOGIC] Message length: {$message_length} characters");
        error_log("🧠 [FUZZY LOGIC] Factors evaluated: " . json_encode($reasons));
        error_log("🧠 [FUZZY LOGIC] Message preview: " . substr($message, 0, 150) . "...");
        error_log("🧠 [FUZZY LOGIC] ==========================================");
    }
    
    return [$is_valid, $score, $reasons];
}

/**
 * Legacy compatibility wrapper for sb_open_ai_is_valid()
 * This maintains backward compatibility while using the new fuzzy logic
 * 
 * @param string $message The AI response message
 * @return bool True if valid, false if invalid
 */
function sb_open_ai_is_valid_fuzzy($message) {
    list($is_valid, $score, $reasons) = sb_ai_response_quality_check($message);
    return $is_valid;
}

?>

