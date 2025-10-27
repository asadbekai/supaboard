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
 * Analyze user input to determine question type and technical complexity
 * 
 * @param string $user_message The user's question
 * @return array ['is_technical' => bool, 'complexity' => int, 'indicators' => array]
 */
function sb_analyze_user_question($user_message) {
    if (empty($user_message)) {
        return ['is_technical' => false, 'complexity' => 0, 'indicators' => []];
    }
    
    // Ensure user_message is a string - handle arrays or objects
    if (is_array($user_message)) {
        // If it's an array, try to extract the user prompt or convert to string
        if (isset($user_message['user_prompt'])) {
            $user_message = $user_message['user_prompt'];
        } else if (isset($user_message[0])) {
            $user_message = $user_message[0];
        } else {
            $user_message = json_encode($user_message);
        }
    } else if (is_object($user_message)) {
        $user_message = json_encode($user_message);
    } else if (!is_string($user_message)) {
        $user_message = (string) $user_message;
    }
    
    $message_lower = strtolower($user_message);
    $complexity = 0;
    $indicators = [];
    
    // Technical question indicators
    $technical_keywords = [
        // Machine/Equipment terms
        'engine', 'motor', 'piston', 'cylinder', 'valve', 'pump', 'turbine', 'gearbox', 'transmission',
        'compressor', 'hydraulic', 'pneumatic', 'bearing', 'shaft', 'rotor', 'stator', 'belt', 'pulley',
        
        // Maintenance/Operations
        'maintenance', 'repair', 'install', 'replace', 'assemble', 'disassemble', 'calibrate', 'adjust',
        'lubricate', 'torque', 'tension', 'alignment', 'clearance', 'tolerance',
        
        // Technical specifications
        'specification', 'manual', 'model', 'part number', 'serial', 'diagram', 'schematic', 'blueprint',
        'pressure', 'temperature', 'voltage', 'amperage', 'rpm', 'horsepower', 'capacity', 'flow rate',
        
        // Troubleshooting
        'problem', 'issue', 'error', 'fault', 'malfunction', 'not working', 'broken', 'damaged',
        'noise', 'vibration', 'leak', 'overheating', 'failure', 'diagnostic',
        
        // Construction/Components
        'construction', 'component', 'assembly', 'parts', 'structure', 'mechanism', 'system'
    ];
    
    // Check for technical keywords
    foreach ($technical_keywords as $keyword) {
        if (strpos($message_lower, $keyword) !== false) {
            $complexity += 15;
            $indicators[] = "keyword:{$keyword}";
        }
    }
    
    // Check for technical question patterns
    $technical_patterns = [
        '/how (to|do i|can i) (repair|fix|maintain|install|replace|adjust|calibrate)/' => 20,
        '/what (is|are) the (specification|dimension|measurement|tolerance|clearance)/' => 20,
        '/where (is|are) the (component|part|assembly|sensor|valve)/' => 15,
        '/(step|procedure|process|instruction) (for|to)/' => 15,
        '/part number|model number|serial number/' => 20,
        '/construction of|assembly of|structure of/' => 20,
        '/(middle|inner|internal|external) (part|component|section)/' => 15
    ];
    
    foreach ($technical_patterns as $pattern => $points) {
        if (preg_match($pattern, $message_lower)) {
            $complexity += $points;
            $indicators[] = "pattern:{$pattern}";
        }
    }
    
    // Check for measurements/technical units
    if (preg_match('/\d+\s*(mm|cm|inch|kg|lb|volt|amp|watt|rpm|hz|psi|bar|°c|°f|meter|liter)/i', $message_lower)) {
        $complexity += 15;
        $indicators[] = 'contains_measurements';
    }
    
    // Determine if technical based on complexity score
    $is_technical = $complexity >= 15; // Threshold: 15+ points = technical
    
    if (sb_is_debug() && $is_technical) {
        error_log("🔬 [USER INPUT ANALYSIS] Technical question detected!");
        error_log("🔬 [USER INPUT ANALYSIS] Complexity score: {$complexity}");
        error_log("🔬 [USER INPUT ANALYSIS] Indicators: " . json_encode($indicators));
    }
    
    return [
        'is_technical' => $is_technical,
        'complexity' => $complexity,
        'indicators' => $indicators
    ];
}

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
    // ✅ ANALYZE USER INPUT FIRST
    $question_analysis = sb_analyze_user_question($user_message);
    $is_technical_question = $question_analysis['is_technical'];
    $question_complexity = $question_analysis['complexity'];
    if (empty($message)) {
        return [false, 0, ['empty_response']];
    }
    
    $score = 100; // Start with perfect score
    $reasons = [];
    $message_lower = strtolower($message);
    $message_length = strlen($message);
    
    // Get configurable threshold (default: 40 - more lenient)
    $threshold = intval(sb_get_multi_setting('ai-quality-threshold', 'ai-quality-min-score', 40));
    $strict_mode = sb_get_multi_setting('ai-quality-threshold', 'ai-quality-strict-mode');
    
    if ($strict_mode) {
        $threshold = 70; // Stricter threshold in strict mode
    }
    
    // ✅ TECHNICAL QUESTIONS: Apply moderately stricter threshold (not too strict)
    // Technical questions require higher quality, more detailed answers
    if ($is_technical_question) {
        $threshold = max($threshold, 50); // Minimum 50 for technical questions (was 60, now more lenient)
        if (sb_is_debug()) {
            error_log("🔬 [TECHNICAL QUESTION] Applying stricter threshold: {$threshold} (complexity: {$question_complexity})");
        }
    }
    
    // ============================================================
    // NEGATIVE FACTORS (reduce score)
    // ============================================================
    
    // Factor 0: User explicitly requested human help but AI refused (CRITICAL: -90 points)
    // This is the WORST case - user wants human, AI says "I can't do that"
    $ai_refuses_human_request = [
        // Transfer/Forward/Connect refusals
        'i am not able to forward', 'i cannot forward', 'i can\'t forward',
        'i am not able to connect', 'i cannot connect you', 'i can\'t connect',
        'i am not able to transfer', 'i cannot transfer', 'i can\'t transfer',
        'not able to forward you', 'unable to forward you', 'unable to connect you',
        'unable to transfer you', 'not able to transfer you',
        
        // Capability/Ability refusals
        'i do not have the ability to forward', 'i do not have the capability to connect',
        'i do not have the capability to transfer', 'do not have the capability to transfer',
        'i do not have the ability to transfer', 'do not have the ability to transfer',
        'i do not have the ability to connect', 'do not have the ability to connect',
        'don\'t have the ability to transfer', 'don\'t have the capability to transfer',
        'don\'t have the ability to connect', 'don\'t have the capability to connect',
        
        // AI identity statements (refusing because "I'm just AI")
        'my capabilities are limited', 'i am just an ai', 'i\'m just a bot',
        'i am a virtual assistant and do not have', 'i\'m a virtual assistant and do not have',
        'i am an ai assistant', 'i\'m an ai assistant',
        'as an ai, i cannot', 'as an ai i cannot', 'as a virtual assistant',
        'as a chatbot', 'i am only a chatbot',
        
        // Direct connection refusals
        'cannot connect you with human', 'cannot connect you to human',
        'cannot connect you with agent', 'cannot connect you to agent',
        'cannot connect you with a human', 'cannot connect you to a human',
        'cannot forward you to', 'can\'t connect you with', 'can\'t connect you to',
        'cannot transfer you to', 'can\'t transfer you to',
        
        // Redirecting to other channels
        'please contact your service provider', 'contact your service provider',
        'please use your company\'s official support', 'use your company\'s official support',
        'please contact support directly', 'contact support directly',
        'please call the support team', 'please reach out to support',
        'you will need to contact', 'you\'ll need to contact',
        
        // Access/Permission limitations
        'i do not have access to', 'i don\'t have access to',
        'i do not have the permission', 'i don\'t have permission',
        'not authorized to', 'not permitted to',
        
        // Scope limitations
        'outside of my scope', 'beyond my capabilities', 'outside my capabilities',
        'that\'s beyond what i can', 'this is beyond what i can',
        'i\'m unable to assist with that', 'unable to assist with that request',
        'i cannot assist with that', 'i can\'t assist with that'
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
        // Direct "I don't know" statements
        'i don\'t know', 'i do not know', 'don\'t know', 'do not know',
        'i\'m not sure', 'i am not sure', 'not sure about',
        'i don\'t have that information', 'i do not have that information',
        'don\'t have that information', 'do not have that information',
        
        // Cannot help/assist
        'i can\'t help', 'i cannot help', 'unable to assist',
        'i can\'t help you with', 'i cannot help you with',
        'unable to help with', 'unable to help you',
        'i\'m unable to help', 'i am unable to help',
        
        // Don't have information
        'i don\'t have', 'i do not have', 'no information',
        'don\'t have information', 'do not have information',
        'no information available', 'information is not available',
        'not available in my', 'not in my knowledge',
        
        // Cannot provide
        'not included in', 'cannot provide', 'can\'t provide',
        'unable to provide', 'not able to provide',
        'i cannot provide that', 'i can\'t provide that',
        'cannot give you', 'can\'t give you',
        
        // Apologetic refusals
        'sorry, i don\'t', 'sorry, i cannot', 'unfortunately, i don\'t',
        'sorry, i can\'t', 'unfortunately, i cannot', 'unfortunately, i can\'t',
        'i apologize, but i don\'t', 'i apologize, but i cannot',
        'i\'m sorry, but i don\'t', 'i\'m sorry, but i cannot',
        
        // Lack of access/data
        'don\'t have access to', 'do not have access to',
        'no access to that', 'don\'t have that data',
        'that data is not', 'this information is not',
        
        // Out of scope
        'not within my knowledge', 'outside my knowledge',
        'not part of my training', 'wasn\'t trained on'
    ];
    
    foreach ($unknow_phrases as $phrase) {
        if (strpos($message_lower, $phrase) !== false) {
            $score -= 50;
            $reasons[] = 'contains_unknow_phrase';
            break;
        }
    }
    
    // Factor 1.5: AI cannot understand user's message (high weight: -51 points)
    // When AI says "your message isn't clear" or "I don't understand what you're asking"
    $cannot_understand_user = [
        // GENERAL PATTERNS - catch any variation
        'random or unclear', 'unclear or random',
        'random text', 'unclear text', 'unclear message',
        'random characters', 'unclear input',
        
        // Message appears/looks/seems unclear
        'appears to contain random', 'appears to contain unclear',
        'looks like random', 'seems like random',
        'appears unclear', 'looks unclear', 'seems unclear',
        
        // Contains random/unclear (any variation)
        'contains random', 'contains unclear',
        'message contains random', 'message contains unclear',
        'your message contains random', 'your message contains unclear',
        'message appears', 'message looks like', 'message seems',
        
        // Message clarity issues (general)
        'message isn\'t clear', 'message is not clear',
        'message is unclear', 'text is unclear',
        'not clear', 'isn\'t clear',
        
        // Understanding issues (general)
        'don\'t understand your message', 'do not understand your message',
        'can\'t understand your message', 'cannot understand your message',
        'not sure what you\'re asking', 'not sure what you are asking',
        'don\'t understand what you mean', 'do not understand what you mean',
        'unclear what you\'re asking', 'unclear what you are asking',
        
        // Clarification requests (any form)
        'please clarify', 'could you clarify',
        'can you clarify', 'please rephrase',
        'could you rephrase', 'can you rephrase',
        'provide a clear question', 'provide clear information',
        
        // Trouble understanding (general)
        'didn\'t quite understand', 'did not quite understand',
        'having trouble understanding', 'trouble understanding',
        
        // Input/question issues
        'input is unclear', 'input isn\'t clear',
        'question is unclear', 'question isn\'t clear',
        'request is unclear', 'request isn\'t clear',
        
        // Need more info (general indicators)
        'need more information', 'need more details',
        'need a clearer', 'need specific information'
    ];
    
    foreach ($cannot_understand_user as $phrase) {
        if (strpos($message_lower, $phrase) !== false) {
            $score -= 51;
            $reasons[] = 'cannot_understand_user_message';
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
    
    // Factor 8: Generic answer to technical question (MEDIUM-HIGH weight: -35 points)
    // If user asks technical question but AI gives generic/non-technical answer
    if ($is_technical_question && $message_length > 50) {
        $tech_term_count = 0;
        $generic_phrases_in_response = ['in general', 'typically', 'usually', 'generally speaking', 'it depends', 'varies', 'may vary'];
        
        // Count technical terms in response
        $response_technical_terms = [
            'specification', 'component', 'part', 'assembly', 'model', 'number',
            'measurement', 'dimension', 'tolerance', 'procedure', 'step', 'instruction'
        ];
        
        foreach ($response_technical_terms as $term) {
            if (stripos($message, $term) !== false) {
                $tech_term_count++;
            }
        }
        
        // Check if response is too generic
        $has_generic_phrases = false;
        foreach ($generic_phrases_in_response as $phrase) {
            if (strpos($message_lower, $phrase) !== false) {
                $has_generic_phrases = true;
                break;
            }
        }
        
        // Penalize if: technical question + (few technical terms OR generic phrases)
        if ($tech_term_count < 2 || $has_generic_phrases) {
            $score -= 35;
            $reasons[] = 'generic_answer_to_technical_question';
            if (sb_is_debug()) {
                error_log("⚠️ [TECHNICAL MISMATCH] User asked technical question but got generic answer (tech terms: {$tech_term_count})");
            }
        }
    }
    
    // Factor 9: AI disclaimers (medium weight: -30 points)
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
    $cannot_understand = in_array('cannot_understand_user_message', $reasons);
    $is_critical_failure = $is_no_info_response || $refuses_human || $cannot_understand;
    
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
    
    // Bonus 3: Contains specific technical information (add 15 points, +10 if technical question)
    // BUT NOT if it's a critical failure
    if (!$is_critical_failure && preg_match('/\d+\s*(mm|cm|inch|kg|lb|volt|amp|watt|rpm|hz|psi|bar|°c|°f|meter|liter)/i', $message)) {
        $bonus = $is_technical_question ? 25 : 15; // Higher reward for technical answers to technical questions
        $score += $bonus;
        $reasons[] = 'technical_specifics';
    }
    
    // Bonus 3b: Contains technical terminology (add 10 points, +10 if technical question)
    $technical_terms = [
        'specification', 'component', 'assembly', 'mechanism', 'procedure', 'tolerance',
        'clearance', 'alignment', 'calibration', 'maintenance', 'diagnostic', 'troubleshoot',
        'piston', 'cylinder', 'valve', 'bearing', 'shaft', 'rotor', 'gearbox', 'hydraulic'
    ];
    
    $tech_term_count = 0;
    foreach ($technical_terms as $term) {
        if (stripos($message, $term) !== false) {
            $tech_term_count++;
        }
    }
    
    if (!$is_critical_failure && $tech_term_count >= 2) {
        $bonus = $is_technical_question ? 20 : 10; // Higher reward for using technical vocabulary
        $score += $bonus;
        $reasons[] = 'technical_terminology';
    }
    
    // Bonus 3c: References specific model/part numbers (add 15 points)
    if (!$is_critical_failure && preg_match('/\b(model|part|serial|reference)\s*#?\s*[A-Z0-9\-]+/i', $message)) {
        $score += 15;
        $reasons[] = 'specific_model_reference';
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
