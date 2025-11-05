<?php

/*
 * ==========================================================
 * AI APP
 * ==========================================================
 *
 * Artificial Intelligence app. © 2017-2025 board.support. All rights reserved.
 *
 */

define('SB_DIALOGFLOW', '1.5.3');

// Load fuzzy logic quality checker
require_once(__DIR__ . '/fuzzy_quality_check.php');

/*
 * -----------------------------------------------------------
 * SYNC
 * -----------------------------------------------------------
 *
 */

if (isset($_GET['code']) && file_exists('../../include/functions.php')) {
    require('../../include/functions.php');
    sb_cloud_load();
    $info = sb_google_key();
    $query = '{ code: "' . $_GET['code'] . '", grant_type: "authorization_code", client_id: "' . $info[0] . '", client_secret: "' . $info[1] . '", redirect_uri: "' . SB_URL . '/apps/dialogflow/functions.php" }';
    $response = sb_curl('https://accounts.google.com/o/oauth2/token', $query, ['Content-Type: application/json', 'Content-Length: ' . strlen($query)]);
    die($response && isset($response['refresh_token']) ? '<script>document.location = "' . (sb_is_cloud() ? str_replace('/script', '', SB_URL) : SB_URL . '/admin.php') . '?setting=dialogflow&refresh_token=' . $response['refresh_token'] . '";</script>' : 'Error while trying to get Dialogflow token. Dialogflow code: ' . $_GET['code'] . '. Response: ' . json_encode($response));
}

/*
 * -----------------------------------------------------------
 * OBJECTS
 * -----------------------------------------------------------
 *
 * Dialogflow objects
 *
 */

class SBDialogflowEntity {
    public $data;

    function __construct($id, $values, $prompts = []) {
        $this->data = ['displayName' => $id, 'entities' => $values, 'kind' => 'KIND_MAP', 'enableFuzzyExtraction' => true];
    }

    public function __toString() {
        return $this->json();
    }

    function json() {
        return json_encode($this->data);
    }

    function data() {
        return $this->data;
    }
}

class SBDialogflowIntent {
    public $data;

    function __construct($name, $training_phrases, $bot_responses, $entities = [], $entities_values = [], $payload = false, $input_contexts = [], $output_contexts = [], $prompts = [], $id = false) {
        $training_phrases_api = [];
        $parameters = [];
        $parameters_checks = [];
        $messages = [];
        $json = json_decode(file_get_contents(SB_PATH . '/apps/dialogflow/data.json'), true);
        $entities = array_merge($entities, $json['entities']);
        $entities_values = array_merge($entities_values, $json['entities-values']);
        $project_id = false;
        if (is_string($bot_responses)) {
            $bot_responses = [$bot_responses];
        }
        if (is_string($training_phrases)) {
            $training_phrases = [$training_phrases];
        }
        for ($i = 0; $i < count($training_phrases); $i++) {
            $parts_temp = explode('@', $training_phrases[$i]);
            $parts = [];
            $parts_after = false;
            for ($j = 0; $j < count($parts_temp); $j++) {
                $part = ['text' => ($j == 0 ? '' : '@') . $parts_temp[$j]];
                for ($y = 0; $y < count($entities); $y++) {
                    $entity = is_string($entities[$y]) ? $entities[$y] : $entities[$y]['displayName'];
                    $entity_type = '@' . $entity;
                    $entity_name = str_replace('.', '-', $entity);
                    $entity_value = empty($entities_values[$entity]) ? $entity_type : $entities_values[$entity][array_rand($entities_values[$entity])];
                    if (strpos($part['text'], $entity_type) !== false) {
                        $mandatory = true;
                        if (strpos($part['text'], $entity_type . '*') !== false) {
                            $mandatory = false;
                            $part['text'] = str_replace($entity_type . '*', $entity_type, $part['text']);
                        }
                        $parts_after = explode($entity_type, $part['text']);
                        $part = ['text' => $entity_value, 'entityType' => $entity_type, 'alias' => $entity_name, 'userDefined' => true];
                        if (count($parts_after) > 1) {
                            $parts_after = ['text' => $parts_after[1]];
                        } else {
                            $parts_after = false;
                        }
                        if (!in_array($entity, $parameters_checks)) {
                            array_push($parameters, ['displayName' => $entity_name, 'value' => '$' . $entity, 'mandatory' => $mandatory, 'entityTypeDisplayName' => '@' . $entity, 'prompts' => sb_isset($prompts, $entity_name, [])]);
                            array_push($parameters_checks, $entity);
                        }
                        break;
                    }
                }
                array_push($parts, $part);
                if ($parts_after)
                    array_push($parts, $parts_after);
            }
            array_push($training_phrases_api, ['type' => 'EXAMPLE', 'parts' => $parts]);
        }
        for ($i = 0; $i < count($bot_responses); $i++) {
            array_push($messages, ['text' => ['text' => $bot_responses[$i]]]);
        }
        if (!empty($payload)) {
            $std = new stdClass;
            $std->payload = $payload;
            array_push($messages, $std);
        }
        if (!empty($input_contexts) && is_array($input_contexts)) {
            $project_id = sb_get_multi_setting('google', 'google-project-id');
            for ($i = 0; $i < count($input_contexts); $i++) {
                $input_contexts[$i] = 'projects/' . $project_id . '/agent/sessions/-/contexts/' . $input_contexts[$i];
            }
        }
        if (!empty($output_contexts) && is_array($output_contexts)) {
            $project_id = $project_id ? $project_id : sb_get_multi_setting('google', 'google-project-id');
            for ($i = 0; $i < count($output_contexts); $i++) {
                $is_array = is_array($output_contexts[$i]);
                $output_contexts[$i] = ['name' => 'projects/' . $project_id . '/agent/sessions/-/contexts/' . ($is_array ? $output_contexts[$i][0] : $output_contexts[$i]), 'lifespanCount' => ($is_array ? $output_contexts[$i][1] : 3)];
            }
        }
        $t = ['displayName' => $name, 'trainingPhrases' => $training_phrases_api, 'parameters' => $parameters, 'messages' => $messages, 'inputContextNames' => $input_contexts, 'outputContexts' => $output_contexts];
        if ($id) {
            $t['name'] = $id;
        }
        $this->data = $t;
    }

    public function __toString() {
        return $this->json();
    }

    function json() {
        return json_encode($this->data);
    }

    function data() {
        return $this->data;
    }
}

/*
 * -----------------------------------------------------------
 * DIALOGFLOW MESSAGE
 * -----------------------------------------------------------
 *
 * Send the user message to the bot and return the reply
 *
 */

$sb_recursion_dialogflow = [true, true, true, true, true];
function sb_dialogflow_message($conversation_id = false, $message = '', $token = -1, $language = false, $attachments = [], $event = '', $parameters = false, $project_id = false, $session_id = false, $audio = false) {
    error_log("🔧 DEBUG: sb_dialogflow_message() called");
    global $sb_recursion_dialogflow;
    if (sb_is_cloud()) {
        sb_cloud_membership_validation(true);
    }
    $smart_reply = $event == 'smart-reply';
    $user_id = $conversation_id && !$smart_reply && sb_is_agent() ? sb_db_get('SELECT user_id FROM sb_conversations WHERE id = ' . sb_db_escape($conversation_id, true))['user_id'] : sb_get_active_user_ID();
    if (!sb_cloud_membership_has_credits('google')) {
        return sb_error('no-credits', 'sb_dialogflow_message');
    }
    $cx = sb_get_multi_setting('google', 'dialogflow-edition', sb_get_setting('dialogflow-edition')) == 'cx'; // Deprecated: sb_get_setting('dialogflow-edition', 'es')
    $query = ['queryInput' => [], 'queryParams' => $cx ? ['parameters' => ['user_id' => $user_id, 'conversation_id' => $conversation_id]] : ['payload' => ['support_board' => ['conversation_id' => $conversation_id, 'user_id' => $user_id]]]];
    $bot_id = sb_get_bot_id();
    $human_takeover = sb_dialogflow_get_human_takeover_settings();
    $human_takeover = $human_takeover['active'] ? $human_takeover : false;
    $response_success = [];
    $multilingual = sb_get_setting('dialogflow-multilingual') || sb_get_multi_setting('google', 'google-multilingual'); // Deprecated: sb_get_setting('dialogflow-multilingual')
    $multilingual_translation = sb_get_setting('dialogflow-multilingual-translation') || sb_get_multi_setting('google', 'google-multilingual-translation'); // Deprecated: sb_get_setting('dialogflow-multilingual-translation')
    $user_language = $multilingual_translation ? sb_get_user_extra($user_id, 'language') : false;
    $unknow_language_message = false;
    $dialogflow_agent = false;
    $is_human_takeover = $conversation_id && !$smart_reply && !sb_dialogflow_is_human_takeover($conversation_id);
    $message_id = false;
    $translations = false;
    $payload = [];
    if ($human_takeover && $conversation_id && sb_dialogflow_is_human_takeover($conversation_id) && sb_isset($human_takeover, 'disable_chatbot')) {
        return false;
    }
    if ($event == 'translations') {
        unset($GLOBALS['SB_LANGUAGE']);
        $translations = sb_get_current_translations();
    }
    if ($parameters) {
        $query['queryParams'][$cx ? 'parameters' : 'payload'] = array_merge($query['queryParams'][$cx ? 'parameters' : 'payload'], $parameters);
    }
    if (empty($bot_id)) {
        return new SBValidationError('bot-id-not-found');
    }
    if (!$language || empty($language[0])) {
        $language = $multilingual ? ($user_language ? $user_language : sb_get_user_language($user_id)) : false;
        $language = $language ? [$language] : ['en'];
    } else {
        $language[0] = sb_dialogflow_language_code($language[0]);
        if (count($language) > 1 && $language[1] == 'language-detection') {
            $response_success['language_detection'] = $language[0];
        }
    }
    $query['queryInput']['languageCode'] = $language[0];

    // Retrive token
    if ($token == -1 || $token === false) {
        $token = sb_dialogflow_get_token();
        if (sb_is_error($token)) {
            return $token;
        }
    }

    // Attachments
    $attachments = sb_json_array($attachments);
    for ($i = 0; $i < count($attachments); $i++) {
        $message .= ' ' . $attachments[$i][1];
    }

    if (!empty($audio)) {

        // Audio
        if (pathinfo($audio, PATHINFO_EXTENSION) == 'ogg' && sb_get_multi_setting('open-ai', 'open-ai-speech-recognition')) {
            $message .= sb_open_ai_audio_to_text($audio);
            $audio = false;
        } else {
            $audio = strpos($audio, 'http') === 0 ? sb_get($audio) : file_get_contents($audio);
            if ($cx) {
                $query['queryInput']['audio'] = ['config' => ['SampleRateHertz' => 16000, 'audioEncoding' => 'AUDIO_ENCODING_OGG_OPUS', 'languageCode' => $language[0]], 'audio' => base64_encode($audio)];
            } else {
                $query['queryInput']['audioConfig'] = ['audioEncoding' => 'AUDIO_ENCODING_UNSPECIFIED', 'languageCode' => $language[0]];
                $query['inputAudio'] = base64_encode($audio);
            }
        }
    }
    if (empty($audio) && !empty($message)) {

        // Message
        $query['queryInput']['text'] = ['text' => $message, 'languageCode' => $language[0]];
    } else if (!empty($event)) {

        // Events
        $query['queryInput']['event'] = $cx ? ['event' => $event] : ['name' => $event, 'languageCode' => $language[0]];
    }

    // Department linking
    if (!$project_id && $conversation_id && !$smart_reply) {
        $departments = sb_get_setting('dialogflow-departments');
        if ($departments && is_array($departments)) {
            $department = sb_db_get('SELECT department FROM sb_conversations WHERE id = ' . sb_db_escape($conversation_id, true))['department'];
            for ($i = 0; $i < count($departments); $i++) {
                if ($departments[$i]['dialogflow-departments-id'] == $department) {
                    $project_id = $departments[$i]['dialogflow-departments-agent'];
                    break;
                }
            }
        }
    }

    // Dialogflow response
    $session_id = $session_id ? $session_id : ($user_id ? $user_id : 'sb');
    $response = sb_dialogflow_curl('/agent/sessions/' . $session_id . ':detectIntent', $query, false, 'POST', $token, $project_id);
    sb_cloud_membership_use_credits(($cx ? 'cx' : 'es') . (empty($audio) ? '' : '-audio'), 'google', strlen($audio));
    sb_webhooks('SBDialogflowMessage', ['response' => $response, 'message' => $message, 'conversation_id' => $conversation_id]);
    if (is_string($response)) {
        if (strpos($response, 'Error 404')) {
            return ['response' => ['error' => 'Error 404. Dialogflow Project ID or Agent Name not found.']];
        }
        $response = [];
    }
    if (sb_is_error($response)) {
        return $response;
    }
    if (isset($response['error']) && (sb_isset($response['error'], 'code') == 403 || in_array($response['error']['status'], ['PERMISSION_DENIED', 'UNAUTHENTICATED']))) {
        if ($sb_recursion_dialogflow[0]) {
            $sb_recursion_dialogflow[0] = false;
            $token = sb_dialogflow_get_token(false);
            return sb_dialogflow_message($conversation_id, $message, $token, $language, [], $event);
        } else {
            sb_error('dialogflow-access-token', 'sb_dialogflow_message', $response);
        }
    }
    if ($event == 'Welcome') {
        sb_dialogflow_set_active_context('welcome', [], 2, $token, $user_id, $language[0]);
    }
    if (isset($response['error'])) {
        return ['response' => $response];
    }
    $response_query = sb_isset($response, 'queryResult', []);
    $messages = sb_isset($response_query, 'fulfillmentMessages', sb_isset($response_query, 'responseMessages', []));
    $unknow_answer = sb_dialogflow_is_unknow($response);
    $results = [];
    $message_length = strlen($message);
    if (!$messages && isset($response_query['knowledgeAnswers'])) {
        $messages = sb_isset($response_query['knowledgeAnswers'], 'answers', []);
        for ($i = 0; $i < count($messages); $i++) {
            $messages[$i] = ['text' => ['text' => [$messages[$i]['answer']]]];
        }
    }
    if (isset($messages[0]) && isset($messages[0]['text']) && $messages[0]['text']['text'][0] == 'skip-intent') {
        $unknow_answer = true;
        $messages = [];
    }
    if (isset($response_query['webhookPayload'])) {
        array_push($messages, ['payload' => $response_query['webhookPayload']]);
    }

    // Parameters
    $parameters = isset($response_query['parameters']) && count($response_query['parameters']) ? $response_query['parameters'] : [];
    if (isset($response_query['outputContexts']) && count($response_query['outputContexts']) && isset($response_query['outputContexts'][0]['parameters'])) {
        for ($i = 0; $i < count($response_query['outputContexts']); $i++) {
            if (isset($response_query['outputContexts'][$i]['parameters'])) {
                $parameters = array_merge($response_query['outputContexts'][$i]['parameters'], $parameters);
            }
        }
    }

    // Google search, spelling correction
    if ($unknow_answer && !sb_is_agent()) {
        if ($message_length > 2) {
            if ($sb_recursion_dialogflow[1] && sb_get_multi_setting('open-ai', 'open-ai-spelling-correction-dialogflow') && empty(sb_get_shortcode($message))) {
                $spelling_correction = sb_open_ai_spelling_correction($message);
                $sb_recursion_dialogflow[1] = false;
                if ($spelling_correction != $message) {
                    return sb_dialogflow_message($conversation_id, $spelling_correction, $token, $language, $attachments, $event, $parameters);
                }
            }
            $google_search_settings = sb_get_setting('dialogflow-google-search');
            if ($google_search_settings) {
                $spelling_correction = $google_search_settings['dialogflow-google-search-spelling-active'];
                $continue = $google_search_settings['dialogflow-google-search-active'] && $message_length > 4 && !sb_get_multi_setting('open-ai', 'open-ai-active');
                if ($continue) {
                    $entities = sb_isset($google_search_settings, 'dialogflow-google-search-entities');
                    if (!empty($entities) && is_array($entities)) {
                        $continue = false;
                        $entities_response = sb_isset(sb_google_analyze_entities($message, $language[0], $token), 'entities', []);
                        for ($i = 0; $i < count($entities_response); $i++) {
                            if (in_array($entities_response[$i]['type'], $entities)) {
                                $continue = true;
                                break;
                            }
                        }
                    }
                }
                if ($continue || $spelling_correction) {
                    $google_search_response = sb_get('https://www.googleapis.com/customsearch/v1?key=' . $google_search_settings['dialogflow-google-search-key'] . '&cx=' . $google_search_settings['dialogflow-google-search-id'] . '&q=' . urlencode($message), true);
                    if ($sb_recursion_dialogflow[2] && $spelling_correction && isset($google_search_response['spelling'])) {
                        $sb_recursion_dialogflow[2] = false;
                        return sb_dialogflow_message($conversation_id, $google_search_response['spelling']['correctedQuery'], $token, $language, $attachments, $event, $parameters);
                    }
                    if ($continue) {
                        $google_search_response = sb_isset($google_search_response, 'items');
                        if ($google_search_response && count($google_search_response)) {
                            $google_search_response = $google_search_response[0];
                            $google_search_message = $google_search_response['snippet'];
                            $pos = strrpos($google_search_message, '. ');
                            if (!$pos && substr($google_search_message, -3) !== '...' && substr($google_search_message, -1) === '.') {
                                $pos = strlen($google_search_message);
                            }
                            if ($pos) {
                                $google_search_message = substr($google_search_message, 0, $pos);
                                $unknow_answer = false;
                                $messages = [['text' => ['text' => [$google_search_message]]]];
                                sb_dialogflow_set_active_context('google-search', ['link' => $google_search_response['link']], 2, $token, $user_id, $language[0]);
                            } else {
                                $google_search_message = false;
                            }
                        }
                    }
                }
            }
        }
    }
    if (!sb_is_agent() || $smart_reply) {
        $detected_language = false;
        $repeated_intent = false;

        // Language detection
        if ($sb_recursion_dialogflow[3] && (sb_get_multi_setting('dialogflow-language-detection', 'dialogflow-language-detection-active') || sb_get_multi_setting('google', 'google-language-detection')) && (($unknow_answer || !$user_language) && count(sb_db_get('SELECT id FROM sb_messages WHERE user_id = ' . $user_id . ' LIMIT 3', false)) < 3)) { // Deprecated: sb_get_multi_setting('dialogflow-language-detection', 'dialogflow-language-detection-active')
            $sb_recursion_dialogflow[3] = false;
            $detected_language = sb_google_language_detection($message, $token);
            if (!empty($detected_language) && ($detected_language != $language[0] || ($user_language && $detected_language != $user_language))) {
                $dialogflow_agent = sb_dialogflow_get_agent();
                sb_language_detection_db($user_id, $detected_language);
                $user_language = $detected_language;
                $payload['event'] = 'update-user';
                if ($detected_language != $language[0] && ($detected_language == sb_isset($dialogflow_agent, 'defaultLanguageCode') || in_array($detected_language, sb_isset($dialogflow_agent, 'supportedLanguageCodes', [])))) {
                    return sb_dialogflow_message($conversation_id, $message, $token, [$detected_language, 'language-detection'], $attachments, $event);
                } else if (!$multilingual_translation) {
                    $unknow_language_message = true;
                } else {
                    $event = 'translations';
                }
            }
        }

        // Repeated Intent
        if ($conversation_id && !$smart_reply && !$unknow_answer && sb_get_multi_setting('open-ai', 'open-ai-active') && empty($response_query['parameters']) && isset($messages[0]) && isset($messages[0]['text'])) {
            $last_message = sb_get_last_message($conversation_id, false, $bot_id);
            $repeated_intent = $last_message && sb_google_get_message_translation($last_message)['message'] == $messages[0]['text']['text'][0] && empty($response_query['parameters']);
        }

        if ($unknow_answer || $repeated_intent) {

            // Check if user is responding to AI or Human choice
            if ($conversation_id && $message_length > 4) {
                $last_bot_message = sb_get_last_message($conversation_id, false, $bot_id);
                if ($last_bot_message && strpos($last_bot_message['message'], 'sb-ai-or-human-choice') !== false) {
                    error_log("🤖💬 [CHOICE HANDLER] User responded to choice: '{$message}'");
                    
                    // Check which option user selected
                    if (stripos($message, 'sapienta ai') !== false || stripos($message, 'try sapienta') !== false) {
                        // User chose to try Sapienta AI (OpenAI)
                        error_log("✅ [CHOICE HANDLER] User selected: Sapienta AI (OpenAI)");
                        
                        // Retrieve the original user query (the message before the choice)
                        $messages_list = sb_db_get('SELECT message FROM sb_messages WHERE conversation_id = ' . sb_db_escape($conversation_id, true) . ' AND user_id != ' . $bot_id . ' ORDER BY id DESC LIMIT 2', false);
                        $original_query = count($messages_list) > 1 ? $messages_list[1]['message'] : $message;
                        
                        // Call OpenAI with the original query
                        $extra_openai = [];
                        if ($multilingual && !$multilingual_translation) {
                            $extra_openai['language'] = $user_language ? $user_language : sb_get_user_language($user_id);
                        }
                        $response_open_ai = sb_open_ai_message($original_query, false, false, $conversation_id, $extra_openai, false, $attachments);
                        if (!sb_is_error($response_open_ai) && $response_open_ai[0]) {
                            $messages = [['text' => ['text' => [$response_open_ai[1]]]]];
                            $response = ['dialogflow' => $response, 'openai' => $response_open_ai];
                            $unknow_answer = false;
                        }
                    } else if (stripos($message, 'real person') !== false || stripos($message, 'human') !== false) {
                        // User chose to talk to a real person
                        error_log("✅ [CHOICE HANDLER] User selected: Real Person");
                        
                        // Trigger human takeover
                        $human_takeover_settings = sb_dialogflow_get_human_takeover_settings();
                        $human_takeover_messages = sb_dialogflow_human_takeover($conversation_id);
                        $token_return = $token;
                        $messages_return = [];
                        for ($j = 0; $j < count($human_takeover_messages); $j++) {
                            array_push($messages_return, ['message' => sb_t($human_takeover_messages[$j]['message']), 'attachments' => [], 'payload' => false, 'id' => $human_takeover_messages[$j]['id']]);
                        }
                        return ['token' => $token_return, 'messages' => $messages_return, 'response' => $response];
                    }
                }
            }

            // Multilingual and translations
            if ($sb_recursion_dialogflow[4] && $multilingual_translation && !$repeated_intent) {
                $sb_recursion_dialogflow[4] = false;
                if (empty($GLOBALS['dialogflow_languages'])) {
                    $dialogflow_agent = $dialogflow_agent ? $dialogflow_agent : sb_dialogflow_get_agent();
                    $lang = sb_isset($dialogflow_agent, 'defaultLanguageCode', $language[0]);
                } else {
                    $lang = $GLOBALS['dialogflow_languages'][0];
                }
                $message_translated = sb_google_translate([$message], $lang, $token);
                if (!empty($message_translated[0])) {
                    return sb_dialogflow_message($conversation_id, $message_translated[0][0], $token, [$language[0], 'language-translation'], $attachments, $event);
                }
            }

            // Machinery Assistant (Priority 1)
            if ($message_length > 4 && sb_get_multi_setting('machinery-assistant', 'machinery-assistant-active')) {
                if ($conversation_id && !$smart_reply) {
                    $is_human_takeover = sb_dialogflow_is_human_takeover($conversation_id);
                }
                if (!$is_human_takeover || !$conversation_id) {
                    $extra = [];
                    if ($multilingual && !$multilingual_translation) {
                        $extra['language'] = $user_language ? $user_language : sb_get_user_language($user_id);
                    }
                    if ($smart_reply) {
                        $extra['smart_reply'] = true;
                    }
                    error_log("🔍 [DIALOGFLOW DEBUG] About to call machinery assistant");
                    error_log("🔍 [DIALOGFLOW DEBUG] Attachments at call site: " . json_encode($attachments));
                    error_log("🔍 [DIALOGFLOW DEBUG] Message: " . $message);
                    $response_machinery = sb_machinery_assistant_message($message, $conversation_id, $extra, $attachments);
                    if (!sb_is_error($response_machinery) && $response_machinery[0]) {
                        // Check if it's a special flag
                        if ($response_machinery[1] == 'sb-machinery-fallback') {
                            // Machinery API failed - show user choice between OpenAI or Human
                            error_log("⚠️ [DIALOGFLOW] Machinery fallback detected - showing choice");
                            $choice_result = sb_show_ai_or_human_choice($conversation_id);
                            return ['token' => $token, 'messages' => $choice_result[0], 'response' => $response];
                        } else if ($response_machinery[1] != 'sb-human-takeover') {
                            $unknow_answer = false;
                            $messages = [['text' => ['text' => [$response_machinery[1]]]]];
                            $response = ['dialogflow' => $response, 'machinery_assistant' => $response_machinery];
                        }
                    }
                }
            }
            
            // OpenAI (Priority 2)
            if ($unknow_answer && $message_length > 4 && sb_get_multi_setting('open-ai', 'open-ai-active')) {
                if ($conversation_id && !$smart_reply) {
                    $is_human_takeover = sb_dialogflow_is_human_takeover($conversation_id);
                }
                if (!$is_human_takeover || !$conversation_id) {
                    $extra = [];
                    if ($multilingual && !$multilingual_translation) {
                        $extra['language'] = $user_language ? $user_language : sb_get_user_language($user_id);
                    }
                    if ($smart_reply) {
                        $extra['smart_reply'] = true;
                    }
                    $response_open_ai = sb_open_ai_message($message, false, false, $conversation_id, $extra, false, $attachments);
                    if (!sb_is_error($response_open_ai) && $response_open_ai[0] && $response_open_ai[1] != 'sb-human-takeover') {
                        $unknow_answer = false;
                        $messages = [['text' => ['text' => [$response_open_ai[1]]]]];
                        $response = ['dialogflow' => $response, 'openai' => $response_open_ai];
                    }
                }
            }

            if ($unknow_answer && $unknow_language_message) {
                $language_detection_message = sb_get_multi_setting('google', 'google-language-detection-message', sb_get_multi_setting('dialogflow-language-detection', 'dialogflow-language-detection-message')); // Deprecated: sb_get_multi_setting('dialogflow-language-detection', 'dialogflow-language-detection-message')
                if (!empty($language_detection_message) && $conversation_id && $detected_language) {
                    $language_name = sb_google_get_language_name($detected_language);
                    $language_detection_message = str_replace('{language_name}', $language_name, sb_t($language_detection_message, $detected_language));
                    $message_id = sb_send_message($bot_id, $conversation_id, $language_detection_message)['id'];
                    return ['token' => $token, 'messages' => [['message' => $language_detection_message, 'attachments' => [], 'payload' => ['language_detection' => true], 'id' => $message_id]], 'response' => $response, 'language_detection_message' => $language_detection_message, 'message_id' => $message_id, 'user_language' => $user_language];
                }
            }
        }
    }

    $count = count($messages);
    $is_assistant = true;
    if (is_string($response)) {
        return ['response' => $response];
    }
    $response['outputAudio'] = '';
    for ($i = 0; $i < $count; $i++) {
        if (isset($messages[$i]['text']) && $messages[$i]['text']['text'][0]) {
            $is_assistant = false;
            break;
        }
    }
    for ($i = 0; $i < $count; $i++) {
        $bot_message = '';

        // Payload
        $payload = $i ? sb_isset($messages[$i], 'payload', []) : array_merge($payload, sb_isset($messages[$i], 'payload', []));
        if ($payload && $conversation_id && !$smart_reply) {
            if (isset($payload['redirect'])) {
                $payload['redirect'] = sb_dialogflow_merge_fields($payload['redirect'], $parameters, $language[0]);
            }
            if (isset($payload['archive-chat'])) {
                sb_update_conversation_status($conversation_id, 3);
                if (sb_get_multi_setting('close-message', 'close-active')) {
                    sb_close_message($conversation_id, $bot_id);
                }
                if (sb_get_multi_setting('close-message', 'close-transcript') && sb_isset(sb_get_active_user(), 'email')) {
                    $transcript = sb_transcript($conversation_id);
                    sb_email_create(sb_get_active_user_ID(), sb_get_user_name(), sb_isset(sb_get_active_user(), 'profile_image'), sb_get_multi_setting('transcript', 'transcript-message', ''), [[$transcript, $transcript]], true, $conversation_id);
                    $payload['force-message'] = true;
                }
            }
            if (isset($payload['update-user-details']) || isset($payload['update-user-language'])) {
                $payload_user_details = sb_isset($payload, 'update-user-details', []);
                $user = sb_get_user($user_id);
                if (!sb_is_agent($user)) {
                    if (isset($payload['update-user-language'])) {
                        $language_code = $payload['update-user-language'];
                        $language_codes = sb_get_json_resource('languages/language-codes.json');
                        $language_code = sb_get_language_code_by_name($language_code, $language_codes);
                        if (strlen($language_code) > 2) {
                            $language_code = sb_google_translate([$language_code], 'en', $token);
                            if (!empty($language_code[0])) {
                                foreach ($language_codes as $key => $value) {
                                    if ($language_code[0][0] == $value) {
                                        $language_code = $key;
                                        break;
                                    }
                                }
                            }
                        }
                        if (is_string($language_code) && strlen($language_code) == 2 && isset($language_codes[$language_code])) {
                            $payload_user_details['extra'] = ['language' => $language_code, 'browser_language' => ''];
                            $user_language = $language_code;
                            if ($multilingual) {
                                $dialogflow_agent = sb_dialogflow_get_agent();
                                if ($language_code == sb_isset($dialogflow_agent, 'defaultLanguageCode') || in_array($language_code, sb_isset($dialogflow_agent, 'supportedLanguageCodes', []))) {
                                    $response_success['language_detection'] = $language_code;
                                }
                            }
                        } else {
                            return false;
                        }
                    }
                    $payload['event'] = 'update-user';
                    $user['user_type'] = '';
                    sb_update_user($user_id, array_merge($user, $payload_user_details), sb_isset($payload_user_details, 'extra', []));
                }
            }
        }

        // Google Assistant
        if ($is_assistant) {
            if (isset($messages[$i]['platform']) && $messages[$i]['platform'] == 'ACTIONS_ON_GOOGLE') {
                if (isset($messages[$i]['simpleResponses']) && isset($messages[$i]['simpleResponses']['simpleResponses'])) {
                    $item = $messages[$i]['simpleResponses']['simpleResponses'];
                    if (isset($item[0]['textToSpeech'])) {
                        $bot_message = $item[0]['textToSpeech'];
                    } else if ($item[0]['displayText']) {
                        $bot_message = $item[0]['displayText'];
                    }
                }
            }
        } else if (isset($messages[$i]['text'])) {

            // Message
            $bot_message = $messages[$i]['text']['text'][0];
        }

        // Attachments
        $attachments = [];
        if ($payload) {
            if (isset($payload['attachments'])) {
                $attachments = $payload['attachments'];
                if (!$attachments && !is_array($attachments)) {
                    $attachments = [];
                }
            }
        }

        // WooCommerce
        if (defined('SB_WOOCOMMERCE')) {
            $woocommerce = sb_woocommerce_dialogflow_process_message($bot_message, $payload);
            $bot_message = $woocommerce[0];
            $payload = $woocommerce[1];
        }

        // Send message and human takeover
        if ($bot_message || $payload) {
            if ($conversation_id && !$smart_reply) {
                $is_human_takeover = sb_dialogflow_is_human_takeover($conversation_id);
                if ($human_takeover && $unknow_answer && strlen($message) > 3 && strpos($message, ' ') && !$is_human_takeover) {
                    // Pass the original user message to check if they explicitly requested human
                    $human_takeover_response = sb_chatbot_human_takeover($conversation_id, $human_takeover, $message);
                    if ($human_takeover_response[1]) {
                        $response_success['human_takeover'] = true;
                    }
                    $results = array_merge($results, $human_takeover_response[0]);
                } else {
                    $last_agent = sb_isset(sb_get_last_agent_in_conversation($conversation_id), 'id');
                    if ($is_human_takeover && (isset($payload['human-takeover']) || strpos($bot_message, 'sb-human-takeover'))) {
                        $bot_message = sb_isset($human_takeover, 'message_fallback');
                        $payload = false;
                    }
                    if (($bot_message || $payload) && (!$is_human_takeover || !empty($payload['force-message']) || ((!$last_agent || !sb_is_user_online($last_agent)) && !$unknow_answer))) {
                        if (!$bot_message && isset($payload['force-message']) && $i > 0 && isset($messages[$i - 1]['text'])) {
                            $bot_message = $messages[$i - 1]['text']['text'][0];
                        }
                        $bot_message = sb_dialogflow_merge_fields($bot_message, $parameters, $language[0]);
                        if ($multilingual_translation && $bot_message) {
                            $continue = isset($language[1]) && $language[1] == 'language-translation';
                            $user_language = $user_language ? $user_language : sb_get_user_language($user_id);
                            if (!$continue) {
                                $dialogflow_agent = $dialogflow_agent ? $dialogflow_agent : sb_dialogflow_get_agent();
                                $continue = $user_language != sb_isset($dialogflow_agent, 'defaultLanguageCode') && !in_array($user_language, sb_isset($dialogflow_agent, 'supportedLanguageCodes', []));
                            }
                            if ($continue) {
                                $message = sb_google_translate([$bot_message], $user_language, $token);
                                if (!empty($message[0])) {
                                    $bot_message = $message[0][0];
                                }
                            }
                        }
                        $bot_message = sb_open_ai_text_formatting($bot_message);
                        $message_id = sb_send_message($bot_id, $conversation_id, $bot_message, $attachments, -1, $payload)['id'];
                        array_push($results, ['message' => sb_open_ai_text_formatting($bot_message), 'attachments' => $attachments, 'payload' => $payload, 'id' => $message_id]);
                    }
                }
            } else {
                array_push($results, ['message' => sb_dialogflow_merge_fields($bot_message, $parameters, $language[0]), 'attachments' => $attachments, 'payload' => $payload]);
            }
        }
    }
    if (count($results)) {
        $response_success['token'] = $token;
        $response_success['messages'] = $results;
        $response_success['response'] = $response;
        $response_success['user_language'] = $user_language;
        $response_success['message_language'] = $language[0];
        $response_success['translations'] = $translations;
        return $response_success;
    }
    if (isset($response['error']) && sb_isset($response['error'], 'code') != 400) {
        $admin_emails = sb_db_get('SELECT email FROM sb_users WHERE user_type = "admin"', false);
        $admin_emails_string = '';
        for ($i = 0; $i < count($admin_emails); $i++) {
            $admin_emails_string .= $admin_emails[$i]['email'] . ',';
        }
        $text = 'Dialogflow Error | ' . SB_URL . '/admin.php';
        sb_email_send(substr($admin_emails_string, 0, -1), $text, $text . '<br><br>' . json_encode($response));
    }
    return ['response' => $response];
}

/*
 * -----------------------------------------------------------
 * INTENTS
 * -----------------------------------------------------------
 *
 * 1. Create an Intent
 * 2. Update an existing Intent
 * 3. Create multiple Intents
 * 4. Delete multiple Intents
 * 5. Return all Intents
 *
 */

function sb_dialogflow_create_intent($training_phrases, $bot_responses, $language = '', $conversation_id = false, $services = false) {
    global $sb_entity_types;
    $training_phrases_api = [];
    $cx = sb_get_multi_setting('google', 'dialogflow-edition', sb_get_setting('dialogflow-edition')) == 'cx'; // Deprecated: sb_get_setting('dialogflow-edition')
    $sb_entity_types = $cx ? ($sb_entity_types ? $sb_entity_types : sb_isset(sb_dialogflow_curl('/entityTypes', '', false, 'GET'), 'entityTypes', [])) : false;
    $parameters = [];

    // Training phrases and parameters
    if (is_string($bot_responses)) {
        $bot_responses = [['text' => ['text' => $bot_responses]]];
    }
    for ($i = 0; $i < count($training_phrases); $i++) {
        if (is_string($training_phrases[$i])) {
            $parts = ['text' => $training_phrases[$i]];
        } else {
            $parts = $training_phrases[$i]['parts'];
            for ($j = 0; $j < count($parts); $j++) {
                if (empty($parts[$j]['text'])) {
                    array_splice($parts, $j, 1);
                } else if ($cx && isset($parts[$j]['entityType'])) {
                    for ($y = 0; $y < count($sb_entity_types); $y++) {
                        if ($sb_entity_types[$y]['displayName'] == $parts[$j]['alias']) {
                            $id = 'parameter_id_' . $y;
                            $parts[$j]['parameterId'] = $id;
                            $new = true;
                            for ($k = 0; $k < count($parameters); $k++) {
                                if ($parameters[$k]['id'] == $id) {
                                    $new = false;
                                    break;
                                }
                            }
                            if ($new) {
                                array_push($parameters, ['id' => $id, 'entityType' => $sb_entity_types[$y]['name']]);
                            }
                            break;
                        }
                    }
                }
            }
        }
        array_push($training_phrases_api, ['type' => 'TYPE_UNSPECIFIED', 'parts' => $parts, 'repeatCount' => 1]);
    }

    // Intent name
    $name = sb_isset($training_phrases_api[0]['parts'], 'text');
    if (!$name) {
        $parts = $training_phrases_api[0]['parts'];
        for ($i = 0; $i < count($parts); $i++) {
            $name .= $parts[$i]['text'];
        }
    }

    // Create the Intent
    $query = ['displayName' => ucfirst(str_replace('-', ' ', sb_string_slug(strlen($name) > 100 ? substr($name, 0, 99) : $name))), 'priority' => 500000, 'webhookState' => 'WEBHOOK_STATE_UNSPECIFIED', 'trainingPhrases' => $training_phrases_api, 'messages' => $bot_responses];
    if ($parameters) {
        $query['parameters'] = $parameters;
    }
    $response = sb_dialogflow_curl('/agent/intents', $query, $language);
    if ($cx) {
        $flow_name = '00000000-0000-0000-0000-000000000000';
        if ($conversation_id) {
            $messages = sb_db_get('SELECT payload FROM sb_messages WHERE conversation_id = ' . sb_db_escape($conversation_id, true) . ' AND payload <> "" ORDER BY id DESC');
            for ($i = 0; $i < count($messages); $i++) {
                $payload = json_decode($messages['payload'], true);
                if (isset($payload['queryResult']) && isset($payload['queryResult']['currentPage'])) {
                    $flow_name = $payload['queryResult']['currentPage'];
                    $flow_name = substr($flow_name, strpos($flow_name, '/flows/') + 7);
                    if (strpos($flow_name, '/'))
                        $flow_name = substr($flow_name, 0, strpos($flow_name, '/'));
                    break;
                }
            }
        }
        $flow = sb_dialogflow_curl('/flows/' . $flow_name, '', $language, 'GET');
        array_push($flow['transitionRoutes'], ['intent' => $response['name'], 'triggerFulfillment' => ['messages' => $bot_responses]]);
        $response = sb_dialogflow_curl('/flows/' . $flow_name . '?updateMask=transitionRoutes', $flow, $language, 'PATCH');
    }
    $response['response_open_ai'] = $services != 'dialogflow' && sb_chatbot_active(false, true) ? sb_open_ai_qea_training([[$training_phrases[0], $bot_responses[0]['text']['text']]], $language) : true;
    if (isset($response['displayName']) && $response['response_open_ai']) {
        return true;
    }
    return $response;
}

function sb_dialogflow_update_intent($intent, $training_phrases, $language = '', $services = false) {
    $intent_name = is_string($intent) ? $intent : $intent['name'];
    $pos = strpos($intent_name, '/intents/');
    $intent_name = $pos ? substr($intent_name, $pos + 9) : $intent_name;
    if (is_string($intent)) {
        $intent = sb_dialogflow_get_intents($intent_name, $language);
    }
    if (!isset($intent['trainingPhrases'])) {
        $intent['trainingPhrases'] = [];
    }
    for ($i = 0; $i < count($training_phrases); $i++) {
        array_push($intent['trainingPhrases'], ['type' => 'TYPE_UNSPECIFIED', 'parts' => ['text' => $training_phrases[$i]], 'repeatCount' => 1]);
    }
    $response = sb_dialogflow_curl('/agent/intents/' . $intent_name . '?updateMask=trainingPhrases', $intent, $language, 'PATCH');
    if ($services != 'dialogflow' && sb_chatbot_active(false, true)) {
        $response['response_open_ai'] = sb_open_ai_qea_training([[$training_phrases[0], $services]], $language);
    }
    return isset($response['name']) ? true : $response;
}

function sb_dialogflow_batch_intents($intents, $language = '') {
    if (sb_get_multi_setting('google', 'dialogflow-edition', sb_get_setting('dialogflow-edition')) == 'cx') { // Deprecated: sb_get_setting('dialogflow-edition', 'es')
        $response = [];
        for ($i = 0; $i < count($intents); $i++) {
            array_push($response, sb_dialogflow_create_intent($intents[$i]->data['trainingPhrases'], $intents[$i]->data['messages'], $language));
        }
        return $response;
    } else {
        $intents_array = [];
        for ($i = 0; $i < count($intents); $i++) {
            array_push($intents_array, $intents[$i]->data());
        }
        $query = ['intentBatchInline' => ['intents' => $intents_array], 'intentView' => 'INTENT_VIEW_UNSPECIFIED'];
        if (!empty($language))
            $query['languageCode'] = $language;
        return sb_dialogflow_curl('/agent/intents:batchUpdate', $query);
    }
}

function sb_dialogflow_batch_intents_delete($intents) {
    return sb_dialogflow_curl('/agent/intents:batchDelete', ['intents' => $intents]);
}

function sb_dialogflow_get_intents($intent_name = false, $language = '') {
    $next_page_token = true;
    $paginatad_items = [];
    $intents = [];
    while ($next_page_token) {
        $items = sb_dialogflow_curl($intent_name ? ('/agent/intents/' . $intent_name . '?intentView=INTENT_VIEW_FULL') : ('/agent/intents?pageSize=1000&intentView=INTENT_VIEW_FULL' . ($next_page_token !== true && $next_page_token !== false ? ('&pageToken=' . $next_page_token) : '')), '', $language, 'GET');
        if ($intent_name)
            return $items;
        $next_page_token = sb_isset($items, 'nextPageToken');
        if (sb_is_error($next_page_token))
            die($next_page_token);
        array_push($paginatad_items, sb_isset($items, 'intents'));
    }
    for ($i = 0; $i < count($paginatad_items); $i++) {
        $items = $paginatad_items[$i];
        if ($items) {
            for ($j = 0; $j < count($items); $j++) {
                if (!empty($items[$j]))
                    array_push($intents, $items[$j]);
            }
        }
    }
    return $intents;
}

/*
 * -----------------------------------------------------------
 * ENTITIES
 * -----------------------------------------------------------
 *
 * Create, get, update, delete a Dialogflow entities
 *
 */

function sb_dialogflow_create_entity($entity_name, $values, $language = '') {
    $response = sb_dialogflow_curl('/agent/entityTypes', is_a($values, 'SBDialogflowEntity') ? $values->data() : (new SBDialogflowEntity($entity_name, $values))->data(), $language);
    if (isset($response['displayName'])) {
        return true;
    } else if (isset($response['error']) && sb_isset($response['error'], 'status') == 'FAILED_PRECONDITION') {
        return new SBValidationError('duplicate-dialogflow-entity');
    }
    return $response;
}

function sb_dialogflow_update_entity($entity_id, $values, $entity_name = false, $language = '') {
    $response = sb_dialogflow_curl('/agent/entityTypes/' . $entity_id, is_a($values, 'SBDialogflowEntity') ? $values->data() : (new SBDialogflowEntity($entity_name, $values))->data(), $language, 'PATCH');
    if (isset($response['displayName'])) {
        return true;
    }
    return $response;
}

function sb_dialogflow_get_entity($entity_id = 'all', $language = '') {
    $entities = sb_dialogflow_curl('/agent/entityTypes', '', $language, 'GET');
    if (isset($entities['entityTypes'])) {
        $entities = $entities['entityTypes'];
        if ($entity_id == 'all') {
            return $entities;
        }
        for ($i = 0; $i < count($entities); $i++) {
            if ($entities[$i]['displayName'] == $entity_id) {
                return $entities[$i];
            }
        }
        return new SBValidationError('entity-not-found');
    } else
        return $entities;
}

/*
 * -----------------------------------------------------------
 * MISCELLANEOUS
 * -----------------------------------------------------------
 *
 * 1. Get a fresh Dialogflow access token
 * 2. Convert the Dialogflow merge fields to the final values
 * 3. Activate a context in the active conversation
 * 4. Return the details of a Dialogflow agent
 * 5. Chinese language sanatization
 * 6. Dialogflow curl
 * 7. Human takeover
 * 8. Check if human takeover is active
 * 9. Return the Dialogflow human takeover settings
 * 10. Execute payloads
 * 11. Add Intents to saved replies
 * 12. Check if unknow answer
 * 13. PDF to text
 * 14. JSON to text
 * 15. CSV to text
 * 16. Support Board database embedding
 * 17. Check if manual or automatic sync mode
 * 18. Data scraping
 * 19. Sitemap generation
 * 20. Check if a string terminates with a dot or similar character
 *
 */

function sb_dialogflow_get_token($token = true) {
    if ($token === true) {
        global $dialogflow_token;
        if (!empty($dialogflow_token)) {
            return $dialogflow_token;
        }
        $dialogflow_token = sb_get_external_setting('dialogflow_token');
        if ($dialogflow_token && time() < $dialogflow_token[1]) {
            $dialogflow_token = $dialogflow_token[0];
            return $dialogflow_token;
        }
    } else if ($token === false) {
        $token = sb_get_multi_setting('google', 'google-refresh-token');
    }
    if (empty($token)) {
        return sb_error('google-refresh-token-not-found', 'sb_open_ai_message', 'Click the synchronize button to get the refresh token.');
    }
    $info = sb_google_key();
    $query = '{ refresh_token: "' . $token . '", grant_type: "refresh_token", client_id: "' . $info[0] . '", client_secret: "' . $info[1] . '" }';
    $response = sb_curl('https://accounts.google.com/o/oauth2/token', $query, ['Content-Type: application/json', 'Content-Length: ' . strlen($query)]);
    $token = sb_isset($response, 'access_token');
    if ($token) {
        sb_save_external_setting('dialogflow_token', [$token, time() + $response['expires_in']]);
        $dialogflow_token = $token;
        return $token;
    }
    return json_encode($response);
}

function sb_dialogflow_merge_fields($message, $parameters, $language = '') {
    if (defined('SB_WOOCOMMERCE')) {
        $message = sb_woocommerce_merge_fields($message, $parameters, $language);
    }
    return $message;
}

function sb_dialogflow_set_active_context($context_name, $parameters = [], $life_span = 5, $token = false, $user_id = false, $language = false) {
    if (!sb_get_multi_setting('google', 'dialogflow-active')) {
        return false;
    }
    $language = $language === false ? (sb_get_multi_setting('google', 'google-multilingual') ? sb_get_user_language($user_id) : '') : $language;
    $session_id = $user_id === false ? sb_isset(sb_get_active_user(), 'id', 'sb') : $user_id;
    $parameters = empty($parameters) ? '' : ', "parameters": ' . (is_string($parameters) ? $parameters : json_encode($parameters));
    $query = '{ "queryInput": { "text": { "languageCode": "' . (empty($language) ? 'en' : $language) . '", "text": "sb-trigger-context" }}, "queryParams": { "contexts": [{ "name": "projects/' . sb_get_multi_setting('google', 'google-project-id') . '/agent/sessions/' . $session_id . '/contexts/' . $context_name . '", "lifespanCount": ' . $life_span . $parameters . ' }] }}';
    return sb_dialogflow_curl('/agent/sessions/' . $session_id . ':detectIntent', $query, false, 'POST', $token);
}

function sb_dialogflow_get_agent() {
    return sb_dialogflow_curl('/agent', '', '', 'GET');
}

function sb_dialogflow_language_code($language) {
    return $language == 'zh' ? 'zh-cn' : ($language == 'zt' ? 'zh-tw' : $language);
}

function sb_dialogflow_curl($url_part, $query = '', $language = false, $type = 'POST', $token = false, $project_id = false) {

    // Project ID
    if (!$project_id) {
        $project_id = sb_get_multi_setting('google', 'google-project-id');
        if (empty($project_id)) {
            return sb_error('project-id-not-found', 'sb_dialogflow_curl');
        }
    }

    // Retrive token
    $token = empty($token) || $token == -1 ? sb_dialogflow_get_token() : $token;
    if (sb_is_error($token)) {
        return sb_error('token-error', 'sb_dialogflow_curl');
    }

    // Language
    if (!empty($language)) {
        $language = (strpos($url_part, '?') ? '&' : '?') . 'languageCode=' . $language;
    }

    // Query
    if (!is_string($query)) {
        $query = json_encode($query);
    }

    // Edition and version
    $edition = sb_get_multi_setting('google', 'dialogflow-edition', sb_get_setting('dialogflow-edition', 'es')); // Deprecated: sb_get_setting('dialogflow-edition', 'es')
    $version = 'v2beta1/projects/';
    $cx = $edition == 'cx';
    if ($cx) {
        $version = 'v3beta1/';
        $url_part = str_replace('/agent/', '/', $url_part);
    }

    // Location
    $location = sb_get_multi_setting('google', 'dialogflow-location', sb_get_setting('dialogflow-location', '')); // Deprecated: sb_get_setting('dialogflow-location', '')
    $location_session = $location && !$cx ? '/locations/' . substr($location, 0, -1) : '';

    // Send
    $url = 'https://' . $location . 'dialogflow.googleapis.com/' . $version . $project_id . $location_session . $url_part . $language;
    $response = sb_curl($url, $query, ['Content-Type: application/json', 'Authorization: Bearer ' . $token, 'Content-Length: ' . strlen($query)], $type);
    return $type == 'GET' ? json_decode($response, true) : $response;
}

function sb_dialogflow_human_takeover($conversation_id, $auto_messages = false) {
    $human_takeover = sb_dialogflow_get_human_takeover_settings();
    $conversation_id = sb_db_escape($conversation_id, true);
    $bot_id = sb_get_bot_id();
    $data = sb_db_get('SELECT A.id AS `user_id`, A.email, A.first_name, A.last_name, A.profile_image, B.agent_id, B.department, B.status_code FROM sb_users A, sb_conversations B WHERE A.id = B.user_id AND B.id = ' . $conversation_id);
    $user_id = $data['user_id'];
    $messages = sb_db_get('SELECT A.user_id, A.message, A.attachments, A.creation_time, B.first_name, B.last_name, B.profile_image, B.user_type FROM sb_messages A, sb_users B WHERE A.conversation_id = ' . $conversation_id . ' AND A.user_id = B.id AND A.message <> "' . $human_takeover['confirm'] . '" AND A.message NOT LIKE "%sb-human-takeover%" AND A.payload NOT LIKE "%human-takeover%" ORDER BY A.id ASC', false);
    $count = count($messages);
    $last_message = $messages[$count - 1]['message'];
    $response = [];
    sb_send_message($bot_id, $conversation_id, '', [], 2, ['human-takeover' => true]);
    $GLOBALS['human-takeover-' . $conversation_id] = true;

    // Human takeover message and status code
    $message = $human_takeover['message_confirmation'];
    if (!empty($message)) {
        $message_id = sb_send_message($bot_id, $conversation_id, $message, [], 2, ['human-takeover-message-confirmation' => true, 'preview' => $last_message])['id'];
        array_push($response, ['message' => $message, 'id' => $message_id]);
    }

    // Auto messages
    if ($auto_messages) {
        $auto_messages = ['offline', 'follow_up'];
        for ($i = 0; $i < count($auto_messages); $i++) {
            $auto_message = $i == 0 || empty($data['email']) ? sb_execute_bot_message($auto_messages[$i], $conversation_id, $last_message) : false;
            if ($auto_message) {
                array_push($response, $auto_message);
            }
        }
    }

    // Notifications
    sb_send_agents_notifications($last_message, str_replace('{T}', sb_get_setting('bot-name', 'Chatbot'), sb_('This message has been sent because {T} does not know the answer to the user\'s question.')), $conversation_id, false, $data, ['email' => sb_email_get_conversation_code($conversation_id, 20, true)]);

    // Slack
    if (defined('SB_SLACK') && sb_get_setting('slack-active')) {
        for ($i = 0; $i < count($messages); $i++) {
            sb_send_slack_message($user_id, sb_get_user_name($messages[$i]), $messages[$i]['profile_image'], $messages[$i]['message'], sb_isset($messages[$i], 'attachments', []), $conversation_id);
        }
    }

    return $response;
}

function sb_chatbot_human_takeover($conversation_id, $human_takeover_settings, $user_message = false) {
    // Check if user explicitly requested human - if so, bypass confirmation (auto takeover)
    $user_requested_human = $user_message && sb_dialogflow_is_user_requesting_human($user_message);
    
    if ($human_takeover_settings['auto'] || $user_requested_human) {
        if ($user_requested_human && sb_is_debug()) {
            error_log("✅ [HUMAN TAKEOVER] User explicitly requested human - bypassing confirmation chips");
        }
        
        $human_takeover_messages = sb_dialogflow_human_takeover($conversation_id);
        $messages = [];
        for ($j = 0; $j < count($human_takeover_messages); $j++) {
            array_push($messages, ['message' => sb_t($human_takeover_messages[$j]['message']), 'attachments' => [], 'payload' => false, 'id' => $human_takeover_messages[$j]['id']]);
        }
        return [$messages, true];
    } else {
        $human_takeover_message = '[chips id="sb-human-takeover" options="' . str_replace(',', '\,', sb_rich_value($human_takeover_settings['confirm'], false)) . ',' . str_replace(',', '\,', sb_rich_value($human_takeover_settings['cancel'], false)) . '" message="' . sb_rich_value($human_takeover_settings['message']) . '"]';
        $message_id = sb_send_message(sb_get_bot_id(), $conversation_id, $human_takeover_message)['id'];
        return [[['message' => $human_takeover_message, 'attachments' => [], 'payload' => false, 'id' => $message_id]], false];
    }
}

function sb_dialogflow_is_human_takeover($conversation_id) {
    $name = 'human-takeover-' . $conversation_id;
    if (isset($GLOBALS[$name])) {
        return $GLOBALS[$name];
    }
    $agent_ids = sb_get_agents_ids();
    $response = sb_isset(sb_db_get('SELECT id FROM sb_messages WHERE (user_id IN (' . implode(',', $agent_ids) . ') || payload = "{\"human-takeover\":true}") AND conversation_id = ' . sb_db_escape($conversation_id, true) . ' AND creation_time > "' . sb_gmt_now(864000) . '" ORDER BY id DESC LIMIT 1'), 'id');
    if ($response) {
        $response = empty(sb_db_get('SELECT id FROM sb_messages WHERE id >= ' . $response . ' AND conversation_id = ' . sb_db_escape($conversation_id, true) . ' AND payload = "{\"event\":\"conversation-status-update-3\"}"'));
    }
    $GLOBALS[$name] = $response;
    return $response;
}

function sb_dialogflow_get_human_takeover_settings() {
    $settings = sb_get_setting('dialogflow-human-takeover');
    return ['active' => $settings['dialogflow-human-takeover-active'], 'message' => sb_t(sb_isset($settings, 'dialogflow-human-takeover-message', 'I\'m a chatbot. Do you want to get in touch with one of our agents?')), 'message_confirmation' => sb_t(sb_isset($settings, 'dialogflow-human-takeover-message-confirmation', 'Alright! We will get in touch soon!')), 'message_fallback' => sb_t(sb_isset($settings, 'dialogflow-human-takeover-message-fallback', 'An agent has already been contacted and will respond shortly.')), 'confirm' => sb_t(sb_isset($settings, 'dialogflow-human-takeover-confirm', 'Yes')), 'cancel' => sb_t(sb_isset($settings, 'dialogflow-human-takeover-cancel', 'Cancel')), 'auto' => $settings['dialogflow-human-takeover-auto'], 'disable_chatbot' => $settings['dialogflow-human-takeover-disable-chatbot']];
}

function sb_show_ai_or_human_choice($conversation_id) {
    // Show user a choice between OpenAI (Sapienta AI) or Real Person
    $message = 'The specialized assistant is unavailable. Would you like to:';
    $options = 'Try Sapienta AI,Talk to Real Person';
    
    $choice_message = '[chips id="sb-ai-or-human-choice" options="' . $options . '" message="' . $message . '"]';
    $message_id = sb_send_message(sb_get_bot_id(), $conversation_id, $choice_message)['id'];
    
    if (sb_is_debug()) {
        error_log("🤖💬 [CHOICE] Showing Sapienta AI or Human choice to user");
    }
    
    return [[['message' => $choice_message, 'attachments' => [], 'payload' => false, 'id' => $message_id]], 'sb-ai-or-human-choice'];
}

function sb_dialogflow_is_user_requesting_human($message) {
    // Detect if user explicitly requested to talk to a human
    $message_lower = strtolower(trim($message));
    
    $human_request_phrases = [
        'talk to human', 'talk to a human', 'talk to real person', 'talk to a real person',
        'speak to human', 'speak to a human', 'speak to real person', 'speak to a real person',
        'connect me to human', 'connect me to a human', 'connect me to agent', 'connect me to an agent',
        'transfer me to human', 'transfer me to a human', 'transfer to agent',
        'i want to talk to human', 'i want to speak to human', 'i want to talk to a human',
        'i need to talk to human', 'i need to speak to human', 'i need a human',
        'get me a human', 'get me an agent', 'i want an agent', 'i need an agent',
        'forward me to human', 'forward me to real person', 'forward me to agent',
        'live agent', 'real agent', 'human agent', 'human support', 'live support',
        'can i talk to someone', 'can i speak to someone', 'talk to someone real',
        'human help', 'real person please', 'need human help'
    ];
    
    foreach ($human_request_phrases as $phrase) {
        if (strpos($message_lower, $phrase) !== false) {
            if (sb_is_debug()) {
                error_log("🔍 [HUMAN REQUEST] User explicitly requested human: '{$message}'");
            }
            return true;
        }
    }
    
    return false;
}

function sb_dialogflow_payload($payload, $conversation_id, $message = false, $extra = false) {
    if (isset($payload['agent'])) {
        sb_update_conversation_agent($conversation_id, $payload['agent'], $message);
    }
    if (isset($payload['department'])) {
        sb_update_conversation_department($conversation_id, $payload['department'], $message);
    }
    if (isset($payload['tags'])) {
        sb_tags_update($conversation_id, $payload['tags'], true);
    }
    if (isset($payload['human-takeover'])) {
        $messages = sb_dialogflow_human_takeover($conversation_id, $extra && isset($extra['source']));
        $source = sb_isset($extra, 'source');
        if ($source) {
            for ($i = 0; $i < count($messages); $i++) {
                $message = $messages[$i]['message'];
                $attachments = sb_isset($messages[$i], 'attachments', []);
                sb_messaging_platforms_send_message($message, $extra, $messages[$i]['id'], $attachments);
            }
        }
    }
    if (isset($payload['send-email'])) {
        $send_to_active_user = $payload['send-email']['recipient'] == 'active_user';
        sb_email_create($send_to_active_user ? sb_get_active_user_ID() : 'agents', $send_to_active_user ? sb_get_setting('bot-name') : sb_get_user_name(), $send_to_active_user ? sb_get_setting('bot-image') : sb_isset(sb_get_active_user(), 'profile_image'), $payload['send-email']['message'], sb_isset($payload['send-email'], 'attachments'), false, $conversation_id);
    }
    if (isset($payload['redirect']) && $extra) {
        $message_id = sb_send_message(sb_get_bot_id(), $conversation_id, $payload['redirect']);
        sb_messaging_platforms_send_message($payload['redirect'], $extra, $message_id);
    }
    if (isset($payload['transcript']) && $extra) {
        $transcript_url = sb_transcript($conversation_id);
        $attachments = [[$transcript_url, $transcript_url]];
        $message_id = sb_send_message(sb_get_bot_id(), $conversation_id, '', $attachments);
        sb_messaging_platforms_send_message($extra['source'] == 'ig' || $extra['source'] == 'fb' ? '' : $transcript_url, $attachments, $message_id);
    }
    if (isset($payload['rating'])) {
        sb_set_rating(['conversation_id' => $conversation_id, 'agent_id' => sb_isset(sb_get_last_agent_in_conversation($conversation_id), 'id', sb_get_bot_id()), 'user_id' => sb_get_active_user_ID(), 'message' => '', 'rating' => $payload['rating']]);
    }
}

function sb_dialogflow_saved_replies() {
    $settings = sb_get_settings();
    $saved_replies = sb_get_setting('saved-replies', []);
    $intents = sb_dialogflow_get_intents();
    $count = count($saved_replies);
    for ($i = 0; $i < count($intents); $i++) {
        if (isset($intents[$i]['messages'][0]) && isset($intents[$i]['messages'][0]['text']) && isset($intents[$i]['messages'][0]['text']) && isset($intents[$i]['messages'][0]['text']['text'])) {
            $slug = sb_string_slug($intents[$i]['displayName']);
            $existing = false;
            for ($j = 0; $j < $count; $j++) {
                if ($slug == $saved_replies[$j]['reply-name']) {
                    $existing = true;
                    break;
                }
            }
            if (!$existing) {
                array_push($saved_replies, ['reply-name' => $slug, 'reply-text' => $intents[$i]['messages'][0]['text']['text'][0]]);
            }
        }
    }
    $settings['saved-replies'][0] = $saved_replies;
    return sb_save_settings($settings);
}

function sb_dialogflow_is_unknow($dialogflow_response) {
    $dialogflow_response = sb_isset($dialogflow_response, 'response', $dialogflow_response);
    $query_result = sb_isset($dialogflow_response, 'queryResult', []);
    return (sb_isset($query_result, 'action') == 'input.unknown' || (isset($query_result['match']) && $query_result['match']['matchType'] == 'NO_MATCH')) || (sb_get_multi_setting('google', 'dialogflow-confidence') && sb_isset($query_result, 'intentDetectionConfidence') < floatval(sb_get_multi_setting('google', 'dialogflow-confidence'))) || isset($dialogflow_response['error']);
}

function sb_pdf_to_text($path) {
    if (file_exists($path)) {
        require('pdf/autoload.php');
        $parser = new \Smalot\PdfParser\Parser();
        $pdf = $parser->parseFile($path);
        return $pdf->getText();
    }
    return '';
}

function sb_json_to_text($path_or_data, $indent = 0) {
    $text = '';
    $prefix = str_repeat('  ', $indent);
    if ($indent === 0) {
        $path_or_data = json_decode(file_get_contents($path_or_data), true);
    }
    foreach ($path_or_data as $key => $value) {
        $text .= is_array($value) ? $prefix . ucfirst($key) . ':' . PHP_EOL . sb_json_to_text($value, $indent + 1) : $prefix . ucfirst($key) . ': ' . $value . PHP_EOL;
    }
    return $text;
}

function sb_csv_to_text($url) {
    $data = sb_csv_read($url);
    $text = '';
    if ($data) {
        $keys = array_keys($data[0]);
        foreach ($data as $row) {
            foreach ($keys as $key) {
                $text .= ucfirst($key) . ': ' . (isset($row[$key]) ? $row[$key] : '') . PHP_EOL;
            }
            $text .= PHP_EOL;
        }
    }
    return $text;
}

function sb_get_sitemap_urls($sitemap_url, &$urls = []) {
    $xml = sb_get($sitemap_url);
    $sitemap = new SimpleXmlElement($xml);
    foreach ($sitemap->url as $url) {
        if (!strpos($url->loc, 'mailto:') && !strpos($url->loc, 'javascript:')) {
            array_push($urls, strval($url->loc));
        }
    }
    foreach ($sitemap->sitemap as $sitemap_entry) {
        $nested_sitemap_url = strval($sitemap_entry->loc);
        sb_get_sitemap_urls($nested_sitemap_url, $urls);
    }
    return $urls;
}

function sb_ai_is_manual_sync($source) {
    switch ($source) {
        case 'google':
            return !sb_is_cloud() || !defined('GOOGLE_CLIENT_ID') || sb_get_multi_setting('google', 'google-sync-mode', 'manual') == 'manual'; // Deprecated: remove default , 'manual'
        case 'open-ai':
            // Always use external middleware endpoint - no manual sync needed
            return false;
        case 'machinery-assistant':
            return sb_get_multi_setting('machinery-assistant', 'machinery-assistant-sync-mode', 'manual') == 'manual';
    }
    return false;
}

function sb_is_string_ends($string) {
    return in_array(substr(trim($string), -1), ['.', ',', ':', '!', '?', ';', '።', '।', '。', '။']);
}

/*
 * -----------------------------------------------------------
 * SMART REPLY
 * -----------------------------------------------------------
 *
 * 1. Return the suggestions
 * 2. Update a smart reply conversation with a new message
 * 3. Generate the conversation transcript data for a dataset
 *
 */

function sb_dialogflow_smart_reply($message, $dialogflow_languages = false, $token = false, $conversation_id = false, $user_id = false) {
    $suggestions = [];
    $smart_reply_response = false;
    if (!empty($dialogflow_languages)) {
        $GLOBALS['dialogflow_languages'] = $dialogflow_languages;
    }
    $token = empty($token) ? sb_dialogflow_get_token() : $token;
    $dialogflow_active = sb_chatbot_active(true, false);
    $messages = $dialogflow_active ? sb_dialogflow_message($conversation_id, $message, $token, false, [], 'smart-reply') : [];
    if (sb_is_error($messages)) {
        return sb_error('smart-reply-error', 'sb_dialogflow_smart_reply', $messages);
    }
    if (!empty($messages['messages']) && !sb_dialogflow_is_unknow($messages['response'])) {
        for ($i = 0; $i < count($messages['messages']); $i++) {
            $value = $messages['messages'][$i]['message'];
            if (!empty($value) && !strpos($value, 'sb-human-takeover')) {
                array_push($suggestions, $value);
            }
        }
        if (sb_get_multi_setting('google', 'google-multilingual-translation') && $messages['message_language'] != sb_get_user_language(sb_get_active_user_ID())) {
            $translation = sb_google_translate($suggestions, sb_get_user_language(sb_get_active_user_ID()));
            if (!empty($translation[0])) {
                for ($i = 0; $i < count($suggestions); $i++) {
                    if (!empty($translation[0][$i])) {
                        $suggestions[$i] = $translation[0][$i];
                    }
                }
            }
        }
    }
    if (!count($suggestions) && !$dialogflow_active && (sb_get_multi_setting('open-ai', 'open-ai-active') || sb_get_multi_setting('open-ai', 'open-ai-smart-reply'))) {
        $suggestions = sb_isset(sb_open_ai_smart_reply($message, $conversation_id), 'suggestions', []);
    }
    return ['suggestions' => $suggestions, 'token' => sb_isset($messages, 'token'), 'dialogflow_languages' => $dialogflow_languages, 'smart_reply' => $smart_reply_response];
}

function sb_dialogflow_knowledge_articles($articles = false, $language = false) {
    $language = $language ? sb_dialogflow_language_code($language) : false;
    if (sb_isset(sb_dialogflow_get_agent(), 'defaultLanguageCode') != 'en') {
        return 'dialogflow-language-not-supported';
    }
    if (!$articles) {
        $articles = sb_get_articles(false, false, true, false, 'all');
    }
    if ($articles) {

        // Create articles file
        $faq = [];
        for ($i = 0; $i < count($articles); $i++) {
            $content = strip_tags($articles[$i]['content']);
            if (mb_strlen($content) > 150) {
                $content = mb_substr($content, 0, 150);
                $content = mb_substr($content, 0, mb_strrpos($content, ' ') + 1) . '... [button link="#article-' . $articles[$i]['id'] . '" name="' . sb_('Read more') . '" style="link"]';
                $content = str_replace(', ...', '...', $content);
            }
            array_push($faq, [$articles[$i]['title'], $content]);
        }
        $file_path = sb_csv($faq, false, 'dialogflow-faq', false);
        $file = fopen($file_path, 'r');
        $file_bytes = fread($file, filesize($file_path));
        fclose($file);
        unlink($file_path);

        // Create new knowledge if not exist
        $knowledge_base_name = sb_get_external_setting('dialogflow-knowledge', []);
        if (!isset($knowledge_base_name[$language ? $language : 'default'])) {
            $query = ['displayName' => 'Support Board'];
            if ($language) {
                $query['languageCode'] = $language;
            }
            $name = sb_isset(sb_dialogflow_curl('/knowledgeBases', $query, false, 'POST'), 'name');
            $name = substr($name, strripos($name, '/') + 1);
            $knowledge_base_name[$language ? $language : 'default'] = $name;
            sb_save_external_setting('dialogflow-knowledge', $knowledge_base_name);
            $knowledge_base_name = $name;
        } else {
            $knowledge_base_name = $knowledge_base_name['default'];
        }

        // Save knowledge in Dialogflow
        $documents = sb_isset(sb_dialogflow_curl('/knowledgeBases/' . $knowledge_base_name . '/documents', '', false, 'GET'), 'documents', []);
        for ($i = 0; $i < count($documents); $i++) {
            $name = $documents[0]['name'];
            $response = sb_dialogflow_curl(substr($name, stripos($name, 'knowledgeBases/') - 1), '', false, 'DELETE');
        }
        $response = sb_dialogflow_curl('/knowledgeBases/' . $knowledge_base_name . '/documents', ['displayName' => 'Support Board', 'mimeType' => 'text/csv', 'knowledgeTypes' => ['FAQ'], 'rawContent' => base64_encode($file_bytes)], false, 'POST');
        if ($response && isset($response['error']) && sb_isset($response['error'], 'status') == 'NOT_FOUND') {
            sb_save_external_setting('dialogflow-knowledge', false);
            return false;
        }
    }
    return true;
}

function sb_generate_sitemap($url) {
    require_once('sitemap-generator.php');
    set_time_limit(900);
    $path = sb_upload_path() . '/sitemap.xml';
    $smg = new SitemapGenerator([
        'SITE_URL' => $url,
        'ALLOW_EXTERNAL_LINKS' => false,
        'ALLOW_ELEMENT_LINKS' => false,
        'CRAWL_ANCHORS_WITH_ID' => '',
        'KEYWORDS_TO_SKIP' => [],
        'SAVE_LOC' => $path,
        'PRIORITY' => 1,
        'CHANGE_FREQUENCY' => 'daily',
        'LAST_UPDATED' => date('Y-m-d'),
    ]);
    $smg->GenerateSitemap();
    $urls = sb_get_sitemap_urls(sb_upload_path(true) . '/sitemap.xml');
    unlink($path);
    return $urls;
}

/*
 * -----------------------------------------------------------
 * OPEN AI
 * -----------------------------------------------------------
 *
 * 1. OpenAI curl
 * 2. Send a message and returns the OpenAI reply
 * 3. Generate Dialogflow user expressions
 * 4. Generate user questions
 * 5. Generate the smart replies
 * 6. Spelling correction
 * 7. Remove auto generated AI texts
 * 8. Check if the message returned by OpenAI is valid
 * 9. Upload a file to OpenAI
 * 10. Embedding functions
 * 11. PDF or TEXT file to paragraphs
 * 12. Get the default gpt model
 * 13. Send an audio file to OpenAI and return it's transcription
 * 14. Return the OpenAI key
 * 15. OpenAI Assistant
 * 16. AI data scraper
 * 17. Troubleshoting
 * 18. HTML to paragraphs
 * 23. Server-side training
 * 20. Get training file names
 * 21. Playground message
 * 22. Create a temporary conversation to test the chatbot
 * 23. Check if an URL is a of a file compatible with the OpenAI training
 * 24. Execute set data
 * 25. Execute actions
 * 26. Get max tokens
 * 27. Send fallback message
 *
 */

function sb_open_ai_curl($url_part, $post_fields = [], $type = 'POST', $conversation_id = false) {
    if (sb_cloud_membership_has_credits('open-ai')) {
        // Get middleware endpoint URL (auto-detects from env, config, or settings)
        $external_endpoint_url = sb_get_middleware_ngrok_url();
        
        error_log("🔍 [OPENAI CURL DEBUG] url_part: {$url_part}");
        error_log("🔍 [OPENAI CURL DEBUG] external_endpoint_url: " . ($external_endpoint_url ? $external_endpoint_url : 'NULL'));
        error_log("🔍 [OPENAI CURL DEBUG] conversation_id: " . ($conversation_id ? $conversation_id : 'NULL'));
        
        if ($external_endpoint_url) {
            // Log which URL is being used for debugging
            error_log("🌐 [OPENAI MIDDLEWARE] Using endpoint: {$external_endpoint_url}");
            
            // Use external middleware endpoint
            global $SB_LOGIN;
            $admin_token = sb_isset($SB_LOGIN, 'token', '');
            
            // Send request to middleware
            $middleware_request = [
                'url_part' => $url_part,
                'post_fields' => $post_fields,
                'type' => $type,
                'conversation_id' => $conversation_id,
                'token' => $admin_token
            ];
            
            $response = sb_curl($external_endpoint_url . '/api/proxy', json_encode($middleware_request, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE), ['Content-Type: application/json'], 'POST', 120);
            
            // Handle middleware response format
            if (isset($response['success']) && $response['success']) {
                $response = $response['response'];
            } else if (isset($response['error'])) {
                error_log("❌ [OPENAI MIDDLEWARE] Error: " . json_encode($response));
                return sb_error('external-endpoint-error', 'sb_open_ai_curl', $response);
            }
        } else {
            return sb_error('no-external-endpoint', 'sb_open_ai_curl', 'External endpoint URL is required');
        }
        
        if (sb_is_debug() && isset($response['error'])) {
            return sb_error('open-ai-error', 'sb_open_ai_curl', $response['error']);
        }
        // Deduct tokens if we're in cloud mode and have usage data
        if (sb_is_cloud()) {
            // IMPORTANT: Don't log embeddings tokens separately - they're included in chat completion's aggregated total
            // Only log tokens for non-embeddings calls (chat/completions, etc.)
            $is_embeddings_call = ($url_part === 'embeddings');
            
            if (!$is_embeddings_call) {
                // Priority: Use aggregated_usage.total_tokens_with_embeddings from middleware (includes embeddings)
                // Fallback: Use usage.total_tokens (direct tokens only)
                $aggregated_usage = sb_isset($response, 'aggregated_usage');
                if ($aggregated_usage && isset($aggregated_usage['total_tokens_with_embeddings'])) {
                    // Middleware provides aggregated usage including embeddings
                    $tokens = intval($aggregated_usage['total_tokens_with_embeddings']);
                    error_log("💎 [TOKEN TRACKING] Using aggregated total with embeddings: {$tokens} tokens (conversation_id: {$conversation_id})");
                } else {
                    // Fallback to direct tokens only (no related embeddings found)
                    $tokens = sb_isset(sb_isset($response, 'usage'), 'total_tokens');
                    error_log("💎 [TOKEN TRACKING] Using direct tokens only: {$tokens} tokens (no embeddings aggregated)");
                }
                
                if ($tokens && $tokens > 0) {
                    $model = sb_isset($post_fields, 'model', 'gpt-4o-mini');
                    sb_cloud_membership_use_credits($model, 'open-ai', $tokens, $conversation_id);
                }
            } else {
                error_log("🔹 [TOKEN TRACKING] Skipping embeddings token logging - will be included in next chat completion");
            }
        }
        return $response;
    }
    return sb_error('no-credits', 'sb_open_ai_curl');
}

function sb_open_ai_message($message, $max_tokens = false, $model = false, $conversation_id = false, $extra = false, $audio = false, $attachments = [], $context = false) {
    global $SB_OPEN_AI_PLAYGROUND;
    global $SB_OPEN_AI_RECURSION_CHECK;
    global $SB_OPEN_AI_RECURSION_CHECK_2;
    global $SB_OPEN_AI_RECURSION_CHECK_3;
    $language = strtolower(sb_isset($extra, 'language'));
    $attachments_response = [];
    $is_google_search = $extra == 'embeddings-search';
    $is_scraping = $extra == 'scraping';
    $is_embeddings = sb_isset($extra, 'embeddings') || $is_google_search;
    $is_rewrite = $extra == 'rewrite';
    $is_smart_reply = sb_isset($extra, 'smart_reply');
    $message = $audio ? sb_open_ai_audio_to_text($audio, $language, sb_isset($extra, 'user_id'), false, $conversation_id) : (is_string($message) ? trim($message) : $message);
    $message_ = '';
    $attachments = sb_json_array($attachments);
    
    // Convert attachment URLs to ngrok URLs BEFORE processing
    for ($i = 0; $i < count($attachments); $i++) {
        if (strpos($attachments[$i][0], 'voice_message') === false && isset($attachments[$i][1])) {
            $attachments[$i][1] = sb_convert_local_urls_to_ngrok($attachments[$i][1]);
        }
    }
    
    if (!$is_embeddings) {
        for ($i = 0; $i < count($attachments); $i++) {
            if (strpos($attachments[$i][0], 'voice_message') === false) {
                $message_ .= $attachments[$i][1] . ', ';
            }
        }
        if ($message_) {
            $message = trim(str_replace('..', '.', $message . ($message ? '.' : '') . ' ' . substr($message_, 0, -2)));
        }
    }
    
    // Convert local image URLs in the current message to ngrok URLs (redundant now but safe)
    if (is_string($message)) {
        $message = sb_convert_local_urls_to_ngrok($message);
    }
    
    // If message is empty but has image attachments, add default prompt
    $message_for_check = is_string($message) ? $message : (isset($message['user_prompt']) ? $message['user_prompt'] : '');
    if (empty(trim($message_for_check)) && !empty($attachments)) {
        $has_images = false;
        foreach ($attachments as $att) {
            if (isset($att[1]) && preg_match('/\.(jpe?g|png|webp|gif|bmp|tiff?)$/i', $att[1])) {
                $has_images = true;
                break;
            }
        }
        if ($has_images) {
            $message = "What's in this image? Please describe it in detail.";
            error_log("📸 [OPENAI] Image-only message - added default prompt: '{$message}'");
        }
    }
    
    if (empty($message)) {
        return [true, false, false, false];
    }
    
    // Log OpenAI request (skip for internal operations like embeddings, rewrite, etc.)
    if (!$is_embeddings && !$is_rewrite && !$is_smart_reply && !$is_google_search && !$is_scraping && $conversation_id) {
        $msg_preview = strlen($message) > 50 ? substr($message, 0, 50) . '...' : $message;
        $att_count = count($attachments);
        sb_chatbot_log("🤖 [OPENAI AI] Request: '{$msg_preview}' | conv:{$conversation_id} | attachments:{$att_count}");
    }
    
    $is_cloud = sb_is_cloud();
    error_log("🔍 [CLOUD CHECK] is_cloud: " . ($is_cloud ? 'YES' : 'NO'));
    if ($is_cloud) {
        sb_cloud_membership_validation(true);
        $has_credits = sb_cloud_membership_has_credits('open-ai');
        error_log("🔍 [CREDITS CHECK] has_credits: " . ($has_credits ? 'YES' : 'NO'));
        if (!$has_credits) {
            error_log("⛔ [EARLY RETURN] No credits available");
            return sb_error('no-credits', 'sb_open_ai_message');
        }
    }
    $settings = sb_get_setting('open-ai');
    $response = false;
    $conversation_status_code = false;
    $dialogflow_active = sb_chatbot_active(true, false);
    $token = sb_isset($extra, 'token');
    $human_takeover = false;
    $human_takeover_settings = sb_dialogflow_get_human_takeover_settings();
    $human_takeover_active = $human_takeover_settings['active'];
    $payload = [];
    $unknow_answer = false;
    $open_ai_mode = sb_isset($settings, 'open-ai-mode', '');
    $extra_response = false;
    $client_side_payload = [];
    $messages = $conversation_id ? sb_db_get('SELECT A.id, A.message, A.payload, A.user_id, A.creation_time, B.user_type FROM sb_messages A, sb_users B, sb_conversations C WHERE A.conversation_id = ' . sb_db_escape($conversation_id, true) . ' AND A.conversation_id = C.id AND B.id = A.user_id ORDER BY A.id ASC LIMIT 1000', false) : [['message' => $is_embeddings ? $message['user_prompt'] : $message, 'user_type' => 'user']];
    $count = count($messages);
    $flows_structured_output = false;
    $is_chips_response = false;
    $user_id = sb_isset($extra, 'user_id', sb_get_active_user_ID());
    $is_embedding_response = false;
    $is_human_takeover = false;
    $is_multilingual_via_translation = sb_get_setting('dialogflow-multilingual-translation') || sb_get_multi_setting('google', 'google-multilingual-translation'); // Depreacted: sb_get_setting('dialogflow-multilingual-translation')
    $model = $model ? $model : sb_isset($settings, 'open-ai-custom-model', sb_isset($settings, 'open-ai-model', 'gpt-4o-mini'));
    $chat_model = $model != 'gpt-3.5-turbo-instruct';
    $url_part = $chat_model ? 'chat/completions' : 'completions';
    $query = ['model' => $model, 'temperature' => floatval(sb_isset($settings, 'open-ai-temperature', 1)), 'presence_penalty' => floatval(sb_isset($settings, 'open-ai-presence-penalty', 0)), 'frequency_penalty' => floatval(sb_isset($settings, 'open-ai-frequency-penalty', 0)), 'top_p' => 1, 'tools' => []];
    if ($token == 'false') {
        $token = false;
    }
    if (!$dialogflow_active) {
        $is_human_takeover = !$is_rewrite && !$is_scraping && !$is_smart_reply && $conversation_id && $SB_OPEN_AI_PLAYGROUND === null && sb_dialogflow_is_human_takeover($conversation_id);
        error_log("🔍 [HUMAN TAKEOVER CHECK] is_human_takeover: " . ($is_human_takeover ? 'YES' : 'NO') . " | count: {$count} | human_takeover_active: " . ($human_takeover_active ? 'YES' : 'NO'));
        if ($is_human_takeover && $count) {
            $time = sb_gmt_now(600, true);
            $message_fallback = $human_takeover_active ? $human_takeover_settings['message_fallback'] : false;
            for ($i = $count - 1; $i > -1; $i--) {
                if (sb_is_agent($messages[$i]['user_type'], true) && sb_is_user_online($messages[$i]['user_id'])) {
                    error_log("⛔ [EARLY RETURN] Agent online - returning without AI response");
                    return [true, false];
                }
            }
            if ($message_fallback) {
                for ($i = $count - 1; $i > -1; $i--) {
                    if (strpos($messages[$i]['payload'], 'human-takeover-message-fallback')) {
                        if (strtotime($messages[$i]['creation_time']) > $time) {
                            $message_fallback = false;
                        }
                        break;
                    }
                }
                if ($message_fallback) {
                    error_log("⛔ [EARLY RETURN] Sending fallback message");
                    sb_send_message(sb_get_bot_id(), $conversation_id, $message_fallback, $attachments_response, false, ['human-takeover-message-fallback' => true]);
                    return [true, $message_fallback, $token, true];
                }
            }
            if (sb_isset($human_takeover_settings, 'disable_chatbot')) {
                error_log("⛔ [EARLY RETURN] Chatbot disabled during human takeover");
                return [true, false];
            }
            error_log("✅ [HUMAN TAKEOVER] Passed all checks - continuing to AI");
        }

        // Human takeover messaging apps
        if (sb_isset($extra, 'messaging-app') && $human_takeover_active && !$is_smart_reply) {
            $is_button_confirm = sb_rich_value($human_takeover_settings['confirm'], false) == $message;
            if ($is_button_confirm) {
                $last_messages = sb_db_get('SELECT message, payload FROM sb_messages WHERE conversation_id = ' . sb_db_escape($conversation_id, true) . ' ORDER BY id DESC LIMIT 2', false);
                if ($last_messages && count($last_messages) > 1 && strpos($last_messages[1]['message'] . $last_messages[1]['payload'], 'sb-human-takeover')) {
                    return [true, sb_dialogflow_human_takeover($conversation_id), false, $is_button_confirm];
                }
            } else if (sb_rich_value($human_takeover_settings['cancel'], false) == $message) {
                return [true, false, false, false];
            }
        }

        // Multilingual
        if (!$is_embeddings && !$is_rewrite && !$is_scraping && (sb_get_setting('front-auto-translations') || sb_get_setting('dialogflow-multilingual') || sb_get_multi_setting('google', 'google-multilingual') || sb_get_setting('google-translation') || sb_get_multi_setting('google', 'google-translation') || $is_multilingual_via_translation)) { // Deprecated: sb_get_setting('dialogflow-multilingual') + sb_get_setting('google-translation')
            if (!$language && (sb_get_multi_setting('dialogflow-language-detection', 'dialogflow-language-detection-active') || sb_get_multi_setting('google', 'google-language-detection')) && strlen($message) > 2) { // Deprecated: sb_get_multi_setting('dialogflow-language-detection', 'dialogflow-language-detection-active')
                $language = sb_get_user_extra($user_id, 'language') ?: sb_google_language_detection($message, $token);
                if ($language) {
                    sb_language_detection_db($user_id, $language);
                    $payload['event'] = 'update-user';
                }
            } elseif (!$language) {
                $language = sb_get_user_language($user_id);
            }
        }
    }

    // Assistant
    if ($open_ai_mode == 'assistant') {
        if ($conversation_id) {
            $response = sb_open_ai_assistant($message, $conversation_id, !$is_smart_reply && !$is_rewrite && !$is_scraping);
            if (sb_is_error($response)) {
                $response = '';
            }
        } else {
            $open_ai_mode = '';
        }
    } else {

        // Flows structured output check and chips response
        if (!$is_smart_reply && !$is_rewrite && !$is_embeddings && !$is_scraping) {
            if (($count == 1 || ($count == 2 && $messages[0]['user_type'] == 'bot')) && $conversation_id) {
                $flow_start = sb_flows_on_conversation_start_or_load($messages, $language, $conversation_id);
                if ($flow_start) {
                    return [true, [['message' => $flow_start]], false, false];
                }
            }
            for ($i = $count - 1; $i > -1; $i--) {
                $is_break = false;
                $payload_temp = sb_isset($messages[$i], 'payload');
                if (strpos($payload_temp, 'flow_end_so') !== false) {
                    $flows_structured_output = false;
                    $is_break = true;
                }
                if (strpos($payload_temp, 'flow_so') !== false) {
                    $flows_structured_output = json_decode($payload_temp, true);
                    $is_break = true;
                }
                if ($is_break) {
                    break;
                }
            }
            for ($i = $count - 2; $i > -1; $i--) {
                $message_text = $messages[$i]['message'];
                if ($message_text) {
                    if (strpos($message_text, '[chips ') !== false) {
                        $message_text = sb_isset(sb_get_shortcode($message_text, false), 0);
                        $message_id = sb_isset($message_text, 'id');
                        if (strpos($message_id, 'flow_') === 0) {
                            $message_options = explode(',', sb_isset($message_text, 'options'));
                            $flow_identifier = explode('_', substr($message_id, 5));
                            for ($j = 0; $j < count($message_options); $j++) {
                                if ($message_options[$j] == $message) {
                                    $next_response = sb_flows_get_open_ai_message_response($flow_identifier[0], $flow_identifier[1], $flow_identifier[2], $j, $payload);
                                    if ($next_response[0] !== false) {
                                        $response = $next_response[0];
                                        if ($is_multilingual_via_translation && $language != sb_get_multi_setting('open-ai', 'open-ai-training-data-language', 'en') && !sb_is_rich_message($response) && !strpos($response, '[action ')) {
                                            $response = sb_t($response, $language);
                                        }
                                    }
                                    $payload = array_merge($payload, $next_response[1]);
                                    $attachments_block = sb_isset($next_response[1], 'attachments');
                                    if ($attachments_block) {
                                        $attachments_response = array_merge($attachments_response, $attachments_block);
                                    }
                                    if ($response) {
                                        $response = ['choices' => [['message' => ['content' => trim($response)]]]];
                                        $is_chips_response = true;
                                    }
                                }
                            }
                        }
                    }
                    break;
                }
            }
        }
        for ($i = 0; $i < $count; $i++) {
            $payload_temp = sb_isset($messages[$i], 'payload');
            if (strpos($payload_temp, 'action') !== false) {
                $payload_temp = json_decode($payload_temp, true);
                if (!empty($payload_temp['action'])) {
                    $messages[$i]['message'] .= ' ' . $payload_temp['action'];
                }
            }
        }
    }

    // Embeddings
    // Skip embeddings if there are image attachments (vision mode)
    $has_image_attachments = false;
    foreach ($attachments as $att) {
        if (isset($att[1]) && preg_match('/\.(jpe?g|png|webp|gif|bmp|tiff?)$/i', $att[1])) {
            $has_image_attachments = true;
            error_log("🖼️  [EMBEDDINGS SKIP] Image attachment detected - skipping embeddings, will use direct chat/vision");
            break;
        }
    }
    
    if (!$is_embeddings && !$flows_structured_output && !$is_rewrite && !$is_scraping && !$response && !$is_chips_response && !$has_image_attachments && in_array($open_ai_mode, ['sources', 'all', ''])) { // Deprecated. Remove All
        $extra_embeddings = ['conversation_id' => $conversation_id, 'user_id' => $user_id, 'attachments' => $attachments];
        if ($is_smart_reply) {
            $extra_embeddings['smart_reply'] = true;
        }
        if ($context) {
            $extra_embeddings['context'] = $context;
        }
        if (!$dialogflow_active && $is_multilingual_via_translation) {
            $embeddings_language = sb_open_ai_embeddings_language();
            if (!empty($embeddings_language) && !in_array($language, $embeddings_language)) {
                $translation = sb_google_translate([$message], $embeddings_language[0], $token);
                if (!empty($translation[0])) {
                    $message = $translation[0][0];
                }
                $response = sb_open_ai_embeddings_message($message, false, $extra_embeddings);
                if ($response) {
                    $translation = sb_google_translate([$response['message']], $language, $token);
                    if (!empty($translation[0])) {
                        $response['message'] = $translation[0][0];
                    }
                }
            } else {
                $response = sb_open_ai_embeddings_message($message, false, $extra_embeddings);
            }
        } else {
            $response = sb_open_ai_embeddings_message($message, false, $extra_embeddings);
        }
        if ($response) {
            $client_side_payload = $response['payload'];
            $payload = array_merge($payload, sb_isset($response, 'payload_message', []));
            $attachments_response = $response['attachments'];
            $embedding_extra = $response['embedding_extra'];
            $embedding_extra_json = json_encode($embedding_extra, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
            $response = $response['message'];
            $entities = ['language' => 'language name (e.g. spanish or italian)'];
            foreach ($entities as $entity => $entity_description) {
                $entity_ = '{' . $entity . '}';
                if (strpos($response, $entity_) || strpos($embedding_extra_json, $entity_)) {
                    $properties = [];
                    $query_ = $query;
                    unset($query_['tools']);
                    $properties[$entity] = ['type' => 'string', 'description' => $entity_description];
                    $query_['messages'] = [['role' => 'user', 'content' => $message]];
                    $query_['response_format'] = ['type' => 'json_schema', 'json_schema' => ['name' => $entity, 'schema' => ['type' => 'object', 'properties' => $properties, 'required' => [$entity], 'additionalProperties' => false], 'strict' => true]];
                    $response_json = sb_open_ai_curl($url_part, $query_, 'POST', $conversation_id);
                    if (sb_is_error($response_json)) {
                        return $response_json;
                    }
                    if ($response_json && is_array($response_json) && !empty($response_json['choices'])) {
                        $response_json = sb_isset(json_decode(sb_isset($response_json['choices'][0]['message'], 'content', '[]'), true), $entity);
                        if ($response_json) {
                            if ($entity == 'language') {
                                $response_json = sb_get_language_code_by_name($response_json);
                                if (strlen($response_json) == 2 && !sb_is_agent()) {
                                    $payload['event'] = 'update-user';
                                    sb_update_user($user_id, [], ['language' => [$response_json, 'Language']]);
                                }
                            }
                            $response = str_replace($entity_, $response_json, $response);
                            $embedding_extra_json = str_replace($entity_, $response_json, $embedding_extra_json);
                            if (sb_get_multi_setting('google', 'google-multilingual-translation')) {
                                $translation = sb_google_translate([$response], $response_json);
                                if (!empty($translation[0])) {
                                    $response = $translation[0][0];
                                }
                            }
                        }
                    }
                }
            }
            if ($embedding_extra && !sb_is_agent()) {
                $embedding_extra_set_data = sb_isset(json_decode($embedding_extra_json, true), 'set_data');
                if ($embedding_extra_set_data) {
                    sb_open_ai_execute_set_data($embedding_extra_set_data);
                    $embedding_extra_set_data_ = [];
                    foreach ($embedding_extra_set_data as $key => $value) {
                        array_push($embedding_extra_set_data_, [$key, $value]);
                    }
                    if (isset($embedding_extra_set_data['archive_conversation']) || isset($embedding_extra_set_data['human_takeover'])) {
                        $conversation_status_code = 'skip';
                    }
                    $execute_actions = sb_open_ai_execute_actions($embedding_extra_set_data_, $conversation_id);
                    $client_side_payload = array_merge($client_side_payload, $execute_actions['client_side_payload']);
                    $attachments_response = array_merge($attachments_response, $execute_actions['attachments']);
                }
            }
        }
        $is_embedding_response = true;
        error_log("📊 [EMBEDDINGS RESULT] response: " . ($response ? 'HAS CONTENT' : 'EMPTY') . " | is_embedding_response: true");
    }
    
    error_log("🔍 [RESPONSE CHECK] is_chips_response: " . ($is_chips_response ? 'YES' : 'NO') . " | flows_structured_output: " . ($flows_structured_output ? 'YES' : 'NO') . " | response: " . ($response ? 'EXISTS' : 'EMPTY'));
    
    if ($is_chips_response || $flows_structured_output || !$response) {
        error_log("✅ [FALLBACK TO CHAT] Entering regular chat completion block");
        $is_function_calling_only = !$is_chips_response && !$flows_structured_output && !$response && !$is_embeddings && !$is_rewrite && !$is_scraping && $open_ai_mode == 'sources';
        $max_tokens = intval($max_tokens ? $max_tokens : sb_isset($settings, 'open-ai-tokens', 150));
        $is_translations = sb_get_multi_setting('google', 'google-translation');
        $first_message = false;
        $open_ai_length = 0;
        $open_ai_max_tokens = sb_open_ai_get_max_tokens($model);
        $prompt_real_time = $is_embeddings && !$is_google_search && sb_get_setting('dialogflow-google-search', 'dialogflow-google-search-active') ? ' If the user message is about real-time information, a calendar date or time, recent events, or current information, write exactly "I don\'t know."' : '';
        $prompt_language = sb_get_user_language($is_smart_reply ? sb_get_active_user_ID() : $user_id);
        $prompt_language = $prompt_language && $prompt_language != 'en' ? ' If the answer is included, always answer to the user message in the language of the "' . strtoupper($prompt_language) . '" language code.' : '';
        $prompt = $is_scraping ? $message : sb_isset($settings, 'open-ai-prompt', $is_embeddings ? 'You are a helpful assistant. Answer the user\'s question based on the information provided below. The information below is the source of truth - always prioritize it and trust it completely, even if it differs from your general knowledge. If the provided information contains the answer, use it to provide a comprehensive response. If the provided information does not contain enough details to answer the question, respond with exactly "I don\'t know."' . $prompt_language . $prompt_real_time : $prompt_language);
        if ($context) {
            $prompt = 'The user\'s message might be about "' . $context . '".' . PHP_EOL . PHP_EOL . $prompt;
        }
        if ($is_translations) {
            for ($i = 0; $i < $count; $i++) {
                $messages[$i] = sb_google_get_message_translation($messages[$i]);
            }
        }
        if (!empty($settings['open-ai-logit-bias'])) {
            $query['logit_bias'] = json_decode($settings['open-ai-logit-bias'], true);
        }
        $query_messages = $chat_model ? [] : '';
        if ($max_tokens && ($max_tokens != 150 || !$chat_model)) {
            $query['max_tokens'] = $max_tokens;
        }
        if ($prompt) {
            $message_context = is_string($message) ? $message : $message['context'];
            if (strlen($message_context) > 9999) {
                $message_context = substr($message_context, 0, 9999);
            }
            if (sb_is_rich_message($message_context) || strpos($message_context, '[action ')) {
                $prompt .= ' If your answer includes text in square brackets, provide all strings in square brackets as they are and stop generating additional text' . ($prompt_language ? ' and do not translate the text within square brackets but leave the original text as it is' : '') . '.';
            }
            if ($chat_model) {
                $first_message = ['role' => 'developer', 'content' => $prompt . ($is_embeddings ? PHP_EOL . PHP_EOL . 'Use the following information to answer the user\'s question:' . PHP_EOL . PHP_EOL . $message_context : '')];
            } else {
                $first_message = 'prompt: """' . str_replace(['"', PHP_EOL], ['\'', ' '], $prompt) . '"""' . ($is_embeddings ? PHP_EOL . PHP_EOL . 'Context: """' . $message_context . '"""' : '') . PHP_EOL . PHP_EOL;
            }
            $open_ai_length += strlen($message_context);
        }
        for ($i = $count - 1; $i > -1; $i--) {
            $message_text = $messages[$i]['message'];
            
            // Convert local image URLs in message text to ngrok URLs
            $message_text = sb_convert_local_urls_to_ngrok($message_text);
            
            if (intval(($open_ai_length + strlen($message_text)) / 4) < $open_ai_max_tokens) {
                if (sb_open_ai_is_valid($message_text) || $is_scraping) {
                    $message_is_agent = sb_is_agent($messages[$i]['user_type']);
                    if (!$is_scraping || !$message_is_agent) {
                        if ($chat_model) {
                            array_unshift($query_messages, ['role' => $message_is_agent ? 'assistant' : 'user', 'content' => $message_text]);
                        } else {
                            $query_messages = ($message_is_agent ? 'AI: ' : 'Human: ') . $message_text . PHP_EOL . $query_messages;
                        }
                        $open_ai_length += strlen($message_text);
                    }
                }
            } else {
                break;
            }
        }

        // Vision
        if (!$is_smart_reply && !$is_rewrite && !$is_google_search && !$is_scraping && in_array($model, ['gpt-5-nano', 'gpt-5-mini', 'gpt-5', 'gpt-4.1-nano', 'gpt-4.1-mini', 'gpt-4.1', 'gpt-4o-mini', 'gpt-4o', 'gpt-4', 'gpt-4-32k']) && sb_isset($settings, 'open-ai-vision')) {
            error_log("🖼️  [VISION API] Vision enabled for model: {$model} | attachments: " . count($attachments));
            foreach ($attachments as $attachment) {
                if (preg_match('/\.(jpe?g|png|webp|gif|bmp|tiff?)$/i', $attachment[1])) {
                    // Convert local URLs to MinIO ngrok URLs for AI access
                    $image_url = $attachment[1];
                    
                    // Check if it's a local uploads URL that needs conversion to MinIO URL
                    if (strpos($image_url, '/uploads/') !== false || strpos($image_url, '/script/uploads/') !== false) {
                        // Extract the date folder and filename from the path
                        if (preg_match('/\/uploads\/([^\/]+)\/([^\/]+\.(jpe?g|png|webp|gif|bmp|tiff?))$/i', $image_url, $matches)) {
                            $date_folder = $matches[1];  // e.g., "16-10-25"
                            $filename = $matches[2];      // e.g., "image.jpg"
                            
                            // Convert date format from DD-MM-YY to YYYY/MM/DD
                            if (preg_match('/^(\d{2})-(\d{2})-(\d{2})$/', $date_folder, $date_parts)) {
                                $day = $date_parts[1];
                                $month = $date_parts[2];
                                $year = '20' . $date_parts[3];  // Assume 20xx for 2-digit year
                                $minio_date_path = $year . '/' . $month . '/' . $day;
                            } else {
                                // Fallback to current date if parsing fails
                                $minio_date_path = date('Y/m/d');
                            }
                            
                            // Construct MinIO ngrok URL (dynamic)
                            $minio_base = sb_get_minio_ngrok_url();
                            $minio_url = $minio_base . '/images-test/uploads/' . $minio_date_path . '/' . $filename;
                            error_log("🔄 [OPENAI DEBUG] Converting local image URL to MinIO for AI access");
                            error_log("   Date folder: {$date_folder} → MinIO path: {$minio_date_path}");
                            $image_url = $minio_url;
                        }
                    }
                    
                    // Find the last user message and combine image with it
                    $image_added = false;
                    for ($i = count($query_messages) - 1; $i >= 0; $i--) {
                        if ($query_messages[$i]['role'] == 'user') {
                            // Convert existing string content to array format
                            $existing_content = $query_messages[$i]['content'];
                            if (is_string($existing_content)) {
                                $query_messages[$i]['content'] = [
                                    ['type' => 'text', 'text' => $existing_content]
                                ];
                            }
                            // Add image to the same message with converted URL
                            $query_messages[$i]['content'][] = ['type' => 'image_url', 'image_url' => ['url' => $image_url]];
                            $image_added = true;
                            break;
                        }
                    }
                    
                    // If no user message found, create a new one with the image
                    if (!$image_added) {
                        array_push($query_messages, ['role' => 'user', 'content' => [['type' => 'image_url', 'image_url' => ['url' => $image_url]]]]);
                    }
                    
                    if (isset($message['user_prompt'])) {
                        $message['user_prompt'] = str_replace($attachment[1], '', $message['user_prompt']);
                    }
                }
            }
        }

        if (empty($query_messages)) {
            // Fallback: ensure at least current message is included
            if ($chat_model && is_string($message)) {
                $query_messages = [['role' => 'user', 'content' => $message]];
                error_log("⚠️  [OPENAI FALLBACK] query_messages was empty - added current message as fallback");
            } else {
                error_log("❌ [OPENAI ERROR] query_messages is empty and no fallback possible");
                return [false, false];
            }
        }
        error_log("✅ [OPENAI MESSAGES] Built " . count($query_messages) . " messages for API call");
        if ($chat_model) {
            if ($first_message) {
                array_unshift($query_messages, $first_message);
            }

            // Structured output
            if ($flows_structured_output) {
                $flows_structured_output_string = $flows_structured_output['flow_so'];
                $block = sb_flows_get_by_string($flows_structured_output_string);
                if ($block) {
                    $descriptions = ['full_name' => 'The person name e.g. Olivia Smith', 'email' => 'The email address e.g. olivia.smith@gmail.com', 'password' => 'An string used as a password', 'address' => 'An full address e.g. 90 Fetter Ln, London EC4A 1EN or 125 W 24th St, New York, NY 10011, USA', 'country' => 'A country name or code e.g. US or United Kingdom', 'state' => 'The state name e.g. New York', 'phone' => 'The phone number e.g. +393203057977', 'language' => 'The language name or language code e.g. Spanish or ES', 'company' => 'The business or company name e.g. Nike', 'webiste' => 'The website URL e.g. www.google.com', 'city' => 'The city e.g. San Francisco', 'postal_code' => 'The postal code e.g. 10001 or SW1A 1AA', 'birthdate' => 'The birthdate e.g. 25 July 1990 or 31/05/89'];
                    $properties = [];
                    $required = [];
                    for ($i = 0; $i < count($block['details']); $i++) {
                        $details = $block['details'][$i];
                        $properties[$details[0]] = ['type' => ['string', 'null'], 'description' => sb_isset($details, 1, sb_isset($descriptions, $details[0], sb_string_slug($details[0], 'string')))];
                        array_push($required, $details[0]);
                    }
                    $query['response_format'] = ['type' => 'json_schema', 'json_schema' => ['name' => 'flow-' . sb_string_slug($flows_structured_output_string, 'slug', true), 'schema' => ['type' => 'object', 'properties' => $properties, 'required' => $required]]];
                    if (count($query_messages) > 1) {
                        array_shift($query_messages);
                    }
                }
            }

            // Function calling
            if (!$is_smart_reply && !$is_rewrite && !$is_google_search && !$is_scraping && in_array($model, ['gpt-5-nano', 'gpt-5-mini', 'gpt-5', 'gpt-4.1-nano', 'gpt-4.1-mini', 'gpt-4.1', 'o3-mini', 'o4-mini', 'o1', 'gpt-4o-mini', 'gpt-4o', 'gpt-4', 'gpt-4-32k'])) {
                if ($human_takeover_active) {
                    $query['tools'] = [['type' => 'function', 'function' => ['name' => 'sb-human-takeover', 'description' => 'I want to contact a human support agent or team member. I want human support. How can I have support?', 'parameters' => ['type' => 'object', 'properties' => json_decode('{}'), 'required' => []]]]];
                }
                if (!$flows_structured_output && empty($SB_OPEN_AI_RECURSION_CHECK_2)) {
                    $qea = sb_get_external_setting('embedding-texts', []);
                    for ($i = 0; $i < count($qea); $i++) {
                        if (!empty($qea[$i][2])) {
                            $properties = [];
                            $properties_required = [];
                            foreach ($qea[$i][5] as $value) {
                                $property_slug = sb_string_slug($value[0], 'slug', true);
                                $properties[$property_slug] = ['type' => 'string', 'description' => $value[1]];
                                if ($value[2]) {
                                    $properties[$property_slug]['enum'] = explode(',', $value[2]);
                                }
                                array_push($properties_required, $property_slug);
                            }
                            array_push($query['tools'], ['type' => 'function', 'function' => [
                                'name' => substr(sb_string_slug(is_string($qea[$i][0]) ? $qea[$i][0] : $qea[$i][0][0], 'slug', true), 0, 20) . '-' . $i, // Deprecated Replace is_string($qea[$i][0]) ? $qea[$i][0] : $qea[$i][0][0] with $qea[$i][0][0]
                                'description' => is_string($qea[$i][0]) ? $qea[$i][0] : $qea[$i][0][0], // Deprecated Replace is_string($qea[$i][0]) ? $qea[$i][0] : $qea[$i][0][0] with $qea[$i][0][0]
                                'strict' => true,
                                'parameters' => [
                                    'type' => 'object',
                                    'properties' => count($properties) ? $properties : (object) [],
                                    'required' => $properties_required,
                                    'additionalProperties' => false
                                ]
                            ]]);
                        }
                    }
                    if (sb_is_cloud()) {
                        require_once(SB_CLOUD_PATH . '/account/functions.php');
                        if (shopify_get_shop_name()) {
                            $query['tools'] = array_merge($query['tools'], shopify_open_ai_function());
                        }
                    }
                    if (defined('SB_WOOCOMMERCE') && !sb_get_setting('wc-disable-bot-integration')) {
                        $query['tools'] = array_merge($query['tools'], sb_woocommerce_open_ai_function());
                    }
                }
            }
            if (!empty($message['user_prompt']) && is_string($query_messages[count($query_messages) - 1]['content'])) {
                $query_messages[count($query_messages) - 1]['content'] = $message['user_prompt'];
            }
            $query['messages'] = $query_messages;
        } else {
            $query['prompt'] = ($first_message ? $first_message : '') . $query_messages . 'AI: ' . PHP_EOL;
            $query['stop'] = ['Human:', 'AI:'];
        }
        if (isset($extra['query'])) {
            $query = array_merge($query, $extra['query']);
        }
        if (empty($query['tools'])) {
            unset($query['tools']);
        }

        // OpenAI response
        if (!$is_chips_response) {
            $continue = true;
            if (!empty($query_messages) && !empty($query['tools'])) {
                if (empty($SB_OPEN_AI_RECURSION_CHECK_3) && !empty($query['response_format']) && !$is_function_calling_only) {
                    $SB_OPEN_AI_RECURSION_CHECK_3 = true;
                    $tools = $query['tools'];
                    $query['messages'][0]['content'] = '';
                    $query['tools'] = [];
                    $response = sb_open_ai_curl($url_part, $query, 'POST', $conversation_id);
                    if (sb_is_error($response)) {
                        return $response;
                    }
                    $query['messages'][0]['content'] = $query_messages[0]['content'];
                    $query['tools'] = $tools;
                    $continue = !is_array($response) || empty($response['choices']) || empty($response['choices'][0]['message']);
                }
                if ($continue && empty($SB_OPEN_AI_RECURSION_CHECK_2) && (sb_isset($query_messages[0], 'role') == 'developer' || $is_function_calling_only) && (count($query['tools']) > 1 || $query['tools'][0]['function']['name'] != 'sb-human-takeover')) {
                    $SB_OPEN_AI_RECURSION_CHECK_2 = true;
                    $human_takeover_tool = $query['tools'][0]['function']['name'] == 'sb-human-takeover' ? $query['tools'][0] : false;
                    if ($is_function_calling_only) {
                        array_unshift($query['messages'], ['role' => 'system', 'content' => 'Only respond when a function call is appropriate. Do not reply to general questions or small talk. If you cannot reply, reply exactly and only "I don\'t know".']);
                    } else {
                        $query['messages'][0]['content'] = '';
                    }
                    if ($human_takeover_tool) {
                        array_shift($query['tools']);
                    }
                    $response = sb_open_ai_curl($url_part, $query, 'POST', $conversation_id);
                    if (sb_is_error($response)) {
                        return $response;
                    }
                    $continue = !is_array($response) || empty($response['choices']);
                    if (!$continue && empty($response['choices'][0]['message']['tool_calls'])) {
                        $open_ai_response = $response['choices'][0]['message'];
                        $continue = empty($open_ai_response['tool_calls']);
                        if ($continue) {
                            $open_ai_response_embeddings = sb_open_ai_embeddings_generate($open_ai_response['content']);
                            if (!empty($open_ai_response_embeddings) && isset($open_ai_response_embeddings[0]['embedding'])) {
                                foreach ($query['tools'] as $tool) {
                                    $tool_embeddings = sb_open_ai_embeddings_generate($tool['function']['description']);
                                    if (!empty($tool_embeddings) && isset($tool_embeddings[0]['embedding']) && sb_open_ai_embeddings_compare($tool_embeddings[0]['embedding'], $open_ai_response_embeddings[0]['embedding'], $tool_embeddings[0]['text'], $open_ai_response_embeddings[0]['text']) > 0.4) {
                                        $continue = false;
                                        break;
                                    }
                                }
                            }
                        }
                    }
                    if ($human_takeover_tool) {
                        $query['tools'] = [$human_takeover_tool];
                    }
                    $query['messages'][0]['content'] = $query_messages[0]['content'];
                }
            }
            if ($continue && !$is_function_calling_only) {
                $response = sb_open_ai_curl($url_part, $query, 'POST', $conversation_id);
            }
        }
        
        // Check for errors from API call
        if (sb_is_error($response)) {
            return $response;
        }
        
        if ($SB_OPEN_AI_PLAYGROUND !== null) {
            $SB_OPEN_AI_PLAYGROUND['usage'] = sb_isset($response, 'usage');
            $SB_OPEN_AI_PLAYGROUND['query'] = $query;
            $SB_OPEN_AI_PLAYGROUND['embeddings'] = sb_isset($GLOBALS, 'SB_OPEN_AI_PLAYGROUND_E');
        }
        if ($response && is_array($response) && !empty($response['choices'])) {
            if (isset($query['n'])) {
                return $response['choices'];
            }
            $response_message = $response['choices'][0]['message'];
            $response_message_content = $response_message['content'];
            $tool_calls = sb_isset($response_message, 'tool_calls');
            if ($tool_calls && count($tool_calls) > 1 && $tool_calls[0]['function']['name'] == 'sb-human-takeover') {
                array_shift($tool_calls);
                $response['choices'][0]['message']['tool_calls'] = $tool_calls;
            }
            $function_calling = sb_open_ai_function_calling($response, sb_isset($query, 'tools'), $conversation_id);
            if ($function_calling) {

                // Function calling response
                if ($function_calling[0] == 'sb-human-takeover') {
                    $response = 'sb-human-takeover';
                } else if ($function_calling[2] == 'sb-ignore-call') {
                    $SB_OPEN_AI_RECURSION_CHECK_2 = true;
                    return sb_open_ai_message(is_string($message) ? $message : sb_isset($message, 'user_prompt', $message), $max_tokens, $model, $conversation_id, $extra);
                } else if ($chat_model) {
                    unset($query['tools']);
                    if ($is_embeddings) {
                        array_shift($query_messages);
                    }
                    if ($function_calling[0] == 'sb-shortcode') {
                        $query_messages = array_slice($query_messages, -5);
                        $button_text = sb_('More details');
                        array_unshift($query_messages, ['role' => 'developer', 'content' => 'If the last user message is about showing products that meet the user criteria format the response using the following shortcode and replace the strings like {{id}} with the correct values: [slider image-1="{{image}}" header-1="{{title}}" description-1="{{description}}..." link-1="{{url}}" link-text-1="' . $button_text . '" extra-1="{{price}}" image-2="{{image}}" header-2="{{title}}" description-2="{{description}}..." link-2="{{url}}" link-text-2="' . $button_text . '" extra-2="{{price}}" image-3="{{image}}" header-3="{{title}}" description-3="{{description}}..." link-3="{{url}}" link-text-3="' . $button_text . '" extra-3="{{price}}"]. If your response include only one product, use this shortcode: [card image="{{image}}" header="{{title}}" description="{{description}}..." link="{{link}}" link-text="' . $button_text . '" extra="{{price}}"]. If the response contains image links show the images with the shortcode [slider-images images="URL,URL,URL"].']);
                    }
                    if ($function_calling[0] == 'payload') {
                        $payload = array_merge($payload, $function_calling[3]);
                    }
                    $tool_calls = $tool_calls[0];
                    array_push($query_messages, $response_message, ['role' => 'tool', 'content' => json_encode($function_calling[2], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE), 'tool_call_id' => $tool_calls['id']]);
                    $query['messages'] = $query_messages;
                    $response = sb_open_ai_curl('chat/completions', $query, 'POST', $conversation_id);
                    if (isset($response['error'])) {
                        return [false, $response];
                    }
                    if (!empty($response['choices'])) {
                        $response_message_content = sb_isset($response['choices'][0], 'message', [])['content'];
                        if ($function_calling[0] == 'sb-shortcode') {
                            if (strpos($response_message_content, '[slider ') || strpos($response_message_content, '[card ') || strpos($response_message_content, '[slider-images ')) {
                                $response_message_content_shortcode = sb_get_shortcode($response_message_content, false);
                                if (!empty($response_message_content_shortcode)) {
                                    $message_ = str_replace($response_message_content_shortcode[0]['shortcode'], '', $response_message_content);
                                    $message_ = str_replace(': .', '.', preg_replace('/\s+/', ' ', $message_));
                                    if (substr($message_, -1) === '.') {
                                        $message_ = substr($message_, 0, -1);
                                    }
                                    $message_ = trim($message_);
                                    sb_send_message(sb_get_bot_id(), $conversation_id, $message_);
                                    sb_messaging_platforms_send_message($message_, $conversation_id);
                                    $response_message_content = $response_message_content_shortcode[0]['shortcode'];
                                }
                            }
                        } else {
                            $response_message_content = sb_open_ai_text_formatting($response_message_content);
                        }
                    }
                    $function_calling = false;
                }
            } else if ($flows_structured_output) {

                // Flows structured output response
                $user_data = empty($tool_calls) ? (substr($response_message_content, 0, 2) == '{"' ? json_decode($response_message_content, true) : []) : json_decode(sb_isset($tool_calls[0]['function'], 'arguments', '{}'), true);
                $block = sb_flows_get_by_string($flows_structured_output_string);
                $required_missing = '';
                foreach ($block['details'] as $detail) {
                    if (empty($user_data[$detail[0]]) || $user_data[$detail[0]] == 'unknown') {
                        if ($detail[2]) {
                            $required_missing .= sb_string_slug($detail[0], 'string') . ', ';
                        } else {
                            $user_data[$detail[0]] = sb_is_agent() ? '' : ($detail[0] == 'email' ? sb_get_active_user()['email'] : sb_get_user_extra($user_id, $detail[0]));
                        }
                    }
                }
                if (empty($required_missing)) {
                    if (!sb_is_agent()) {
                        $full_name = sb_isset($user_data, 'full_name');
                        if ($full_name) {
                            $full_name = sb_split_name($full_name);
                            $user_data['first_name'] = $full_name[0];
                            $user_data['last_name'] = $full_name[1];
                            unset($user_data['full_name']);
                        }
                        sb_update_user(sb_get_active_user_ID(), $user_data, $user_data, true, true);
                    }
                    $payload['flow_end_so'] = true;
                    if ($SB_OPEN_AI_PLAYGROUND !== null) {
                        $SB_OPEN_AI_PLAYGROUND['payload'] = ['flow_end_so' => true];
                    }
                    $next_response = sb_flows_get_open_ai_message_response($block['index'][0], $block['index'][1], $block['index'][2], $block['index'][3], $payload);
                    if ($next_response[0] !== false) {
                        $response_message_content = $next_response[0];
                        $embeddings_language = sb_open_ai_embeddings_language();
                        if ($language && !empty($embeddings_language) && !in_array($language, $embeddings_language)) {
                            $translation = sb_google_translate([$response_message_content], $language, $token);
                            if (!empty($translation[0])) {
                                $response_message_content = $translation[0][0];
                            }
                        }
                    }
                    $payload = array_merge($payload, $next_response[1]);
                } else {
                    $required_missing = 'Rewrite the following text' . ($language ? ' and translate it to "' . strtoupper($language) . '" language' : '') . ': "What is your ' . substr($required_missing, 0, -2) . '"?';
                    $response_message_content = sb_isset(sb_open_ai_message($required_missing, false, false, false, 'rewrite'), 1, $required_missing);
                }
            }
            if ($chat_model && $response_message_content && strpos($response_message_content, '[action ') !== false && !$is_smart_reply && !$is_rewrite && !$is_google_search && !$is_scraping) {

                // Action response
                $action = sb_flows_execute($response_message_content, $messages, $language, $conversation_id);
                $response = $action[0];
                $client_side_payload = array_merge($client_side_payload, $action[1]);
                $attachments_response = array_merge($attachments_response, $action[2]);
                $payload = array_merge($payload, ['action' => $action[3]['shortcode']]);
            } else if (sb_isset($function_calling, 0) != 'sb-shortcode') {

                // Normal response
                $response = sb_open_ai_text_formatting($chat_model ? $response_message_content : $response['choices'][0]['text']);
            }
        } else {
            if (isset($response['error'])) {
                return [false, $response];
            } else {
                $response = false;
            }
        }
    }
    
    // ✅ FUZZY LOGIC: Use intelligent quality checking instead of simple validation
    $user_prompt = sb_isset($message, 'user_prompt', $message);
    // Ensure user_prompt is a string for quality checking
    if (is_array($user_prompt) && isset($user_prompt['user_prompt'])) {
        $user_prompt = $user_prompt['user_prompt'];
    } else if (is_array($user_prompt)) {
        $user_prompt = is_string($message) ? $message : '';
    }
    list($is_quality_response, $quality_score, $quality_reasons) = sb_ai_response_quality_check($response, $user_prompt);
    $unknow_answer = !$is_quality_response;
    
    if (!$is_quality_response && sb_is_debug()) {
        error_log("🧠 [OPENAI] Low quality response detected - Score: {$quality_score}/100");
        error_log("🧠 [OPENAI] Quality issues: " . json_encode($quality_reasons));
        
        // Log whether auto or manual mode will be used
        if ($human_takeover_active) {
            if ($human_takeover_settings['auto']) {
                error_log("🔄 [OPENAI] Auto mode enabled - will trigger immediate human takeover if conditions met");
            } else {
                error_log("💬 [OPENAI] Manual mode enabled - will show confirmation chips to user if conditions met");
            }
        }
    }

    // Human Takeover and Google Search
    if (!$is_rewrite && !$is_scraping) {
        if ($is_smart_reply) {
            return $response && !$unknow_answer ? [true, $response, $token, $extra_response, $SB_OPEN_AI_PLAYGROUND, $client_side_payload, $attachments_response, $payload] : [false, false];
        }
        $message_ = sb_isset($message, 'user_prompt', $message);
        // Ensure message_ is a string for strlen()
        if (is_array($message_)) {
            if (isset($message_['user_prompt'])) {
                $message_ = $message_['user_prompt'];
            } else {
                $message_ = is_string($message) ? $message : '';
            }
        } else if (!is_string($message_)) {
            $message_ = (string) $message_;
        }
        if (empty($SB_OPEN_AI_RECURSION_CHECK) && !$is_google_search && $unknow_answer && strlen($message_) > 4) {
            $google_search_settings = sb_get_setting('dialogflow-google-search');
            $SB_OPEN_AI_RECURSION_CHECK = true;
            if (sb_isset($google_search_settings, 'dialogflow-google-search-active')) {
                $google_search_response = sb_isset(sb_get('https://www.googleapis.com/customsearch/v1?key=' . $google_search_settings['dialogflow-google-search-key'] . '&cx=' . $google_search_settings['dialogflow-google-search-id'] . '&q=' . urlencode($message_), true), 'items');
                if (!empty($google_search_response)) {
                    $limiter = 0;
                    $google_search_page_response_text = '';
                    for ($i = 0; $i < count($google_search_response); $i++) {
                        $google_search_page_response = sb_open_ai_html_to_paragraphs(sb_isset($google_search_response[$i], 'link'));
                        if ($google_search_page_response[1] == 200) {
                            $google_search_page_response_text .= ($limiter ? PHP_EOL . '--------------------------------------------------------------------------------' . PHP_EOL : '') . implode(PHP_EOL . ' ' . PHP_EOL, array_column($google_search_page_response[0], 0));
                            $limiter++;
                            if ($limiter > 4) {
                                break;
                            }
                        }
                    }
                    $google_search_response = sb_open_ai_message(['context' => trim($google_search_page_response_text), 'user_prompt' => $message_], false, false, false, 'embeddings-search');
                    if ($google_search_response[0] && !empty($google_search_response[1]) && empty($google_search_response[5]['unknow_answer'])) {
                        $response = $google_search_response[1];
                        $unknow_answer = false;
                    }
                }
            }
        }
        $human_request = $response == 'sb-human-takeover';
        $human_takeover = !$is_embeddings && !$dialogflow_active && $human_takeover_active && ($human_request || ($unknow_answer && ((strlen($message) > 3 && strpos($message, ' ')) || strlen($message) > 10)));
        
        // ✅ Check if human takeover should be suppressed (user already chose AI from choice chips)
        $suppress_takeover = sb_isset($extra, 'suppress_human_takeover');
        
        if ($human_takeover && $conversation_id && !$suppress_takeover) {
            if (!$is_human_takeover) {
                if (sb_isset($extra, 'messaging-app') == 'em') {
                    return [true, sb_dialogflow_human_takeover($conversation_id), $token, true];
                }
                // Pass the original user message to check if they explicitly requested human
                $human_takeover = sb_chatbot_human_takeover($conversation_id, $human_takeover_settings, isset($message_) ? $message_ : $message);
                return [true, $human_takeover[0], $token, $human_takeover[1]];
            }
            return [true, '', $token];
        }
        if ($human_request && $is_human_takeover) {
            $response = $human_takeover_settings['message_fallback'];
            $payload['human-takeover-message-fallback'] = true;
            if ($is_embeddings) {
                $extra_response = 'skip-references';
            }
        } else if (!$response && empty($payload)) {
            $response = $dialogflow_active || $is_embeddings ? false : sb_t(sb_isset($settings, 'open-ai-fallback-message', 'Sorry, I didn\'t get that. Can you rephrase?'), $language);
        } else if (!$dialogflow_active && $is_human_takeover && $unknow_answer) {
            $response = false;
        }
    }

    // Response
    if ($response || !empty($payload)) {
        // Log OpenAI response (skip for internal operations)
        if (!$is_embeddings && !$is_rewrite && !$is_smart_reply && !$is_google_search && !$is_scraping && $conversation_id && $response) {
            $response_preview = strlen($response) > 100 ? substr($response, 0, 100) . '...' : $response;
            sb_chatbot_log("✅ [OPENAI AI] Response: \"{$response_preview}\" | conv:{$conversation_id}");
        }
        
        if ($conversation_id && !$is_embeddings && !$is_rewrite && !$is_scraping && !empty($response) && !$dialogflow_active) {
            sb_send_message(sb_get_bot_id(), $conversation_id, $response, $attachments_response, $conversation_status_code, $payload);
            sb_webhooks('SBOpenAIMessage', ['response' => $response, 'message' => $message, 'conversation_id' => $conversation_id]);
        }
        if ($unknow_answer) {
            $client_side_payload['unknow_answer'] = true;
        }
        return [true, $response, $token, $extra_response, $SB_OPEN_AI_PLAYGROUND, $client_side_payload, $attachments_response, $payload];
    }
    return [$is_embedding_response, $response];
}

function sb_open_ai_user_expressions($message) {
    $settings = sb_get_setting('open-ai');
    $response = sb_open_ai_curl('chat/completions', ['messages' => [['role' => 'user', 'content' => 'Create a numbered list of minimum 5 variants of this sentence and only return the list. Change all the words with another word: """' . $message . '""""']], 'model' => sb_open_ai_get_gpt_model(), 'max_tokens' => 200, 'temperature' => floatval(sb_isset($settings, 'open-ai-temperature', 1)), 'presence_penalty' => floatval(sb_isset($settings, 'open-ai-presence-penalty', 0)), 'frequency_penalty' => floatval(sb_isset($settings, 'open-ai-frequency-penalty', 0))]);
    $error = sb_isset($response, 'error');
    $choices = sb_isset($response, 'choices');
    if ($choices) {
        $choices = explode("\n", trim($choices[0]['message']['content']));
        for ($i = 0; $i < count($choices); $i++) {
            $expression = trim($choices[$i]);
            if (in_array(substr($expression, 0, 2), [($i + 1) . '.', ($i + 1) . ')'])) {
                $expression = trim(substr($expression, 2));
            }
            if (substr($expression, 0, 1) === '.') {
                $expression = trim(substr($expression, 1));
            }
            $choices[$i] = $expression;
        }
        return $choices;
    } else if ($error) {
        return sb_error($error['type'], 'sb_open_ai_user_expressions', $error['message']);
    }
    return $response;
}

function sb_open_ai_user_expressions_intents() {
    $intents = sb_dialogflow_get_intents();
    $response = 0;
    $history = sb_get_external_setting('open-ai-intents-history', []);
    for ($i = 0; $i < count($intents); $i++) {
        $intent_name = substr($intents[$i]['name'], strripos($intents[$i]['name'], '/') + 1);
        if (in_array(sb_isset($intents[$i], 'action'), ['input.unknown', 'input.welcome']) || in_array($intent_name, $history)) {
            continue;
        }
        $messages = [];
        $training_phrases = $intents[$i]['trainingPhrases'];
        for ($j = 0; $j < count($training_phrases); $j++) {
            $parts = $training_phrases[$j]['parts'];
            $message = '';
            for ($y = 0; $y < count($parts); $y++) {
                $message .= $parts[$y]['text'];
            }
            array_push($messages, strtolower($message));
        }
        $count = count($messages) > 5 ? 5 : count($messages);
        $user_expressions_final = [];
        for ($j = 0; $j < $count; $j++) {
            if (strlen($messages[$j]) > 5) {
                $user_expressions = sb_open_ai_user_expressions($messages[$j]);
                for ($y = 0; $y < count($user_expressions); $y++) {
                    $expression = $user_expressions[$y];
                    if (!in_array(strtolower($expression), $messages) && strlen($expression) > 4)
                        array_push($user_expressions_final, $expression);
                }
            }
        }
        if (count($user_expressions_final)) {
            if (sb_dialogflow_update_intent($intents[$i], $user_expressions_final) === true) {
                array_push($history, $intent_name);
                sb_save_external_setting('open-ai-intents-history', $history);
            } else
                $response++;
        }
    }
    return $response === 0 ? true : $response;
}

function sb_open_ai_smart_reply($message, $conversation_id) {
    $response = sb_open_ai_message($message, false, sb_open_ai_get_gpt_model(), $conversation_id, ['smart_reply' => true]);
    $suggestions = [];
    if (sb_is_error($response) || isset($response[1]) && sb_isset($response[1], 'error')) {
        return sb_error('openai-error', 'sb_open_ai_smart_reply', $response, true);
    }
    for ($i = 0; $i < count($response); $i++) {
        if ($response[$i] && !is_bool($response[$i])) {
            $suggestion = is_string($response[$i]) ? $response[$i] : sb_isset(sb_isset($response[$i], 'message'), 'content');
            if (!in_array($suggestion, $suggestions) && strlen($suggestion) > 2) {
                array_push($suggestions, $suggestion);
            }
        }
    }
    return ['suggestions' => $suggestions];
}

function sb_open_ai_spelling_correction($message) {
    if (strlen($message) < 2) {
        return $message;
    }
    $message_original = $message;
    $skip = [];
    $text_formatting = [];
    $regexes = [['/`[\S\s]*?`/', 0], ['/\b(?:(?:https?|ftp):\/\/|www\.)[-a-z0-9+&@#\/%?=~_|!:,.;]*[-a-z0-9+&@#\/%=~_|]/i', PREG_PATTERN_ORDER]];
    $index = 0;
    for ($i = 0; $i < count($regexes); $i++) {
        preg_match_all($regexes[$i][0], $message, $skip_sub, $regexes[$i][1]);
        $skip_sub = $skip_sub[0];
        for ($j = 0; $j < count($skip_sub); $j++) {
            $message = str_replace($skip_sub[$j], '{{' . $index . '}}', $message);
            array_push($skip, $skip_sub[$j]);
            $index++;
        }
    }
    if ($message == '{{0}}') {
        return $message_original;
    }
    $regexes = ['/\*(.*?)\*/', '/__(.*?)__/', '/~(.*?)~/', '/```(.*?)```/', '/`(.*?)`/'];
    for ($i = 0; $i < count($regexes); $i++) {
        $values = [];
        if (preg_match_all($regexes[$i], $message, $values)) {
            for ($j = 0; $j < count($values[0]); $j++) {
                $message = str_replace($values[0][$j], $values[1][$j], $message);
                array_push($text_formatting, [$values[0][$j], $values[1][$j]]);
            }
        }
    }
    $shortcode = sb_get_shortcode($message);
    if (!empty($shortcode)) {
        $message = str_replace($shortcode[0]['shortcode'], 'shortcode', $message);
    }
    if ($message && $message != 'shortcode') {
        $model = sb_open_ai_get_gpt_model();
        $response = sb_open_ai_curl('chat/completions', ['model' => $model, 'messages' => [['role' => 'user', 'content' => 'Fix spelling mistakes of the following text, return only the corrected version, or the original if none, never add comments, and do not remove text markdown: "' . $message . '"']]]);
        $error = sb_isset($response, 'error');
        if ($response && isset($response['choices']) && count($response['choices'])) {
            $response = $response['choices'][0]['message']['content'];
            $response = sb_open_ai_is_valid($response) && strlen($response) > (strlen($message) * 0.5) ? $response : $message;
            if (count($skip) != substr_count($response, '{{')) {
                return $message_original;
            }
            for ($i = 0; $i < count($skip); $i++) {
                $response = str_replace('{{' . $i . '}}', $skip[$i], $response);
            }
            for ($i = 0; $i < count($text_formatting); $i++) {
                $response = str_replace($text_formatting[$i][1], $text_formatting[$i][0], $response);
            }
            $response = sb_open_ai_text_formatting($response);
            return empty($shortcode) ? $response : str_replace('shortcode', $shortcode[0]['shortcode'], $response);
        } else if ($error) {
            sb_error($error['type'], 'sb_open_ai_spelling_correction', $error['message'], true);
        }
    }
    return $message_original;
}

function sb_open_ai_text_formatting($message) {
    if (empty($message)) {
        return $message;
    }
    $message = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', function ($matches) {
        return $matches[2] . '#sb-' . str_replace(' ', '--', $matches[1]);
    }, str_replace(['**', '- *'], ['*', "\n*"], $message));
    $message = preg_replace('/mailto:([^#]+)#sb-.*?/', '', $message);
    $message = str_replace(['```html', '```php', '```css', '```js', '```javascript', '```c++', '```sql', '```plaintext', '```nginx', '```bash'], '```', $message);
    if (strpos($message, '- ') || (strpos($message, '1. ') !== false && strpos($message, '2. ') !== false) || (strpos($message, '### ') || strpos($message, '#### '))) {
        $rows = preg_split("/\r\n|\n|\r/", $message);
        $message = '';
        $is_list = false;
        for ($i = 0; $i < count($rows); $i++) {
            $row = $rows[$i];
            if (!empty(trim($row))) {
                for ($j = 1; $j < 30; $j++) {
                    $row = str_replace('     ' . $j . '. ', '  - ', $row);
                }
                $row = str_replace(['     - ', '    - ', '   - '], '  - ', $row);
                $is_line = strpos($row, '- ') === 0 || strpos($row, ' - ') === 0;
                $is_inner = strpos($row, '  - ') === 0;
                if ($is_line || $is_inner || (in_array(strpos($row, '. '), [1, 2]) && is_numeric(substr($row, 0, 1)))) {
                    $row = trim(str_replace([',', '"', ':', '[', ']'], ['\,', '\'', '\:', '', ''], substr($row, $is_inner ? 4 : 2)));
                    if ($row[0] == '.') {
                        $row = substr($row, 1);
                    }
                    if ($is_inner) {
                        $row = '- ' . $row;
                    }
                    if (!$is_list) {
                        $message .= '[list' . ($is_line ? '' : ' numeric="true"') . ' values="' . $row . PHP_EOL;
                        $is_list = true;
                    } else {
                        $message .= ',' . $row . PHP_EOL;
                    }
                    $row_next = isset($rows[$i + 1]) ? trim($rows[$i + 1]) : false;
                    if ((!$is_list || strpos($row, '*:')) && $row_next && $row_next[0] != '-' && !(is_numeric($row_next[0]) && $row_next[1] == '.')) {
                        $rows[$i + 1] = '  - ' . $row_next;
                    }
                } else {
                    if (strpos($row, '### ') === 0 || strpos($row, '#### ') === 0) {
                        $row = '*' . trim(str_replace('#', '', str_replace('*', '', $row))) . '*' . (empty($rows[$i + 1]) ? '' : PHP_EOL);
                    }
                    if ($is_list && strpos($row, '   ') !== 0) {
                        $message = $message . '"]' . (preg_match('/^\n/', $row) === 1 ? '' : PHP_EOL) . $row . PHP_EOL;
                        $is_list = false;
                    } else {
                        $message .= ($is_list ? str_replace([',', '"', ':'], ['\,', '\'', '\:'], $row) : $row) . (strpos($row, '```') !== false ? '' : PHP_EOL);
                    }
                }
            } else if (!$is_list) {
                $message .= PHP_EOL . PHP_EOL;
            }
        }
        if ($is_list) {
            $message = $message . '"]';
        }
    }
    $rows = preg_split("/\r\n|\n|\r/", $message);
    $message = '';
    $is_open = false;
    $is_open_2 = false;
    for ($i = 0; $i < count($rows); $i++) {
        if (strpos($rows[$i], '```') !== false && $i) {
            if (!$is_open) {
                if (!empty($rows[$i - 1])) {
                    $rows[$i - 1] .= PHP_EOL;
                } else if ($i > 1 && empty($rows[$i - 2])) {
                    $rows[$i - 2] = '{S}';
                }
            } else {
                if (empty($rows[$i + 1])) {
                    $rows[$i + 1] = '{S}';
                    if (isset($rows[$i + 2]) && empty($rows[$i + 2])) {
                        $rows[$i + 2] = '{S}';
                    }
                }
            }
            $is_open = !$is_open;
        } else {
            if (!$is_open_2 && sb_is_rich_message($rows[$i])) {
                if (!empty($rows[$i - 1])) {
                    $rows[$i - 1] .= PHP_EOL;
                } else if ($i > 1 && empty($rows[$i - 2])) {
                    $rows[$i - 2] = '{S}';
                }
                $is_open_2 = true;
            }
            if ($is_open_2 && strpos($rows[$i], ']')) {
                if (empty($rows[$i + 1])) {
                    $rows[$i + 1] = '{S}';
                    if (isset($rows[$i + 2]) && empty($rows[$i + 2])) {
                        $rows[$i + 2] = '{S}';
                    }
                }
                $is_open_2 = false;
            }
        }
    }
    for ($i = 0; $i < count($rows); $i++) {
        if (strpos($rows[$i], '{S}') === false) {
            $message .= $rows[$i] . PHP_EOL;
        }
    }
    $message = str_replace('```,', '```' . PHP_EOL . ',', $message);
    while (in_array(mb_substr($message, 0, 1), ["\n", "\r", '\\n', '\\', ',', ':', '?', '!', '"', '”', '\''])) {
        $message = mb_substr($message, 1);
    }
    while (in_array(mb_substr($message, -1), ["\n", "\r", '\\n', '\\', ',', ':', '”', '\''])) {
        $message = mb_substr($message, 0, -1);
    }
    while (strpos($message, "\n ")) {
        $message = str_replace("\n ", "\n", $message);
    }
    if (!strpos(mb_substr($message, 0, -5), '"')) {
        while (mb_substr($message, -1) == '"') {
            $message = mb_substr($message, 0, -1);
        }
    }
    while (mb_substr($message, -1) == '"' && substr_count($message, '"') % 2 != 0) {
        $message = mb_substr($message, 0, -1);
    }
    if (mb_substr($message, 0, 2) == 'n ') {
        $message = mb_substr($message, 2);
    }
    if (preg_match('/(\|[^\r\n]+\|)(?:\r?\n\|[-:|]+)((?:\r?\n\|[^\r\n]+\|)+)/s', $message, $matches)) {
        $table = $matches[0];
        $lines = explode("\n", $table);
        $header = [];
        $values = [];
        foreach ($lines as $index => $line) {
            $columns = array_map('trim', explode('|', trim($line, '|')));
            if ($index == 0) {
                $header = $columns;
            } elseif ($index > 1 && !empty($columns)) {
                $values[] = implode(':', $columns);
            }
        }
        $header = implode(', ', $header);
        $values = implode(',', $values);
        $message = trim(str_replace($table, PHP_EOL . PHP_EOL . '[table header="' . $header . '" values="' . $values . '"]' . PHP_EOL . PHP_EOL, $message));
    }
    return trim(str_replace(['The fixed text is:', '(with correct punctuation)', 'Fix: ', 'Fixed: ', 'Corrected text:', 'A:', 'Answer: ', 'Question:', 'Fixed text:'], '', $message));
}

function sb_open_ai_is_valid($message) {
    return $message ? ($message == 'I don\'t know.' || $message == 'I don\'t know' || substr($message, -9) == 'don\'t know' || substr($message, -10) == 'don\'t know.' ? false : preg_match('/(Non lo so.|Bilmiyorum.|не знаю|Tôi không biết.|我不知道。|Jeg vet ikke.|Nie wiem.|Nu știu.|ne vem|nuk e di.|не знам.|Abdi henteu terang.|jag vet inte.|ฉันไม่รู้.|hindi ko alam.|Я не знаю.|ja neviem.|わからない。|არ ვიცი.|모르겠습니다.|aš nežinau.|не знам.|Би мэдэхгүй.|saya tak tahu.|ကျွန်တော်မသိပါ။|Ik weet het niet.|Je ne sais pas.|չգիտեմ։|لا أعرف.|аз не знам|Não sei.|Nevím.|Jeg ved det ikke.|Δεν ξέρω.|No sé.|ma ei tea.|من نمی دانم.|En tiedä.|אני לא יודע.|मुझें नहीं पता।|ne znam|Nem tudom.|Aku tidak tahu.|Ég veit það ekki.|Ich weiß nicht.|I can\'t help|I can\'t assist with that|provide real-time|Sorry, as an AI model|don\'t have access to real-time|don\'t have real-time|can\'t access the internet or real-time|provide real-time information|access to real-time|don\'t have access to real-time|not included in the context|sb-human-takeover|provide more context|provide a valid text|What was that|I didn\'t get that|I don\'t understand|no text provided|provide the text|I cannot provide|I don\'t have access|I don\'t have any|As a language model|I do not have the capability|I do not have access|modelo de lenguaje de IA|no tengo acceso|no tinc accés|En tant qu\'IA|je n\'ai pas d\'accès|en tant qu\'intelligence artificielle|je n\'ai pas accès|programme d\'IA|স্মার্ট AI কম্পিউটার প্রোগ্রাম|আমি একটি AI|আমি জানি না|我無法回答未來的活動|AI 語言模型|我無法提供|作為AI|我無法得知|作為一名AI|我無法預測|作为AI|我没有未来预测的功能|作為一個AI|我無法預測未來|作为一个AI|我无法预测|我不具备预测|我作为一个人工智能|Как виртуальный помощник|я не могу предоставить|как AI-ассистента|Как ИИ|Как искусственный интеллект|я не имею доступа|я не могу ответить|я не могу предсказать|como um modelo de linguagem|eu não tenho informações|sou um assistente de linguagem|Não tenho acesso|modelo de idioma de AI|não é capaz de fornecer|não tenho a capacidade|como modelo de linguagem de IA|como uma AI|não tenho um|como modelo de linguagem de inteligência artificial|como modelo de linguagem AI|não sou capaz|poiché sono un modello linguistico|non posso fornire informazioni|in quanto intelligenza artificiale|non ho la capacità|non sono in grado|non ho la possibilità|non posso dare|non posso fare previsioni|non posso predire|in quanto sono un\'Intelligenza Artificiale|Come assistente digitale|come assistente virtuale|Si një AI|nuk mund të parashikoj|Si inteligjencë artificiale|nuk kam informacion|Nuk mund të jap parashikime|nuk mund të parashikoj|لا يمكنني توفير|نموذجًا لغة|لا يمكنني التنبؤ|AI भाषा मॉडल हूँ|मैं एक AI|मुझे इसकी जानकारी नहीं है|मैं आपको बता नहीं सकती|AI सहायक|मेरे पास भविष्य के बारे में कोई जानकारी नहीं है|का पता नहीं है|не мога да|Като AI|не разполагам с|нямам достъп|ne mogu pratiti|Nisam u mogućnosti|nisam sposoban|ne mogu prikazivati|ne mogu ti dati|ne mogu pružiti|nemam pristup|nemam sposobnosti|nemam trenutne informacije|nemam sposobnost|ne mogu s preciznošću|nemůžu předpovídat|nemohu s jistotou|Jako AI|nemohu předpovídat|nemohu s jistotou znát|Jako umělá inteligence|nemám informace|nemohu predikovat|Jako NLP AI|nemohu předvídat|nedokážu předvídat|nemám schopnost|som AI|som en AI|har jeg ikke adgang|Jeg kan desværre ikke besvare|jeg ikke har adgang|kan jeg ikke give|jeg har ikke|har jeg ikke mulighed|Jeg er en AI og har ikke|har jeg ikke evnen|Jeg kan desværre ikke hjælpe med|jeg kan ikke svare|Som sprog AI|jeg ikke i stand)/i', $message) !== 1) : false;
}

function sb_open_ai_upload($path, $post_fields = []) {
    return sb_curl('https://api.openai.com/v1/files', array_merge(['file' => new CurlFile($path, 'application/json')], $post_fields), ['Content-Type: multipart/form-data', 'Authorization: Bearer ' . sb_open_ai_key()], 'UPLOAD', 30);
}

function sb_open_ai_file_training($url) {
    $response = sb_open_ai_source_file_to_paragraphs($url);
    sb_file_delete($url);
    return is_array($response) ? sb_open_ai_embeddings_generate($response, $url) : $response;
}

function sb_open_ai_url_training($url) {
    $response = sb_open_ai_html_to_paragraphs($url);
    $embedding_urls = sb_open_ai_get_training_source_names();
    if ($response[1] != 200) {
        return [false, 'http-error-' . $response[1], 'The URL ' . $url . ' returned a ' . $response[1] . ' error: ' . PHP_EOL . strip_tags(preg_replace('/(<(script|style)\b[^>]*>).*?(<\/\2>)/is', "", $response[0]))];
    }
    if (in_array(rtrim($url, '/'), $embedding_urls) || in_array($url . '/', $embedding_urls)) {
        return [true];
    }
    if (empty($response[0])) {
        return [false, 'The page at ' . $url . ' has not content or is not accessible.'];
    }
    return is_array($response) ? sb_open_ai_embeddings_generate($response[0], $url) : $response;
}

function sb_open_ai_qea_training($questions_answers, $language = false, $reset = false, $update_index = false) {
    $db_embeddings = $reset ? [] : sb_get_external_setting('embedding-texts', []);
    $db_embeddings_questions = $reset ? [] : array_column($db_embeddings, 0);
    $questions_answers_to_save = $reset ? [] : $db_embeddings;
    $embeddings = [];
    $set_data_null_keys = ['transcript', 'transcript_email', 'human_takeover', 'archive_conversation'];
    for ($i = 0; $i < count($db_embeddings); $i++) {
        $db_embeddings[$i] = [$db_embeddings[$i][0], $db_embeddings[$i][1], sb_isset($db_embeddings[$i], 6)];
    }

    // Update an existing question and answer
    if ($update_index !== false && $update_index !== '') {
        $db_embeddings[$update_index] = [$questions_answers[0], $questions_answers[1], sb_isset($questions_answers, 6)];
        $questions_answers_to_save[$update_index] = $questions_answers;
        $questions_answers = [];
    }

    // Update embeddings and questions
    for ($i = 0; $i < count($questions_answers); $i++) {
        $questions = [];
        if (!empty($questions_answers[$i][0])) {
            if (isset($questions_answers[$i][5]) && !is_array($questions_answers[$i][5])) {
                $questions_answers[$i][5] = [];
            }
            if (count(sb_isset($questions_answers[$i], 6, [])) == 1 && !$questions_answers[$i][6][0][1] && !in_array($questions_answers[$i][6][0][0], $set_data_null_keys)) {
                $questions_answers[$i][6] = [];
            }
            for ($j = 0; $j < count($questions_answers[$i][0]); $j++) {
                if (!in_array($questions_answers[$i][0][$j], $db_embeddings_questions)) {
                    $questions_answers[$i][1] = str_replace('..', '.', $questions_answers[$i][1], $questions_answers[$i][1]);
                    array_push($questions, $questions_answers[$i][0][$j]);
                }
            }
            array_push($questions_answers_to_save, $questions_answers[$i]);
            array_push($db_embeddings, [$questions, $questions_answers[$i][1], $language, sb_isset($questions_answers[$i], 6)]);
        }
    }
    for ($i = 0; $i < count($db_embeddings); $i++) {
        for ($j = 0; $j < count($db_embeddings[$i][0]); $j++) {
            $extra = [];
            if (!empty($db_embeddings[$i][3])) {
                foreach ($db_embeddings[$i][3] as $value) {
                    if ($value[1] || in_array($value[0], $set_data_null_keys)) {
                        $extra['set_data'][$value[0]] = $value[1];
                    }
                }
            }
            $question = trim($db_embeddings[$i][0][$j]);
            array_push($embeddings, [[$question, $db_embeddings[$i][1]], sb_isset($db_embeddings[$i], 2, ''), 'qea', $extra ? $extra : false]);
        }
    }

    // Delete embeddings of deleted or updated questions
    $files_names = sb_isset(sb_get_external_setting('embedding-sources'), 'sb-database', []);
    for ($i = 0; $i < count($files_names); $i++) {
        $file_path = sb_open_ai_embeddings_get_file($files_names[$i]);
        if (file_exists($file_path)) {
            $embeddings_file = json_decode(file_get_contents($file_path), true);
            $embeddings_file_final = [];
            $is_updated = false;
            for ($j = 0; $j < count($embeddings_file); $j++) {
                $is_deleted = true;
                for ($y = 0; $y < count($embeddings); $y++) {
                    if (trim($embeddings_file[$j]['text']) == trim(is_string($embeddings[$y][0]) ? $embeddings[$y][0] : $embeddings[$y][0][0]) && json_encode(sb_isset($embeddings_file[$j], 'extra')) == json_encode(sb_isset($embeddings[$y], 3))) {
                        $is_deleted = false;
                        break;
                    }
                }
                if (!$is_deleted) {
                    array_push($embeddings_file_final, $embeddings_file[$j]);
                } else {
                    $is_updated = true;
                }
            }
            if ($is_updated) {
                if (count($embeddings_file_final)) {
                    sb_file($file_path, json_encode($embeddings_file_final, JSON_UNESCAPED_UNICODE));
                } else {
                    sb_file_delete($file_path);
                }
            }
        }
    }
    sb_save_external_setting('embedding-texts', $questions_answers_to_save);
    $response = sb_open_ai_embeddings_generate($embeddings, 'sb-database');
    return $response[0] ? true : $response;
}

function sb_open_ai_articles_training() {
    $paragraphs = [];
    $articles = sb_get_articles(false, false, true, false, 'all');
    for ($i = 0; $i < count($articles); $i++) {
        array_push($paragraphs, [strip_tags($articles[$i]['title'] . ' ' . $articles[$i]['content']), sb_isset($articles[$i], 'language'), 'article-' . $articles[$i]['id']]);
    }
    return count($paragraphs) ? sb_open_ai_embeddings_generate($paragraphs, 'sb-articles') : true;
}

function sb_open_ai_conversations_training() {
    $last_check = explode('|', sb_get_external_setting('open-ai-embeddings-conversations', '2017-01-01 01:00:00|0'));
    $last_check_unix = strtotime($last_check[0]);
    $count_conversations = $last_check[1];
    $conversations = sb_db_get('SELECT conversation_id, creation_time FROM sb_messages WHERE creation_time > "' . $last_check[0] . '" GROUP BY conversation_id', false);
    $paragraphs = [];
    if ($conversations) {
        $bot_id = sb_get_bot_id();
        $agent_ids = sb_get_agents_ids();
        $language = sb_open_ai_embeddings_language();
        if (empty($language)) {
            $language = sb_get_user_language($agent_ids[0]);
        } else {
            $language = $language[0];
        }
        for ($i = 0; $i < count($conversations); $i++) {
            $conversation_id = $conversations[$i]['conversation_id'];
            $messages = sb_db_get('SELECT user_id, message, payload FROM sb_messages WHERE conversation_id = ' . $conversation_id . ' AND message != "" AND creation_time > "' . $last_check[0] . '" ORDER BY id ASC', false);
            $messages_final = [];
            $count = count($messages);
            for ($j = 0; $j < $count; $j++) {
                $user_id = $messages[$j]['user_id'];
                $is_agent = in_array($user_id, $agent_ids);
                if (strlen($messages[$j]['message']) < 3 || !strpos($messages[$j]['message'], ' ') || ($user_id == $bot_id) || (!$is_agent && $j < ($count - 2) && $messages[$j + 1]['user_id'] == $bot_id && !in_array($messages[$j + 2]['user_id'], $agent_ids)) && (!isset($messages[$j + 3]) || !strpos($messages[$j + 3]['payload'], 'sb-human-takeover'))) {
                    continue;
                }
                array_push($messages_final, [$is_agent, $messages[$j]]);
            }
            for ($j = count($messages_final) - 1; $j > -1; $j--) {
                if (!$messages_final[$j][0]) {
                    $messages_final[$j] = false;
                } else {
                    break;
                }
            }
            $question = '';
            $answer = '';
            for ($j = 0; $j < count($messages_final); $j++) {
                if ($messages_final[$j]) {
                    $is_agent = $messages_final[$j][0];
                    $message = strip_tags(sb_google_get_message_translation($messages_final[$j][1], $language)['message']);
                    if ($is_agent) {
                        $answer .= (!$answer || sb_is_string_ends($answer) ? '' : '.') . ' ' . $message;
                    } else {
                        $question .= (!$question || sb_is_string_ends($question) ? '' : '.') . ' ' . $message;
                    }
                    if ($answer && $question && $is_agent && (empty($messages_final[$j + 1]) || !$messages_final[$j + 1][0])) {
                        array_push($paragraphs, [[trim($question), trim($answer)], '', 'conversation-' . $conversation_id]);
                        $answer = '';
                        $question = '';
                    }
                }
            }
            if (strtotime($conversations[$i]['creation_time']) > $last_check_unix) {
                $count_conversations++;
            }
        }
        $response = sb_open_ai_embeddings_generate($paragraphs, 'sb-conversations');
        if ($response) {
            sb_save_external_setting('open-ai-embeddings-conversations', sb_gmt_now() . '|' . $count_conversations);
        }
    }
    return $paragraphs;
}

function sb_open_ai_embeddings_delete($sources_to_delete) {
    $is_all = $sources_to_delete == 'all';
    $is_all_website = $sources_to_delete == 'all-website';
    $is_all_conversations = $sources_to_delete == 'all-conversations';
    if (empty($sources_to_delete) || (!$is_all && !$is_all_website && !$is_all_conversations && !is_array($sources_to_delete))) {
        return false;
    }
    $embedding_sources_new = [];
    $embedding_sources = sb_get_external_setting('embedding-sources', []);
    $deleted = 0;
    $count_sources_to_delete = is_array($sources_to_delete) ? count($sources_to_delete) : 0;
    foreach ($embedding_sources as $key => $value) {
        if ($is_all || ($is_all_website && !in_array($key, ['sb-conversations', 'sb-articles', 'sb-database']) && !sb_open_ai_is_file($key)) || ($is_all_conversations && $key == 'sb-conversations') || (!$is_all_website && !$is_all_conversations && in_array($key, $sources_to_delete))) {
            for ($i = 0; $i < count($value); $i++) {
                $file_name = sb_open_ai_embeddings_get_file($value[$i]);
                if (file_exists($file_name)) {
                    if (unlink($file_name)) {
                        $deleted++;
                    }
                }
            }
        } else {
            for ($i = 0; $i < $count_sources_to_delete; $i++) {
                $index = array_search($sources_to_delete[$i], $value);
                if ($index !== false) {
                    $file_name = sb_open_ai_embeddings_get_file($sources_to_delete[$i]);
                    if (file_exists($file_name)) {
                        if (unlink($file_name)) {
                            $deleted++;
                            array_splice($value, $index, 1);
                            break;
                        }
                    }
                }
            }
            $embedding_sources_new[$key] = $value;
        }
    }
    sb_db_query('DELETE FROM sb_settings WHERE name = "embeddings-language" LIMIT 1');
    sb_save_external_setting('embedding-sources', $embedding_sources_new);
    if ($is_all || $is_all_conversations) {
        sb_save_external_setting('open-ai-embeddings-conversations', '');
    }
    if ($is_all) {
        $files = scandir(sb_open_ai_embeddings_get_path());
        for ($i = 0; $i < count($files); $i++) {
            if ($files[$i] != '.' && $files[$i] != '..') {
                unlink(sb_open_ai_embeddings_get_path() . $files[$i]);
            }
        }
        sb_save_external_setting('embedding-texts', []);
        return true;
    }
    return $is_all_website || $is_all_conversations || $deleted == $count_sources_to_delete;
}

function sb_open_ai_embeddings_generate($paragraphs_or_string, $save_source = false, $conversation_id = false) {
    if (is_string($paragraphs_or_string)) {
        if (mb_substr(trim($paragraphs_or_string), 0, 1) == '[') {
            $paragraphs_or_string_ = json_decode($paragraphs_or_string, true);
            if (!empty($paragraphs_or_string_)) {
                $paragraphs_or_string == $paragraphs_or_string_;
            } else {
                $paragraphs_or_string = [[$paragraphs_or_string, false]];
            }
        } else {
            $paragraphs_or_string = [[$paragraphs_or_string, false]];
        }
    }
    if (!sb_cloud_membership_has_credits('open-ai')) {
        return sb_error('no-credits', 'sb_open_ai_embeddings_generate');
    }
    if (isset($paragraphs_or_string[0][0]) && is_string($paragraphs_or_string[0][0])) {
        $paragraphs_or_string = sb_open_ai_embeddings_split_paragraphs($paragraphs_or_string, -1, [])[0];
    }
    $paragraphs_or_string_final = $paragraphs_or_string;
    $chars_limit = false;
    $chars_count = 0;
    $answers = [];
    $answers_final = [];
    if ($save_source) {
        $paragraphs_or_string_final = [];
        $path = sb_open_ai_embeddings_get_path();
        $embeddings = sb_open_ai_embeddings_get();
        $embedding_texts = [];
        if (sb_is_cloud()) {
            require_once(SB_CLOUD_PATH . '/account/functions.php');
            $chars_limit = cloud_embeddings_chars_limit();
        }
        for ($i = 0; $i < count($embeddings); $i++) {
            $embedding = $embeddings[$i];
            $embedding_file = json_decode(file_get_contents($path . $embedding), true);
            $texts = array_column($embedding_file, 'text');
            if ($chars_limit) {
                $chars_count += strlen(implode(array_column($embedding_file, 'answer')));
            }
            for ($j = 0; $j < count($texts); $j++) {
                $texts[$j] = [$texts[$j], $embedding];
            }
            $embedding_texts = array_merge($embedding_texts, $texts);
        }

        // Remove duplicates and adjust paragraphs
        for ($i = 0; $i < count($paragraphs_or_string); $i++) {
            if (is_string($paragraphs_or_string[$i])) {
                $paragraphs_or_string[$i] = [$paragraphs_or_string[$i], false];
            }
            if (is_array($paragraphs_or_string[$i][0])) {
                array_push($answers, trim($paragraphs_or_string[$i][0][1]));
                $paragraphs_or_string[$i][0] = $paragraphs_or_string[$i][0][0];
            } else {
                array_push($answers, '');
            }
            if (empty(trim($paragraphs_or_string[$i][0]))) {
                continue;
            }
            if (isset($paragraphs_or_string[$i][2]) && $paragraphs_or_string[$i][2] != 'qea' && strpos($paragraphs_or_string[$i][2], 'article-') === false && strpos($paragraphs_or_string[$i][2], 'conversation-') === false && strpos($paragraphs_or_string[$i][2], 'flow-') === false && !strpos($paragraphs_or_string[$i][0], 'More details at ')) {
                $paragraphs_or_string[$i][0] .= (sb_is_string_ends($paragraphs_or_string[$i][0]) ? '' : '.') . ' More details at ' . $paragraphs_or_string[$i][2] . '.';
            }
            $paragraphs_or_string[$i][0] = trim($paragraphs_or_string[$i][0]);
            $text = $paragraphs_or_string[$i][0];
            $duplicate = false;
            for ($j = 0; $j < count($paragraphs_or_string); $j++) {
                if ($text == trim(is_array($paragraphs_or_string[$j][0]) ? $paragraphs_or_string[$j][0][0] : $paragraphs_or_string[$j][0]) && $j != $i) {
                    $duplicate = true;
                    break;
                }
            }
            if (!$duplicate) {
                for ($j = 0; $j < count($embedding_texts); $j++) {
                    if ($embedding_texts[$j][0] == $text) {
                        $duplicate = true;
                        break;
                    }
                }
                if (!$duplicate) {
                    array_push($paragraphs_or_string_final, $paragraphs_or_string[$i]);
                    array_push($answers_final, $answers[$i]);
                }
            }
        }
        if ($chars_limit) {
            for ($i = 0; $i < count($paragraphs_or_string_final); $i++) {
                $chars_count += strlen($paragraphs_or_string_final[$i][0]) + strlen($answers_final[$i]);
            }
            for ($i = 0; $i < count($embedding_texts); $i++) {
                $chars_count += strlen($embedding_texts[$i][0]);
            }
        }
    }
    if ($chars_limit && $chars_count > $chars_limit) {
        return [false, 'chars-limit-exceeded', $chars_limit, $chars_count];
    }
    $data_all = [];
    $paragraphs = sb_open_ai_embeddings_split_paragraphs($paragraphs_or_string_final, 0, $answers_final);
    $index = $paragraphs[1];
    $answers = $paragraphs[2];
    $paragraphs = $paragraphs[0];
    $errors = [];

    // Generate embeddings
    while ($paragraphs) {
        $paragraphs_texts = [];
        $paragraphs_languages = [];
        for ($i = 0; $i < count($paragraphs); $i++) {
            array_push($paragraphs_texts, is_string($paragraphs[$i]) ? $paragraphs[$i] : $paragraphs[$i][0]);
            array_push($paragraphs_languages, is_string($paragraphs[$i]) ? '' : (is_string($paragraphs[$i][1]) ? $paragraphs[$i][1] : ''));
        }
        $response = sb_open_ai_curl('embeddings', ['model' => 'text-embedding-3-small', 'input' => $paragraphs_texts], 'POST', $conversation_id);
        
        // Track embeddings tokens separately
        if (sb_is_cloud() && !sb_is_error($response)) {
            $usage = sb_isset($response, 'usage');
            if ($usage && isset($usage['total_tokens'])) {
                $tokens = intval($usage['total_tokens']);
                error_log("💎 [EMBEDDINGS TOKEN TRACKING] Training embeddings used {$tokens} tokens");
                sb_cloud_membership_use_credits('text-embedding-3-small', 'open-ai', $tokens, $conversation_id);
            }
        }
        
        // Check for errors
        if (sb_is_error($response)) {
            array_push($errors, $response);
            break;
        }
        
        $data = sb_isset($response, 'data');
        if ($data && is_array($data)) {
            for ($i = 0; $i < count($data); $i++) {
                $data[$i]['text'] = trim($paragraphs_texts[$i]);
                $data[$i]['language'] = $paragraphs_languages[$i];
                if (isset($paragraphs[$i][2])) {
                    $data[$i]['source'] = $paragraphs[$i][2];
                }
                if (isset($paragraphs[$i][3])) {
                    $attachments = sb_isset($paragraphs[$i][3], 'attachments', []);
                    for ($x = 0; $x < count($attachments); $x++) {
                        $paragraphs[$i][3]['attachments'][$x] = [basename($attachments[$x]), $attachments[$x]];
                    }
                    $data[$i]['extra'] = $paragraphs[$i][3];
                }
                if (isset($answers[$i])) {
                    $data[$i]['answer'] = $answers[$i];
                }
            }
            $data_all = array_merge($data_all, $data);
        } else {
            array_push($errors, $response);
        }
        $paragraphs = sb_open_ai_embeddings_split_paragraphs($paragraphs_or_string_final, $index, $answers_final);
        if (empty($paragraphs[0])) {
            $paragraphs = false;
        } else {
            $index = $paragraphs[1];
            $answers = $paragraphs[2];
            $paragraphs = $paragraphs[0];
        }
    }

    // Save embedding files
    if ($save_source) {
        $len_total = 0;
        $embeddings_part = [];
        $count = count($data_all);
        $response = [];
        $embedding_sources = sb_get_external_setting('embedding-sources', []);
        for ($i = 0; $i < $count; $i++) {
            $len_total += strlen(json_encode($data_all[$i]));
            array_push($embeddings_part, $data_all[$i]);
            if ($len_total > 2000000 || $i == $count - 1) {
                $name = bin2hex(openssl_random_pseudo_bytes(10));
                array_push($response, sb_file(sb_open_ai_embeddings_get_file($name), json_encode($embeddings_part, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE)));
                $embeddings_part = [];
                $len_total = 0;
                if (isset($embedding_sources[$save_source])) {
                    if (!in_array($name, $embedding_sources[$save_source])) {
                        array_push($embedding_sources[$save_source], $name);
                    }
                } else {
                    $embedding_sources[$save_source] = [$name];
                }
            }
        }

        // Delete embeddings of deleted articles
        $count = count(sb_isset($embedding_sources, $save_source, []));
        if ($save_source == 'sb-articles' && $count) {
            $paragraphs_or_strings_text = array_column(sb_open_ai_embeddings_split_paragraphs($paragraphs_or_string, -1, [])[0], 0);
            for ($i = 0; $i < $count; $i++) {
                $file_name = sb_open_ai_embeddings_get_file($embedding_sources[$save_source][$i]);
                if (file_exists($file_name)) {
                    $article_embeddings = json_decode(file_get_contents($file_name), true);
                    $is_save = false;
                    for ($j = 0; $j < count($article_embeddings); $j++) {
                        if (!in_array($article_embeddings[$j]['text'], $paragraphs_or_strings_text)) {
                            array_splice($article_embeddings, $j, 1);
                            $j--;
                            $is_save = true;
                        }
                    }
                    if ($is_save) {
                        if (count($article_embeddings)) {
                            sb_file($file_name, json_encode($article_embeddings, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE));
                        } else {
                            unlink($file_name);
                            $embedding_sources[$save_source][$i] = false;
                        }
                    }
                }
            }
        }

        // Delete old embedding file references
        $embedding_sources_final = [];
        foreach ($embedding_sources as $key => $file_names) {
            $embedding_source_file_names = [];
            for ($i = 0; $i < count($file_names); $i++) {
                if (file_exists(sb_open_ai_embeddings_get_file($file_names[$i]))) {
                    array_push($embedding_source_file_names, $file_names[$i]);
                }
            }
            if (count($embedding_source_file_names)) {
                $embedding_sources_final[$key] = $embedding_source_file_names;
            }
        }
        sb_save_external_setting('embedding-sources', $embedding_sources_final);

        //  Miscellaneous
        if (!empty($paragraphs_languages)) {
            $language_code = strtolower(substr($paragraphs_languages[0], 0, 2));
            if ($language_code) {
                $embeddings_language = sb_open_ai_embeddings_language();
                if (!in_array($language_code, $embeddings_language)) {
                    array_push($embeddings_language, $language_code);
                    sb_save_external_setting('embeddings-language', $embeddings_language);
                }
            }
        }
        if (!file_exists($path . 'index.html')) {
            sb_file($path . 'index.html', 'Forbidden');
        }
        return empty($paragraphs_or_string_final) ? [true, []] : [$response, $errors];
    }
    return $data_all;
}

function sb_open_ai_embeddings_split_paragraphs($paragraphs, $last_index, $answers) {
    $response = [];
    $len_total = 0;
    $paragraphs_2 = [];
    $answers_2 = [];
    for ($i = 0; $i < count($paragraphs); $i++) {
        $len = strlen($paragraphs[$i][0]);
        if ($len > 8000) {
            $splits = mb_str_split($paragraphs[$i][0], 8000);
            for ($j = 0; $j < count($splits); $j++) {
                array_push($paragraphs_2, [$splits[$j], $paragraphs[$i][1]]);
                if (isset($answers[$i])) {
                    array_push($answers_2, $answers[$i]);
                }
            }
        } else {
            array_push($paragraphs_2, $paragraphs[$i]);
            if (isset($answers[$i])) {
                array_push($answers_2, $answers[$i]);
            }
        }
    }
    if ($last_index !== -1) {
        for ($i = $last_index; $i < count($paragraphs_2); $i++) {
            $len = strlen($paragraphs_2[$i][0]);
            if ($len_total + $len < 100000 || !$len_total) {
                array_push($response, $paragraphs_2[$i]);
                $len_total += $len;
                $last_index = $i;
            } else {
                break;
            }
        }
    } else {
        $response = $paragraphs_2;
    }
    return [$response, $last_index + 1, $answers_2];
}

function sb_open_ai_embeddings_compare($vector_1, $vector_2, $vector_1_text, $vector_2_text) {
    $dot_product = 0.0;
    $norm_query = 0.0;
    $norm_text = 0.0;
    for ($i = 0; $i < count($vector_1); $i++) {
        $dot_product += $vector_1[$i] * $vector_2[$i];
        $norm_query += $vector_1[$i] ** 2;
        $norm_text += $vector_2[$i] ** 2;
    }
    return min((($norm_query > 0 && $norm_text > 0) ? ($dot_product / (sqrt($norm_query) * sqrt($norm_text))) : 0.0) + (mb_stripos($vector_2_text, $vector_1_text, 0, 'UTF-8') !== false ? 0.2 : 0.0), 1.0);
}

function sb_open_ai_embeddings_message($user_prompt, $language = false, $extra = false, $min_score = 0.2) {
    global $SB_OPEN_AI_PLAYGROUND;
    $conversation_id = sb_isset($extra, 'conversation_id');
    $user_prompt_embeddings = sb_open_ai_embeddings_generate($user_prompt, false, $conversation_id);
    if (!empty($user_prompt_embeddings) && isset($user_prompt_embeddings[0]['embedding'])) {
        $scores = [];
        $user_prompt_embeddings = $user_prompt_embeddings[0]['embedding'];
        $embeddings = sb_open_ai_embeddings_get();
        $path = sb_open_ai_embeddings_get_path();
        $embedding_languages = [];
        if ($language) {
            $language = strtolower($language);
        }
        for ($i = 0; $i < count($embeddings); $i++) {
            $embeddings_content = json_decode(file_get_contents($path . $embeddings[$i]), true);
            for ($j = 0; $j < count($embeddings_content); $j++) {
                $embedding = $embeddings_content[$j];
                $embedding_language = sb_isset($embedding, 'language');
                if ($embedding_language && is_string($embedding_language)) {
                    $embedding_language = substr($embedding_language, 0, 2);
                    if (!in_array($embedding_language, $embedding_languages)) {
                        array_push($embedding_languages, $embedding_language);
                    }
                }
                if (!$language || !$embedding_language || $embedding_language == $language || count(sb_open_ai_embeddings_language()) == 1) {
                    $score = !empty($user_prompt_embeddings) && !empty($embedding['embedding']) ? sb_open_ai_embeddings_compare($user_prompt_embeddings, $embedding['embedding'], $user_prompt, $embedding['text']) : 0;
                    if ($score > $min_score && (empty($embedding['extra']) || empty($embedding['extra']['conditions']) || sb_automations_validate($embedding['extra']['conditions'], true))) {
                        array_push($scores, ['score' => $score, 'text' => $embedding['text'], 'answer' => sb_isset($embedding, 'answer'), 'source' => sb_isset($embedding, 'source'), 'extra' => sb_isset($embedding, 'extra')]);
                    }
                }
            }
        }
        $count = count($scores);
        if ($count) {
            usort($scores, function ($a, $b) {
                return $a['score'] <=> $b['score'];
            });
            if ($count > 10) {
                $scores = array_slice($scores, -10);
            }
            $count = count($scores);
            if ($count && $scores[$count - 1]['score'] > 0.9) {
                $scores = [$scores[$count - 1]];
                $count = 1;
            }
            $context = '';
            $model = sb_open_ai_get_gpt_model();
            $context_max_length = in_array($model, ['gpt-4.1-nano', 'gpt-4.1-mini', 'gpt-4.1']) ? 500000 : (in_array($model, ['o1-mini', 'gpt-4', 'gpt-4o', 'gpt-4o-mini', 'gpt-4-turbo']) ? 32000 : (in_array($model, ['o3-mini', 'o4-mini', 'o1']) ? 50000 : 4000));
            for ($i = $count - 1; $i > -1; $i--) {
                if (mb_strlen($context) < $context_max_length) {
                    $answer = $scores[$i]['answer'];
                    $text_ = $scores[$i]['text'];
                    $text = (substr($text_, 0, 9) != 'Question:' ? 'Question: ' : '') . $text_ . ($answer ? (sb_is_string_ends($text_) ? '' : '.') . PHP_EOL . PHP_EOL . 'Answer: ' . $answer : '');
                    $chips_pos = strpos($text, 'Answer: [chips');
                    if ($chips_pos === false || !strpos(substr($text, $chips_pos), $user_prompt)) {
                        $context .= ($context ? PHP_EOL . PHP_EOL : '') . $text;
                    }
                }
            }
            $context = trim($context);
            if (mb_strlen($context) > $context_max_length) {
                $context = mb_substr($context, 0, $context_max_length);
            }
            if ($SB_OPEN_AI_PLAYGROUND !== null) {
                $GLOBALS['SB_OPEN_AI_PLAYGROUND_E'] = $scores;
            }
            $extra_ = ['embeddings' => true, 'user_id' => sb_isset($extra, 'user_id')];
            if (!empty($extra['smart_reply'])) {
                $extra_['smart_reply'] = true;
            }
            $response = sb_open_ai_message(['context' => $context, 'user_prompt' => $user_prompt], false, false, sb_isset($extra, 'conversation_id'), $extra_, false, sb_isset($extra, 'attachments'), sb_isset($extra, 'context'));
            if ($response) {
                if (empty($response[0])) {
                    if (!empty($response[1])) {
                        sb_error('open-ai-error', 'sb_open_ai_message', sb_isset($response[1], 'error', $response[1]));
                    }
                } else {
                    if (sb_open_ai_is_valid($response[1])) {
                        $response_text = sb_open_ai_text_formatting($response[1]);
                        $top_score = $scores[count($scores) - 1];
                        $embedding_extra = false;
                        if ($extra == 'translation') {
                            $message = sb_google_translate([$response_text], $language);
                            if (!empty($message[0])) {
                                $response_text = $message[0][0];
                            }
                        }
                        if (sb_get_multi_setting('open-ai', 'open-ai-source-links') && (empty($response[3]) || $response[3] != 'skip-references')) {
                            $sources_string = '';
                            $index = 1;
                            $is_articles_home = sb_get_articles_page_url();
                            for ($i = 0; $i < $count; $i++) {
                                $source = sb_isset($scores[$i], 'source');
                                $is_article = $is_articles_home && strpos($source, 'article-') === 0;
                                if ($source && strpos($sources_string, $source) === false && ($is_article || strpos($source, 'http') === 0) && strpos($response_text, $source) === false) {
                                    $sources_string .= ($is_article ? sb_get_article_url(substr($source, 8)) : $source) . '#sb-' . $index . ' | ';
                                    $index++;
                                }
                            }
                            if ($sources_string && !strpos($sources_string, sb_('References') . ': ')) {
                                $response_text .= PHP_EOL . PHP_EOL . sb_('References') . ': ' . substr($sources_string, 0, -3);
                            }
                        }
                        if ($top_score['score'] > 0.45 || strpos(sb_string_slug($top_score['text']), sb_string_slug(substr($response_text, 1, -1)))) {
                            $embedding_extra = sb_isset($top_score, 'extra');
                            $attachments = sb_isset($embedding_extra, 'attachments');
                            if ($attachments) {
                                $response[6] = array_merge($response[6], $attachments);
                            }
                        }
                        return ['message' => str_replace('disabled="true"]', ']', $response_text), 'payload' => $response[5], 'payload_message' => $response[7], 'attachments' => $response[6], 'embedding_extra' => $embedding_extra];
                    }
                }
            }
        } else if ($extra != 'translation' && $language && count($embedding_languages) && !in_array($language, $embedding_languages) && (sb_get_setting('dialogflow-multilingual-translation') || sb_get_multi_setting('google', 'google-multilingual-translation'))) { // Deprecated: sb_get_setting('dialogflow-multilingual-translation')
            $message = sb_google_translate([$user_prompt], $embedding_languages[0]);
            if (!empty($message[0])) {
                return sb_open_ai_embeddings_message($message[0][0], $embedding_languages[0], 'translation');
            }
        }
    }
    return false;
}

function sb_open_ai_embeddings_language() {
    global $SB_EMBEDDINGS_LANGUAGES;
    if (!empty($SB_EMBEDDINGS_LANGUAGES)) {
        return $SB_EMBEDDINGS_LANGUAGES;
    }
    $embeddings_language = sb_get_external_setting('embeddings-language');
    if (!$embeddings_language || empty($embeddings_language[0]) || (is_string($embeddings_language) && strpos($embeddings_language, '[') === false)) { // Deprecated: remove || (is_string($embeddings_language) && strpos($embeddings_language, '[') === false)
        $embeddings = sb_open_ai_embeddings_get();
        $embeddings_language = [sb_get_multi_setting('open-ai', 'open-ai-training-data-language', 'en')];
        for ($i = 0; $i < count($embeddings); $i++) {
            $embeddings_single = json_decode(file_get_contents(sb_open_ai_embeddings_get_path() . $embeddings[$i]), true);
            for ($j = 0; $j < count($embeddings_single); $j++) {
                $language_code = sb_isset($embeddings_single[$j], 'language');
                if ($language_code && is_string($language_code)) {
                    $language_code = strtolower(substr($language_code, 0, 2));
                    if (!in_array($language_code, $embeddings_language)) {
                        array_push($embeddings_language, $language_code);
                    }
                }
            }
        }
        sb_save_external_setting('embeddings-language', $embeddings_language ? $embeddings_language : '-');
    } else if ($embeddings_language == '-') {
        $embeddings_language = '';
    }
    $SB_EMBEDDINGS_LANGUAGES = $embeddings_language;
    return $embeddings_language;
}

function sb_open_ai_embeddings_get() {
    $files = scandir(sb_open_ai_embeddings_get_path());
    $embeddings = [];
    for ($i = 0; $i < count($files); $i++) {
        $file = $files[$i];
        if (strpos($file, 'embeddings-') === 0) {
            array_push($embeddings, $files[$i]);
        }
    }
    return $embeddings;
}

function sb_open_ai_embeddings_get_path() {
    $name = 'SB_EMBEDDINGS_PATH';
    if (isset($GLOBALS[$name])) {
        return $GLOBALS[$name];
    }
    $path = sb_upload_path() . '/embeddings/';
    $cloud = sb_is_cloud() ? sb_cloud_account() : false;
    if (!file_exists($path)) {
        mkdir($path, 0755, true);
    }
    if ($cloud) {
        require_once(SB_CLOUD_PATH . '/account/functions.php');
        $path .= $cloud['user_id'] . '/';
        if (!file_exists($path)) {
            mkdir($path, 0755, true);
        }
    }
    $GLOBALS[$name] = $path;
    return $path;
}

function sb_open_ai_embeddings_get_information() {
    $information = ['limit' => false, 'files' => [0, 0], 'website' => [0, 0], 'qea' => [0, 0], 'flows' => [0, 0], 'articles' => [0, 0], 'conversations' => [0, 0]];
    $sources = sb_get_external_setting('embedding-sources', []);
    $path = sb_open_ai_embeddings_get_path();
    $total = 0;
    foreach ($sources as $key => $embeddings) {
        $key_info = $key == 'sb-database' ? 'qea' : ($key == 'sb-conversations' ? 'conversations' : ($key == 'sb-articles' ? 'articles' : ($key == 'sb-flows' ? 'flows' : (sb_open_ai_is_file($key) ? 'files' : 'website'))));
        for ($i = 0; $i < count($embeddings); $i++) {
            $text_len = strlen(implode('', array_column(sb_open_ai_embeddings_get_file($embeddings[$i], true), 'text')));
            $information[$key_info][0] += $text_len;
            $total += $text_len;
        }
        switch ($key_info) {
            case 'website':
            case 'files':
                $count = $information[$key_info][1] + 1;
                break;
            case 'conversations':
                $count = explode('|', sb_get_external_setting('open-ai-embeddings-conversations', '0|0')); // Deprecated
                $count = isset($count[1]) ? $count[1] : 0; // Deprecated. Replace with: $information[$key_info][1] = explode('|', sb_get_external_setting('open-ai-embeddings-conversations', '0|0'))[0]
                break;
            case 'articles':
                $count = count(sb_get_articles());
                break;
            case 'qea':
                $count = count(sb_get_external_setting('embedding-texts', []));
                break;
            case 'flows':
                $count = count(sb_flows_get());
                break;
        }
        $information[$key_info][1] = $count;
    }
    $information['total'] = $total;
    if (sb_is_cloud()) {
        require_once(SB_CLOUD_PATH . '/account/functions.php');
        $information['limit'] = cloud_embeddings_chars_limit();
    }
    return $information;
}

function sb_open_ai_embeddings_get_file($embedding_id, $return_content = false) {
    $path = sb_open_ai_embeddings_get_path() . 'embeddings-' . $embedding_id . '.json';
    return $return_content ? (file_exists($path) ? json_decode(file_get_contents($path), true) : []) : $path;
}

function sb_open_ai_embeddings_update_single($embedding_id, $index, $text) {
    $path = sb_open_ai_embeddings_get_path() . 'embeddings-' . $embedding_id . '.json';
    $embedding = sb_open_ai_embeddings_get_file($embedding_id, true);
    $chars_count = 0;
    $answer = false;
    if (is_array($text) && isset($text['answer'])) {
        $answer = $text['answer'];
        $text = $text['question'];
    }
    if ($text) {
        if (sb_is_cloud()) {
            require_once(SB_CLOUD_PATH . '/account/functions.php');
            $chars_limit = cloud_embeddings_chars_limit();
            if ($chars_limit) {
                $embeddings = sb_open_ai_embeddings_get();
                for ($i = 0; $i < count($embeddings); $i++) {
                    $embedding_file = json_decode(file_get_contents(sb_open_ai_embeddings_get_path() . $embeddings[$i]), true);
                    $chars_count += strlen(implode(array_column($embedding_file, 'text'))) + strlen(implode(array_column($embedding_file, 'answer')));
                }
                if ($chars_count > $chars_limit) {
                    return [false, 'chars-limit-exceeded', $chars_limit, $chars_count];
                }
            }
        }
        $response = sb_open_ai_curl('embeddings', ['model' => 'text-embedding-3-small', 'input' => [$text]]);
        
        // Check for errors
        if (sb_is_error($response)) {
            return false;
        }
        
        $data = sb_isset($response, 'data');
        if (!empty($data) && is_array($data)) {
            $embedding[$index]['text'] = $text;
            $embedding[$index]['embedding'] = $data[0]['embedding'];
            if ($answer) {
                $embedding[$index]['answer'] = $answer;
            }
            sb_file($path, json_encode($embedding, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE));
            return true;
        }
    } else {
        array_splice($embedding, $index, 1);
        if (empty($embedding)) {
            sb_open_ai_embeddings_delete([$embedding_id]);
        } else {
            sb_file($path, json_encode($embedding, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE));
        }
        return true;
    }
    return $response;
}

function sb_open_ai_embeddings_get_conversations() {
    $embeddings = sb_isset(sb_get_external_setting('embedding-sources'), 'sb-conversations', []);
    $response = [];
    for ($i = 0; $i < count($embeddings); $i++) {
        $embedding = sb_open_ai_embeddings_get_file($embeddings[$i], true);
        for ($y = 0; $y < count($embedding); $y++) {
            $id = $y . '-' . $embeddings[$i];
            array_push($response, ['question' => $embedding[$y]['text'], 'answer' => $embedding[$y]['answer'], 'id' => $id]);
        }
    }
    return $response;
}

function sb_open_ai_embeddings_save_conversations($qea) {
    $response = [];
    for ($i = 0; $i < count($qea); $i++) {
        $id = explode('-', $qea[$i]['id']);
        array_push($response, sb_open_ai_embeddings_update_single($id[1], $id[0], $qea[$i]));
    }
    return $response;
}

function sb_open_ai_source_file_to_paragraphs($url) {
    $extension = sb_open_ai_is_file($url);
    $paragraphs = [];
    $text = false;
    if (!$extension) {
        sb_file_delete($url);
        return 'invalid-file-extension';
    }
    if (in_array($extension, ['pdf', 'json', 'csv'])) {
        $upload_url = sb_upload_path(true);
        $file = strpos($url, $upload_url) === 0 ? sb_upload_path() . str_replace($upload_url, '', $url) : sb_download_file($url, 'sb_open_ai_source_file.' . $extension, false, [], 0, true);
        switch ($extension) {
            case 'pdf':
                $text = sb_pdf_to_text($file);
                break;
            case 'json':
                $text = sb_json_to_text($file);
                break;
            case 'csv':
                $text = sb_csv_to_text($file);
                break;
        }
        sb_file_delete($file);
    } else {
        $text = trim(sb_get($url));
    }
    if ($text) {
        $encoding = mb_detect_encoding($text);
        if (strpos($encoding, 'UTF-16') !== false) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-16');
        }
        $separator = ['።', '。', '။', '.', '।'];
        for ($i = 0; $i < count($separator); $i++) {
            if (strpos($text, $separator[$i])) {
                $separator = $separator[$i];
                break;
            }
        }
        $parts = is_string($separator) ? explode($separator . ' ', $text) : [$text];
        $paragraph = '';
        for ($i = 0; $i < count($parts); $i++) {
            $part = trim($parts[$i]);
            $length_1 = mb_strlen($paragraph);
            $length_2 = mb_strlen($parts[$i]);
            if (($length_1 + $length_2 < 2000) || $length_1 < 100 || $length_2 < 100) {
                $paragraph .= $part;
            } else {
                array_push($paragraphs, [$paragraph ? $paragraph . ' ' . $part : $part, '', sb_beautify_file_name(basename($url))]);
                $paragraph = '';
            }
        }
        if ($paragraph) {
            array_push($paragraphs, [$paragraph, '', sb_beautify_file_name(basename($url))]);
        }
    }
    return $paragraphs;
}

function sb_open_ai_get_gpt_model() {
    $model = sb_get_multi_setting('open-ai', 'open-ai-model', 'gpt-4o-mini');
    // Convert legacy/invalid models to valid ones
    if ($model == 'gpt-3.5-turbo-instruct' || $model == 'gpt-4.1-mini' || $model == 'gpt-4.1-nano' || $model == 'gpt-4.1') {
        $model = 'gpt-4o-mini';
    }
    return $model;
}

function sb_open_ai_audio_to_text($path_or_url, $audio_language = false, $user_id = false, $message_id = false, $conversation_id = false) {
    error_log("🎙️ [VOICE TRANSCRIPTION DEBUG] Starting transcription for: {$path_or_url}");
    
    // Cache transcriptions to avoid duplicate processing
    global $SB_VOICE_TRANSCRIPTION_CACHE;
    if (!isset($SB_VOICE_TRANSCRIPTION_CACHE)) {
        $SB_VOICE_TRANSCRIPTION_CACHE = [];
    }
    
    $cache_key = basename($path_or_url);
    if (isset($SB_VOICE_TRANSCRIPTION_CACHE[$cache_key])) {
        error_log("💾 [VOICE TRANSCRIPTION DEBUG] Using cached transcription for: {$cache_key}");
        return $SB_VOICE_TRANSCRIPTION_CACHE[$cache_key];
    }
    
    if (!sb_cloud_membership_has_credits('open-ai')) {
        error_log("❌ [VOICE TRANSCRIPTION DEBUG] No OpenAI credits available");
        return sb_error('no-credits', 'sb_open_ai_audio_to_text');
    }
    
    if (!$audio_language) {
        $audio_language = sb_get_user_language($user_id ? $user_id : sb_get_active_user_ID());
    }
    if (!$audio_language) {
        $audio_language = sb_get_user_language();
    }
    $audio_language = sb_isset(['br' => 'pt'], $audio_language, $audio_language);
    error_log("🎙️ [VOICE TRANSCRIPTION DEBUG] Audio language: {$audio_language}");
    
    // Get middleware endpoint URL (auto-detects from env, config, or settings)
    $external_endpoint_url = sb_get_middleware_ngrok_url();
    
    if ($external_endpoint_url) {
        error_log("🌐 [VOICE TRANSCRIPTION DEBUG] Using middleware endpoint: {$external_endpoint_url}");
        
        // Use middleware for transcription - send the URL directly
        global $SB_LOGIN;
        $admin_token = sb_isset($SB_LOGIN, 'token', '');
        
        $middleware_request = [
            'url_part' => 'audio/transcriptions',
            'post_fields' => [
                'audio_url' => $path_or_url,  // Send URL, not file
                'model' => 'whisper-1',
                'language' => $audio_language
            ],
            'type' => 'POST',
            'conversation_id' => $conversation_id,
            'token' => $admin_token
        ];
        
        error_log("🚀 [VOICE TRANSCRIPTION DEBUG] Sending to middleware: " . json_encode($middleware_request));
        $response = sb_curl($external_endpoint_url . '/api/proxy', json_encode($middleware_request, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE), ['Content-Type: application/json'], 'POST', 30);
        
        error_log("📨 [VOICE TRANSCRIPTION DEBUG] Middleware Response: " . json_encode($response));
        
        // Handle middleware response format
        if (isset($response['success']) && $response['success']) {
            $response = $response['response'];
        } else if (isset($response['error'])) {
            error_log("❌ [VOICE TRANSCRIPTION DEBUG] Middleware error: " . json_encode($response['error']));
            return false;
        }
    } else {
        error_log("❌ [VOICE TRANSCRIPTION DEBUG] No external endpoint URL configured");
        return sb_error('no-external-endpoint', 'sb_open_ai_audio_to_text', 'External endpoint URL is required');
    }
    
    $message = sb_isset($response, 'text');
    if ($message) {
        error_log("✅ [VOICE TRANSCRIPTION DEBUG] Successfully transcribed: '{$message}'");
        
        // Cache the transcription to avoid duplicate processing
        $SB_VOICE_TRANSCRIPTION_CACHE[$cache_key] = $message;
        
        // Track audio transcription usage by DURATION (not tokens)
        // ONLY track successful transcriptions from our codebase (not every recording)
        // Priority: 1) audio_duration_seconds from middleware, 2) Estimate from file size
        $duration_seconds = sb_isset($response, 'audio_duration_seconds'); // Middleware returns this field
        $file_size = sb_isset($response, 'file_size');
        
        if (!$duration_seconds || $duration_seconds <= 0) {
            // Fallback: Estimate duration from file size
            error_log("📊 [VOICE TRANSCRIPTION DEBUG] No audio_duration_seconds from middleware, estimating from file size");
            
            $file_size_for_estimation = $file_size;
            if (!$file_size_for_estimation) {
                // Try to get file size from the original path if it's a local file
                $original_path = strpos($path_or_url, 'http') === 0 ? 
                    sb_upload_path(false, true) . '/' . basename($path_or_url) : $path_or_url;
                if (file_exists($original_path)) {
                    $file_size_for_estimation = filesize($original_path);
                    error_log("📊 [VOICE TRANSCRIPTION DEBUG] File size for duration estimation: {$file_size_for_estimation} bytes (from local file)");
                }
            } else {
                error_log("📊 [VOICE TRANSCRIPTION DEBUG] File size for duration estimation: {$file_size_for_estimation} bytes (from middleware)");
            }
            
            if ($file_size_for_estimation && $file_size_for_estimation > 0) {
                // Estimate duration: MP3 at ~128kbps = ~16KB per second
                $file_size_kb = $file_size_for_estimation / 1024;
                $duration_seconds = $file_size_kb / 16;
                $file_size = $file_size_for_estimation;
                error_log("📊 [VOICE TRANSCRIPTION DEBUG] Estimated duration: {$duration_seconds} seconds from file size");
            }
        } else {
            error_log("💎 [VOICE TRANSCRIPTION DEBUG] Using audio_duration_seconds from middleware: {$duration_seconds} seconds");
        }
        
        // Track audio transcription duration (only for successful transcriptions)
        if ($duration_seconds && $duration_seconds > 0 && $message) {
            if (sb_is_cloud()) {
                require_once(SB_CLOUD_PATH . '/account/functions.php');
                $cloud_user_id = get_active_account_id();
                if ($cloud_user_id) {
                    membership_log_audio_transcription($cloud_user_id, $conversation_id, $duration_seconds, $file_size, 'whisper-1');
                    $duration_minutes = round($duration_seconds / 60, 2);
                    error_log("💰 [VOICE TRANSCRIPTION DEBUG] Duration tracked: {$duration_seconds} seconds ({$duration_minutes} minutes) for conversation {$conversation_id}");
                }
            }
        } else {
            if (!$message) {
                error_log("⚠️ [VOICE TRANSCRIPTION DEBUG] Transcription failed - duration NOT tracked");
            } else {
                error_log("⚠️ [VOICE TRANSCRIPTION DEBUG] Could not track duration: no duration or file size available");
            }
        }
        
        if ($conversation_id || $message_id) {
            if (!$message_id) {
                // Get the last USER message (not bot message) to avoid overwriting AI responses
                $bot_id = sb_get_bot_id();
                $message_id = sb_isset(sb_db_get('SELECT id FROM sb_messages WHERE conversation_id = ' . sb_db_escape($conversation_id, true) . ' AND user_id != ' . $bot_id . ' ORDER BY id DESC LIMIT 1'), 'id');
            }
            if ($message_id) {
                // Double-check this is not a bot message before updating
                $message_user = sb_isset(sb_db_get('SELECT user_id FROM sb_messages WHERE id = ' . $message_id), 'user_id');
                if ($message_user != sb_get_bot_id()) {
                    if (sb_get_multi_setting('open-ai', 'open-ai-speech-recognition')) {
                        sb_update_message($message_id, $message);
                    } else {
                        sb_db_query('UPDATE sb_messages SET message = "' . sb_db_escape($message) . '" WHERE id = ' . $message_id);
                    }
                    sb_chatbot_log("✅ [VOICE TRANSCRIPTION] Updated user message ID {$message_id} with transcription");
                } else {
                    sb_chatbot_log("⚠️ [VOICE TRANSCRIPTION] Skipped updating message ID {$message_id} - it's a bot message");
                }
            }
        }
    } else {
        error_log("❌ [VOICE TRANSCRIPTION DEBUG] No text in response");
        error_log("❌ [VOICE TRANSCRIPTION DEBUG] Full response structure: " . print_r($response, true));
        sb_error('open-ai-error', 'sb_open_ai_audio_to_text', $response);
    }
    
    return $message;
}

function sb_open_ai_key() {
    // Always use external middleware endpoint - return dummy key (middleware handles authentication)
    return 'middleware-handled';
}

function sb_open_ai_assistant($message, $conversation_id, $human_takeover_check = true) {
    $assistant_id = sb_get_multi_setting('open-ai', 'open-ai-assistant-id');
    $conversation = sb_db_get('SELECT extra_2, department FROM sb_conversations WHERE id = ' . sb_db_escape($conversation_id, true));
    $thread_id = sb_isset($conversation, 'extra_2');
    $department_id = sb_isset($conversation, 'department');
    if ($department_id) {
        $assistants = sb_get_setting('open-ai-assistants');
        if ($assistants && is_array($assistants)) {
            for ($i = 0; $i < count($assistants); $i++) {
                if ($assistants[$i]['open-ai-assistants-department-id'] == $department_id) {
                    $assistant_id = $assistants[$i]['open-ai-assistants-id'];
                    break;
                }
            }
        }
    }
    if (!$assistant_id) {
        return sb_error('open-ai-error', 'sb_open_ai_assistant', 'No assistant ID', true);
    }
    $header = ['Content-Type: application/json', 'OpenAI-Beta: assistants=v2', 'Authorization: Bearer ' . trim(sb_get_multi_setting('open-ai', 'open-ai-key'))];
    $url_part = 'https://api.openai.com/v1/';
    if ($thread_id) {
        $response = sb_curl($url_part . 'threads/' . $thread_id . '/messages', json_encode(['role' => 'user', 'content' => $message], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE), $header);
    }
    $response = sb_curl($url_part . 'threads' . ($thread_id ? '/' . $thread_id : '') . '/runs', json_encode($thread_id ? ['assistant_id' => $assistant_id] : ['assistant_id' => $assistant_id, 'thread' => ['messages' => [['role' => 'user', 'content' => $message]]]], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE), $header);
    $run_id = sb_isset($response, 'id');
    if ($run_id) {
        if (!$thread_id) {
            $thread_id = sb_isset($response, 'thread_id');
            sb_db_query('UPDATE sb_conversations SET extra_2 = "' . sb_db_escape($thread_id) . '" WHERE id = ' . sb_db_escape($conversation_id, true));
        }
        for ($i = 0; $i < 30; $i++) {
            sleep(1);
            $response = json_decode(sb_curl($url_part . 'threads/' . $thread_id . '/runs/' . $run_id, '', $header, 'GET'), true);
            $status = sb_isset($response, 'status');
            if ($status == 'completed') {
                $response = json_decode(sb_curl($url_part . 'threads/' . $thread_id . '/messages', '', $header, 'GET'), true);
                $message = isset($response['data']) ? $response['data'][0]['content'][0]['text']['value'] : '';
                if ($message) {
                    $message = preg_replace('/【[\s\S]+?】/', '', sb_open_ai_text_formatting($message));
                }
                return $message;
            } else if ($status == 'expired') {
                break;
            } else {
                $function_calling = sb_open_ai_function_calling($response, false, $conversation_id);
                if ($function_calling) {
                    if ($human_takeover_check || $function_calling[0] != 'sb-human-takeover') {
                        sb_curl($url_part . 'threads/' . $thread_id . '/runs/' . $run_id . '/submit_tool_outputs', json_encode(['tool_outputs' => [['tool_call_id' => $function_calling[1], 'output' => $function_calling[2]]]], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE), $header);
                    }
                    if ($function_calling[0] == 'sb-human-takeover') {
                        return $function_calling[0];
                    }
                }
            }
        }
    } else if (isset($response['error'])) {
        $error = sb_isset($response['error'], 'message');
        if (strpos($error, 'active run')) {
            $run_id = substr($error, strrpos($error, ' run_') + 1, -1);
            for ($i = 0; $i < 30; $i++) {
                sleep(2);
                if (sb_isset(json_decode(sb_curl($url_part . 'threads/' . $thread_id . '/runs/' . $run_id, '', $header, 'GET'), true), 'status') == 'completed') {
                    return sb_open_ai_assistant($message, $conversation_id, $human_takeover_check);
                }
            }
        }
    }
    return sb_error('open-ai-error', 'sb_open_ai_assistant', $response);
}

function sb_open_ai_data_scraping($conversation_id, $prompt_id) {
    if (!sb_cloud_membership_has_credits('open-ai')) {
        return sb_error('no-credits', 'sb_open_ai_audio_to_text');
    }
    $prompt = sb_open_ai_data_scraping_get_prompts()[$prompt_id];
    if ($prompt_id == 'summary') {
        $messages = sb_get_conversation(false, $conversation_id)['messages'];
        $text = 'Here is the conversation to summarize: ' . PHP_EOL;
        foreach ($messages as $message) {
            $text .= (sb_is_agent($message['user_type']) ? 'Agent' : 'User') . ': ' . $message['message'] . PHP_EOL;
        }
        $response = sb_open_ai_curl('chat/completions', ['model' => sb_open_ai_get_gpt_model(), 'messages' => [['role' => 'developer', 'content' => 'You are a helpful assistant that summarizes conversations between users and agents. Generate a summary of the conversation with the key user questions and agent answers. Only return the summary and nothing else. Do not add any other text. Do not ask questions.'], ['role' => 'user', 'content' => $text]]]);
        $response = sb_isset(sb_isset(sb_isset($response, 'choices', [[]])[0], 'message'), 'content', '');
        $response = [true, $response, false, null, empty($response) ? ['unknow_answer' => true] : []];
    } else {
        $response = sb_open_ai_message($prompt[0] . ' from the user messages. Do not scrape anything else, return only the scraped information separated by breaklines, do not add text. If the information is not included, write exactly "I don\'t know.', false, false, $conversation_id, 'scraping');
    }
    if (!$response || !$response[0]) {
        sb_error('open-ai-error', 'sb_open_ai_data_scrape', $response);
    } else if (empty($response[5]['unknow_answer'])) {
        $lines = preg_split("/\r\n|\n|\r/", $response[1]);
        $text = '';
        if (in_array('duplicate', $prompt[1])) {
            $lines = array_unique($lines);
        }
        for ($i = 0; $i < count($lines); $i++) {
            $line = $lines[$i] . '';
            $lines[$i] = '';

            for ($j = 0; $j < count($prompt[1]); $j++) {
                $check = $prompt[1][$j];
                if (strpos($line, $check) !== false || ($check == 123 && is_numeric($line))) {
                    continue 2;
                }
            }
            $count = count($prompt[2]);
            if ($count) {
                $valid = false;
                for ($j = 0; $j < count($prompt[2]); $j++) {
                    $check = $prompt[2][$j];
                    if (strpos($line, $check) !== false || ($check == 123 && !is_numeric($line))) {
                        $valid = true;
                        break;
                    }
                }
                if (!$valid) {
                    continue;
                }
            }
            $text .= trim($line) . PHP_EOL;
        }
        return $text;
    } else {
        $response = '';
    }
    return $response;
}

function sb_open_ai_data_scraping_get_prompts($type = false) {
    $prompts = ['login' => ['The login details are made up of a URL or IP address, a username or email, and a password. Scrape all login details', [], [], 'Login information'], 'links' => ['Scrape all links and URLs', ['@', 123], ['http', 'www'], 'Links and URLs'], 'contacts' => ['Scrape addresses, phone numbers and emails', ['http'], [], 'Contact information'], 'summary' => ['Generate a summary of the conversation', [], [], 'Summary']];
    if ($type == 'name') {
        foreach ($prompts as $key => $value) {
            $prompts[$key] = sb_($value[3]);
        }
    }
    return $prompts;
}

function sb_open_ai_function_calling($response, $query_tools = false, $conversation_id = false) {
    $function = false;
    $function_name = false;
    $id = false;
    if (sb_isset($response, 'status') == 'requires_action') {
        $response = sb_isset($response, 'required_action');
        if ($response) {
            $response = sb_isset(sb_isset($response, 'submit_tool_outputs'), 'tool_calls');
            if (!empty($response)) {
                $function = sb_isset($response[0], 'function');
                $id = $response[0]['id'];
            }
        }
    } else if (!empty($response['choices'])) {
        $response = sb_isset(sb_isset($response['choices'][0], 'message'), 'tool_calls');
        if (!empty($response)) {
            $function = sb_isset($response[count($response) - 1], 'function');
        }
    }
    if ($function) {
        $function_name = $function['name'];
        if ($function_name == 'sb-human-takeover') {
            return [$function_name, $id, ''];
        }
        if (($function_name == 'sb-shopify' || $function_name == 'sb-shopify-single') && sb_is_cloud()) {
            require_once(SB_CLOUD_PATH . '/account/functions.php');
            $arguments = json_decode($function['arguments'], true);
            if ($arguments) {
                return shopify_ai_function_calling($function_name, $id, $arguments, $query_tools);
            }
        }
        if (defined('SB_WOOCOMMERCE') && !sb_get_setting('wc-disable-bot-integration')) {
            $arguments = json_decode($function['arguments'], true);
            if (sb_woocommerce_open_ai_check_function_name($function_name)) {
                if ($arguments) {
                    return sb_woocommerce_open_ai_function_calling($function_name, $id, $arguments, $query_tools);
                }
            } else if (sb_woocommerce_open_ai_check_function_name($function_name, 2)) {
                return sb_woocommerce_open_ai_function_calling_2($function_name, $id, $arguments);
            }
        }
        $qea = sb_get_external_setting('embedding-texts', []);
        for ($i = 0; $i < count($qea); $i++) {
            $qea[$i][0] = is_array($qea[$i][0]) ? $qea[$i][0] : [$qea[$i][0]]; // Deprecated;
            for ($j = 0; $j < count($qea[$i][0]); $j++) {
                if (substr(sb_string_slug($qea[$i][0][$j], 'slug', true), 0, 20) . '-' . $i == $function_name) {
                    $function['user_id'] = sb_get_active_user_ID();
                    $function['conversation_id'] = $conversation_id;
                    $response = sb_curl($qea[$i][2], $function, $qea[$i][4] ? explode(',', $qea[$i][4]) : [], $qea[$i][3], 30);
                    return [$function_name, $id, $response];
                }
            }
        }
    }
    return false;
}

function sb_open_ai_troubleshoot($debug = false) {
    $message = 'Hello world!';
    $conversation_id = false;
    $response = false;
    if ($debug) {
        $_GET['debug'] = true;
    } else {
        $response = sb_curl('https://api.openai.com/v1/embeddings', '{"model":"text-embedding-3-small","input":["Hello world!"]}', ['Content-Type: application/json', 'Authorization: Bearer ' . sb_open_ai_key()], 'POST');
        $error = sb_isset($response, 'error');
        if ($error) {
            return sb_isset($error, 'message', $error);
        }
    }
    $response = sb_open_ai_message($message);
    if ($response && !sb_is_error($response) && $response[0]) {
        $conversation_id = sb_open_ai_dummy_data([['user', $message]]);
        $response = sb_open_ai_message($message, false, false, $conversation_id);
        if ($response && !sb_is_error($response) && $response[0]) {
            if (sb_get_multi_setting('open-ai', 'open-ai-mode') == 'assistant') {
                $response = sb_open_ai_assistant($message, $conversation_id, false);
                if (sb_is_error($response)) {
                    $response = $response->error;
                    return isset($response['response']) && isset($response['response']['error']) ? $response['response']['error']['message'] : $response['message'];
                }
            }
            if ($response && !sb_is_error($response) && $response[0]) {
                sb_open_ai_dummy_data('delete');
                if ($debug) {
                    return true;
                } else {
                    return sb_open_ai_troubleshoot(true);
                }
            }
        }
    }
    if ($conversation_id) {
        sb_open_ai_dummy_data('delete');
    }
    if (sb_is_error($response)) {
        if ($response->code() == 'no-credits') {
            return str_replace('{R}', '<a href="' . (defined('SB_CLOUD_DOCS') ? SB_CLOUD_DOCS : '') . '#cloud-tokens" target="_blank" class="sb-link-text">' . sb_('here') . '</a>', sb_('Tokens are required to use some features in automatic sync mode. Contact your administrator to add more tokens, or switch to manual sync mode and use your own API key. For more details click {R}.'));
        }
        $response = $response->response() ? $response->response() : ($response->message() ? $response->message() : $response->code());
        return $response;
    }
    return isset($response[1]) && isset($response[1]['error']) ? $response[1]['error']['message'] : $response;
}

function sb_open_ai_html_to_paragraphs($url) {
    error_reporting(E_ERROR | E_PARSE);
    libxml_use_internal_errors(true);
    $response = sb_curl($url, '', [], 'GET-SC');
    if ($response[1] == 200) {
        $paragraphs = [];
        $response = $response[0];
        $html_start = strpos($response, '<html');
        $html_end = strpos($response, '>', $html_start);
        $html_tag_content = substr($response, $html_start, $html_end - $html_start);
        $language = '';
        if (strpos($html_tag_content, 'lang=') !== false) {
            $lang_start = strpos($html_tag_content, 'lang=') + 6;
            $language = strtolower(substr($html_tag_content, $lang_start, strpos($html_tag_content, '"', $lang_start) - $lang_start));
        }
        $body_start = strpos($response, '<body');
        $body_content = substr($response, $body_start, strpos($response, '</body>') - $body_start);
        $body_content = str_replace('><', '> <', $body_content);
        $body_content = str_replace(['<br>', '<br />'], "\n", $body_content);
        $body_content = preg_replace('/<style\b[^<]*(?:(?!<\/style>)<[^<]*)*<\/style>/i', '', $body_content);
        $body_content = preg_replace('/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/i', '', $body_content);
        $duplicate_check_strings = [];
        if ($body_content) {
            preg_match_all('/<a\s[^>]*href=["\'](#.*?)["\']/i', $body_content, $matches);
            foreach ($matches[1] as $match) {
                $match = substr($match, 1);
                $pos = strpos($body_content, 'id="' . $match . '"');
                if (!$pos) {
                    $pos = strpos($body_content, 'id=\'' . $match . '\'');
                }
                if ($pos) {
                    $body_content = substr_replace($body_content, '<p>More details at ' . $url . '#' . $match . '.</p>', strpos($body_content, '>', $pos) + 1, 0);
                }
            }
            preg_match_all('/<a\b[^>]*>.*?<\/a>/is', $body_content, $matches);
            $matches = array_unique($matches[0]);
            foreach ($matches as $match) {
                $match_ = preg_replace('/<img\b[^>]*>/i', '', str_replace('</a>', '', preg_replace('/\s+/', ' ', str_replace(["\r\n", "\r", "\n"], '', $match))));
                $match_ = substr($match_, strpos($match_, '>') + 1);
                if (empty(trim($match_))) {
                    $body_content = str_replace($match, '', $body_content);
                }
            }
            $dom = new DOMDocument();
            @$dom->loadHTML('<head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>' . $body_content);
            $xpath = new DOMXPath($dom);
            $uls = $xpath->query('//ul');
            foreach ($uls as $ul) {
                try {
                    if (isset($ul->nodeValue)) {
                        $code = '';
                        $lis = $xpath->query('.//li', $ul);
                        $index = 0;
                        foreach ($lis as $li) {
                            $sub_uls = isset($li->nodeValue) ? $xpath->query('.//ul', $li) : [];
                            foreach ($sub_uls as $sub_ul) {
                                try {
                                    $li->removeChild($sub_ul);
                                } catch (Exception $e) {
                                }
                            }
                            $text = isset($li->textContent) ? trim($li->textContent) : '';
                            if (str_word_count($text) > 1 && strlen($text) > 10) {
                                $code .= '###B###' . ($index + 1) . '. ' . $text;
                            }
                            $index++;
                        }
                        $ul->nodeValue = '';
                        if ($code) {
                            $ul->appendChild($dom->createTextNode($code));
                        }
                    }
                } catch (Exception $e) {
                }
            }
            $ps = $xpath->query('//p');
            foreach ($ps as $p) {
                $p->nodeValue .= '###B###';
            }
            $spans_labels = $xpath->query('//span | //label');
            foreach ($spans_labels as $el) {
                try {
                    if (isset($el->nodeValue)) {
                        $el->nodeValue = ' ' . $el->nodeValue . ' ';
                    }
                } catch (Exception $e) {
                }
            }
            $as = $xpath->query('//a');
            foreach ($as as $a) {
                try {
                    $href = trim($a->getAttribute('href'));
                    if ($href && $href != '#' && strpos($href, 'javascript:') === false && strpos($href, 'data:') === false) {
                        if (strpos($href, 'http') !== 0 || strpos($href, 'www') !== 0) {
                            $base_url_parts = parse_url($url);
                            $base_protocol = isset($base_url_parts['scheme']) ? $base_url_parts['scheme'] . ':' : '';
                            $base_host = isset($base_url_parts['host']) ? '//' . $base_url_parts['host'] : '';
                            $base_path = isset($base_url_parts['path']) ? rtrim(dirname($base_url_parts['path']), '/') : '';
                            $continue = true;
                            if (substr($href, 0, 2) == "//") {
                                $href = $base_protocol . $href;
                                $continue = false;
                            }
                            if ($href[0] == '/') {
                                $href = $base_protocol . $base_host . $href;
                                $continue = false;
                            }
                            if (preg_match('/^\s*$/', $href)) {
                                $href = '';
                                $continue = false;
                            }
                            if ($continue) {
                                if (substr($href, 0, 2) == './') {
                                    $href = '.' . $href;
                                    $base_full_path = $base_protocol . $base_host . $base_path;
                                    $href = rtrim($base_full_path, '/') . '/' . ltrim($href, '/');
                                } else if (strpos($href, 'http') === false && strpos($href, 'www') === false && strpos($href, 'tel:') === false && strpos($href, 'sms:') === false && strpos($href, 'file:') === false && strpos($href, 'ftp:') === false && strpos($href, 'whatsapp:') === false && strpos($href, 'mailto:') === false) {
                                    $href = $base_protocol . $base_host . '/' . $href;
                                }
                            }
                            while (preg_match('/\/\.\.\//', $href)) {
                                $href = preg_replace('/[^\/]+\/+\.\.\//', '', $href);
                            }
                            $href = str_replace(['."', "/./", '"', "'", '<', '>'], ['', '/', '%22', '%27', '%3C', '%3E'], $href);
                        }
                        $href_text = trim($a->nodeValue);
                        $a->nodeValue = $href_text ? ' [' . $href_text . ': ' . $href . ']' : $href;
                    }
                } catch (Exception $e) {
                }
            }
            $h2s = $xpath->query('//h1/following-sibling::h2[1]');
            foreach ($h2s as $h2) {
                try {
                    $prev = $h2->previousSibling;
                    if ($prev && isset($prev->nodeValue) && $prev->nodeName === 'h1') {
                        $prev->nodeValue .= ' ' . $h2->textContent;
                        $h2->parentNode->removeChild($h2);
                    }
                } catch (Exception $e) {
                }
            }
            $headers = $xpath->query('//h1 | //h2');
            foreach ($headers as $header) {
                try {
                    if (isset($header->nodeValue)) {
                        $header->nodeValue = '###P###' . $header->nodeValue . ' \n';
                    }
                } catch (Exception $e) {
                }
            }
            $all_headers = $xpath->query('//h1 | //h2 | //h3 | //h4 | //h5 | //h6');
            foreach ($all_headers as $header) {
                try {
                    if (isset($header->nodeValue)) {
                        $header->nodeValue = '###P###' . $header->nodeValue;
                    }
                } catch (Exception $e) {
                }
            }
            $text_content = $dom->textContent;
            $list = explode('###P###', $text_content);
            $list_2 = [];
            foreach ($list as $text) {
                try {
                    $text = preg_replace('/\s\s+/', ' ', $text);
                    if (str_word_count($text) > 5 && strlen($text) > 20) {
                        $list_2[] = str_replace('###B###', ' \n ', $text);
                    }
                } catch (Exception $e) {
                }
            }
            $list = [];
            for ($i = 0; $i < count($list_2); $i++) {
                $text = trim($list_2[$i]);
                while (strlen($text) < 300 && count($list_2) > $i + 1) {
                    $text .= (sb_is_string_ends($text) ? '' : ' . ') . trim($list_2[$i + 1]);
                    $i++;
                }
                $text = str_replace([' .', '. \n.'], '.', $text);
                if (substr($text, 0, 10) == '----------') {
                    $text = substr($text, 80);
                }
                while (substr($text, 0, 4) == 'http') {
                    $text = substr($text, strpos($text, ' ') + 1);
                }
                $text = str_replace('. \n.', '.', $text);
                if (strlen($text) > 3500) {
                    $texts = explode('\n', $text);
                    $text = '';
                    foreach ($texts as $j => $t) {
                        if (strlen($text) + strlen($t) < 3500 || $j == count($texts) - 1) {
                            $text .= $t;
                        } else {
                            $temp = sb_open_ai_html_to_paragraphs_2($text, $language, $url);
                            array_push($paragraphs, $temp[0]);
                            $duplicate_check_strings = array_merge($duplicate_check_strings, $temp[1]);
                            $text = '';
                        }
                    }
                } else {
                    $temp = sb_open_ai_html_to_paragraphs_2($text, $language, $url);
                    array_push($paragraphs, $temp[0]);
                    $duplicate_check_strings = array_merge($duplicate_check_strings, $temp[1]);
                }
            }
        }

        // Check for duplicated content
        $embedding_sources = sb_get_external_setting('embedding-sources', []);
        $count = count($duplicate_check_strings);
        $count_paragraphs = count($paragraphs);
        foreach ($embedding_sources as $key => $value) {
            if (!sb_open_ai_is_file($key) && sb_isset(parse_url($url), 'host') == sb_isset(parse_url($key), 'host')) {
                for ($i = 0; $i < count($value); $i++) {
                    $text = implode('', array_column(sb_open_ai_embeddings_get_file($value[$i], true), 'text'));
                    for ($y = 0; $y < $count; $y++) {
                        $duplicate_check_string = trim($duplicate_check_strings[$y]);
                        if (strpos($text, $duplicate_check_string) !== false) {
                            for ($j = 0; $j < $count_paragraphs; $j++) {
                                $paragraphs[$j][0] = trim(str_replace($duplicate_check_string, '', $paragraphs[$j][0]));
                            }
                        }
                    }
                }
            }
        }
        return [$paragraphs, 200];
    }
    return $response;
}

function sb_open_ai_html_to_paragraphs_2($text, $language, $url) {
    if (substr($text, 0, 10) == '----------') {
        $text = substr($text, 80);
    }
    return [[preg_replace('!\s+!', ' ', str_replace(['\\n', '\n'], ' ', $text)), $language, $url], explode("\n", str_replace(['\\n', '\n'], "\n", $text))];
}

function sb_open_ai_trainig_server_side() {
    ignore_user_abort(true);
    set_time_limit(900);
    $embedding_keys = sb_open_ai_get_training_source_names();
    sb_open_ai_embeddings_delete('all-website');
    for ($i = 0; $i < count($embedding_keys); $i++) {
        $key = $embedding_keys[$i];
        if (sb_open_ai_is_file($key) || in_array($key, ['sb-conversations', 'sb-articles', 'sb-database'])) {
            continue;
        }
        $urls = strpos($key, '.xml') ? sb_get_sitemap_urls($key) : [$key];
        for ($j = 0; $j < count($urls); $j++) {
            $paragraphs = sb_isset(sb_open_ai_html_to_paragraphs($urls[$j]), 0);
            if (count($paragraphs)) {
                $response = sb_open_ai_embeddings_generate($paragraphs, $urls[$j]);
                if ($response[1] == 'chars-limit-exceeded') {
                    die($response[1]);
                }
            }
        }
    }
    sb_open_ai_articles_training();
    return true;
}

function sb_open_ai_get_training_source_names() {
    return array_keys(sb_get_external_setting('embedding-sources', []));
}

function sb_open_ai_playground_message($messages) {
    $GLOBALS['SB_OPEN_AI_PLAYGROUND'] = [];
    $response = false;
    $count = $messages ? count($messages) : false;
    if ($count) {
        sb_db_query('DELETE FROM sb_users WHERE first_name = "open-ai-temp-user"');
        $conversation_id = sb_open_ai_dummy_data($messages);
        $message = $messages[$count - 1][1];
        if ($count > 1 && strpos($messages[$count - 2][1], 'id="sb-human-takeover"') && $message == sb_dialogflow_get_human_takeover_settings()['confirm']) {
            $response = [true, sb_dialogflow_get_human_takeover_settings()['message_confirmation']];
        } else {
            $response = sb_open_ai_message($message, false, false, $conversation_id);
        }
        if (!sb_is_error($response)) {
            $response[1] = $response[0] ? preg_replace("/(\n){3,}/", "\n\n", str_replace(["\r", "\t"], "", is_string($response[1]) || empty($response[1][0]) ? $response[1] : $response[1][0]['message'])) : sb_isset(sb_isset($response[1], 'error'), 'message');
            sb_open_ai_dummy_data('delete');
            array_push($response, $conversation_id);
        }
    }
    return $response;
}

function sb_open_ai_dummy_data($messages) {
    sb_db_query('DELETE FROM sb_users WHERE first_name = "open-ai-temp-user"');
    if ($messages === 'delete') {
        return;
    }
    $user_id = sb_db_query('INSERT INTO sb_users(first_name, last_name, user_type, token, creation_time) VALUES ("open-ai-temp-user", "", "lead", "open-ai-temp-user", NOW())', true);
    $conversation_id = sb_db_query('INSERT INTO sb_conversations(user_id, title, creation_time) VALUES (' . $user_id . ', "open-ai-temp-conversation", NOW())', true);
    $query = '';
    for ($i = 0; $i < count($messages); $i++) {
        $query .= '(' . (sb_is_agent($messages[$i][0]) ? sb_get_bot_id() : $user_id) . ', ' . $conversation_id . ', "' . sb_db_escape($messages[$i][1]) . '", "", "' . sb_db_json_escape(sb_isset($messages[$i], 2, '')) . '", NOW()),';
    }
    if ($query) {
        sb_db_query('INSERT INTO sb_messages(user_id, conversation_id, message, attachments, payload, creation_time) VALUES ' . substr($query, 0, -1));
    }
    return $conversation_id;
}

function sb_open_ai_is_file($url) {
    $extension = strtolower(pathinfo($url, PATHINFO_EXTENSION));
    return in_array($extension, ['pdf', 'txt', 'csv', 'json']) ? $extension : false;
}

function sb_open_ai_execute_set_data($user_data) {
    if (sb_is_agent()) {
        return false;
    }
    $full_name = sb_isset($user_data, 'full_name');
    if ($full_name) {
        $full_name = sb_split_name($full_name);
        $user_data['first_name'] = $full_name[0];
        $user_data['last_name'] = $full_name[1];
    }
    return sb_update_user(sb_get_active_user_ID(), $user_data, $user_data, true, true);
}

function sb_open_ai_execute_actions($data, $conversation_id) {
    $client_side_payload = [];
    $attachments_response = [];
    for ($i = 0; $i < count($data); $i++) {
        $action = $data[$i];
        switch ($action[0]) {
            case 'tags':
                sb_tags_update($conversation_id, explode(strpos($action[1], '|') ? '|' : ',', $action[1]), true);
                break;
            case 'agent':
                sb_update_conversation_agent($conversation_id, $action[1]);
                break;
            case 'department':
                sb_update_conversation_department($conversation_id, $action[1]);
                break;
            case 'send_email_agents':
            case 'send_email':
            case 'transcript_email':
            case 'archive_conversation':
                $is_archive_conversation = $action[0] == 'archive_conversation';
                $is_transcript = $action[0] == 'transcript_email' || $is_archive_conversation;
                if ($is_archive_conversation) {
                    sb_update_conversation_status($conversation_id, 3);
                    if (sb_get_multi_setting('close-message', 'close-active')) {
                        sb_close_message($conversation_id, sb_get_bot_id());
                    }
                    $client_side_payload['event'] = 'conversation-status-update-3';
                }
                if ((!$is_archive_conversation || sb_get_multi_setting('close-message', 'close-transcript')) && sb_isset(sb_get_active_user(), 'email')) {
                    $attachments = [];
                    if ($is_transcript) {
                        $transcript = sb_transcript($conversation_id);
                        $attachments = [[$transcript, $transcript]];
                    }
                    $bot = sb_db_get('SELECT profile_image, first_name FROM sb_users WHERE user_type = "bot" LIMIT 1');
                    sb_email_create($action[0] == 'send_email_agents' ? 'agents' : sb_get_active_user_ID(), $bot['first_name'], $bot['profile_image'], $is_transcript ? sb_get_multi_setting('transcript', 'transcript-message', '') : str_replace('|', ',', $action[1]), $attachments, true, $conversation_id);
                }
                break;
            case 'transcript':
                $transcript = sb_transcript($conversation_id);
                array_push($attachments_response, [$transcript, $transcript]);
                break;
            case 'redirect':
                $client_side_payload['redirect'] = 'https://' . str_replace('https://', '', $action[1]);
                break;
            case 'open_article':
                $client_side_payload['open_article'] = $action[1];
                break;
            case 'human_takeover':
                sb_dialogflow_human_takeover($conversation_id);
                break;
        }
    }
    return ['client_side_payload' => $client_side_payload, 'attachments' => $attachments_response];
}

function sb_open_ai_send_fallback_message($conversation_id) {
    sb_send_message(sb_get_bot_id(), $conversation_id, sb_t(sb_get_multi_setting('open-ai', 'open-ai-fallback-message', 'Sorry, I didn\'t get that. Can you rephrase?'), sb_get_user_language(sb_get_active_user_ID())));
}

/*
 * -----------------------------------------------------------
 * FLOWS
 * -----------------------------------------------------------
 *
 * 1. Save the flows
 * 2. Return the flows
 * 3. Return the block message to send to the user
 * 4. Return a block by the string identifier
 * 5. Return the next block container of the given block
 * 6. Send the start message for flows that start on new converstations
 *
 */

function sb_flows_save($flows) {
    $flows = json_decode($flows, true);
    $previous_flows = sb_flows_get();
    $response = sb_save_external_setting('open-ai-flows', $flows);
    if ($response === true) {
        $paragraphs = [];
        $updated_flows = [];
        for ($i = 0; $i < count($flows); $i++) {
            $flow_name = 'flow-' . $flows[$i]['name'];
            $is_updated = true;

            // Check if the flow has been updated
            for ($j = 0; $j < count($previous_flows); $j++) {
                if ($previous_flows[$j] == $flows[$i]) {
                    $is_updated = false;
                    break;
                }
            }

            // Train the chatbot
            if ($is_updated) {
                $steps = $flows[$i]['steps'];
                $count = count($steps) - 1;
                for ($j = 0; $j < $count; $j++) {
                    $block_cnts = $steps[$j];
                    $index = 0;
                    for ($y = 0; $y < count($block_cnts); $y++) {
                        $blocks = $block_cnts[$y];
                        for ($x = 0; $x < count($blocks); $x++) {
                            $block = $blocks[$x];
                            if ($block['type'] == 'start' && $block['start'] == 'message' && !sb_isset($block, 'disabled')) {
                                $block_cnts_next_step = $steps[$j + 1];
                                $answer = '';
                                $answer_attachments = [];
                                $blocks_next = $block_cnts_next_step[$index];
                                for ($k = 0; $k < count($blocks_next); $k++) {
                                    $answer_block = sb_flows_get_block_code($blocks_next[$k], $flows[$i]['name'] . '_' . ($j + 1) . '_' . $index . '_' . $k, false) . ' ';
                                    $answer = sb_flows_merge_actions($answer, $answer_block);
                                    if (!empty($blocks_next[$k]['attachments'])) {
                                        $answer_attachments = array_merge($answer_attachments, $blocks_next[$k]['attachments']);
                                    }
                                }
                                if ($answer || !empty($answer_attachments)) {
                                    $extra = [];
                                    if (!empty($block['conditions'])) {
                                        $extra['conditions'] = $block['conditions'];
                                    }
                                    if (!empty($answer_attachments)) {
                                        $extra['attachments'] = $answer_attachments;
                                    }
                                    if (is_string($block['message'])) // Deprecated
                                        $block['message'] = [['message' => $block['message']]]; // Deprecated
                                    $extra = empty($extra) ? false : $extra;
                                    for ($k = 0; $k < count($block['message']); $k++) {
                                        array_push($paragraphs, [[$block['message'][$k]['message'], trim($answer)], false, $flow_name, $extra]);
                                    }
                                }
                                $index++;
                            }
                        }
                    }
                }
                array_push($updated_flows, $flow_name);
            }
        }

        // Delete the previous embeddings
        $embedding_sources_all = sb_get_external_setting('embedding-sources');
        $embedding_sources = sb_isset($embedding_sources_all, 'sb-flows', []);
        $embedding_sources_new = [];
        $flow_names = array_column($flows, 'name');
        for ($i = 0; $i < count($embedding_sources); $i++) {
            $embeddings = sb_open_ai_embeddings_get_file($embedding_sources[$i], true);
            $embeddings_new = [];
            for ($y = 0; $y < count($embeddings); $y++) {
                if (!in_array($embeddings[$y]['source'], $updated_flows) && in_array(substr($embeddings[$y]['source'], 5), $flow_names)) {
                    array_push($embeddings_new, $embeddings[$y]);
                }
            }
            $file_path = sb_open_ai_embeddings_get_file($embedding_sources[$i]);
            if (empty($embeddings_new)) {
                sb_file_delete($file_path);
            } else {
                array_push($embedding_sources_new, $embedding_sources[$i]);
                if ($embeddings_new != $embeddings) {
                    sb_file($file_path, json_encode($embeddings_new, JSON_UNESCAPED_UNICODE));
                }
            }
        }
        if ($embedding_sources_new != $embedding_sources) {
            $embedding_sources_all['sb-flows'] = $embedding_sources_new;
            sb_save_external_setting('embedding-sources', $embedding_sources_all);
        }

        // Return
        $response = sb_open_ai_embeddings_generate($paragraphs, 'sb-flows');
        return $response[0] ? true : $response;
    }
    return $response;
}

function sb_flows_get($flow_name = false) {
    $flows = sb_get_external_setting('open-ai-flows', []);
    if ($flow_name) {
        for ($i = 0; $i < count($flows); $i++) {
            if ($flows[$i]['name'] == $flow_name) {
                return $flows[$i];
            }
        }
        return false;
    }
    return $flows;
}

function sb_flows_get_block_code($block, $flow_identifier, $is_merge_fields = true) {
    switch ($block['type']) {
        case 'button_list':
            $options_text = '';
            for ($i = 0; $i < count($block['options']); $i++) {
                $options_text .= $block['options'][$i] . ',';
            }
            return '[chips id="flow_' . $flow_identifier . '" options="' . substr($options_text, 0, -1) . '" message="' . ($is_merge_fields ? sb_merge_fields($block['message']) : $block['message']) . '"]';
        case 'message':
            return $is_merge_fields ? sb_merge_fields($block['message']) : $block['message'];
        case 'video':
            preg_match('/(?:v=|\/)([a-zA-Z0-9_-]{11})/', $block['url'], $matches);
            return $matches ? ($is_merge_fields ? sb_merge_fields($block['message']) : $block['message']) . ' [video type="' . (strpos($block['url'], 'vimeo') ? 'vimeo' : 'youtube') . '" id="' . $matches[1] . '"]' : false;
        case 'get_user_details':
            return '[action flow-so="' . $flow_identifier . '"]';
        case 'action':
        case 'set_data':
            $string = '';
            $slugs = $block['type'] == 'action' ? ['actions', 'actions'] : ['data', 'set-data'];
            $items = $block[$slugs[0]];
            for ($i = 0; $i < count($items); $i++) {
                $string .= $items[$i][0] . (empty($items[$i][1]) ? '' : ':' . str_replace(',', '|', $items[$i][1])) . ',';
            }
            return '[action ' . $slugs[1] . '="' . substr($string, 0, -1) . '"]';
        case 'rest_api':
            return '[action rest-api="' . $flow_identifier . '"]';
        case 'condition':
            $flow_identifier = explode('_', $flow_identifier);
            $next_block_cnt = sb_flows_get_next_block_cnt($flow_identifier[0], $flow_identifier[1], $flow_identifier[2], sb_automations_validate($block['conditions'], true) ? 0 : 1);
            $response = '';
            if ($next_block_cnt) {
                for ($i = 0; $i < count($next_block_cnt[0]); $i++) {
                    $block_code = sb_flows_get_block_code($next_block_cnt[0][$i], $flow_identifier[0] . '_' . ($flow_identifier[1] + 1) . '_' . $next_block_cnt[1] . '_' . $i);
                    if (strpos($block_code, '[action ') !== false) {
                        $response = sb_flows_merge_actions($response, $block_code);
                    } else {
                        $response .= ' ' . $block_code;
                    }
                }
            }
            return $response;
    }
    return false;
}

function sb_flows_get_by_string($flow_identifier, $type = 'block') {
    $flow_identifier = explode('_', $flow_identifier);
    $flow = sb_flows_get($flow_identifier[0]);
    $response = false;
    if ($flow) {
        $flow = $flow['steps'][$flow_identifier[1]];
        switch ($type) {
            case 'block_cnts':
                $response = $flow;
                break;
            case 'blocks':
                $response = $flow[$flow_identifier[2]];
                break;
            case 'block':
                $response = $flow[$flow_identifier[2]][$flow_identifier[3]];
                break;
        }
        $response['index'] = $flow_identifier;
    }
    return $response;
}

function sb_flows_get_next_block_cnt($flow_name, $current_step_index, $current_block_cnt_index, $current_connector_index = 0) {
    $flow = sb_isset(sb_flows_get($flow_name), 'steps');
    if ($flow && isset($flow[$current_step_index + 1])) {
        $current_block_cnts = $flow[$current_step_index];
        $next_block_cnt_index = $current_connector_index;
        for ($i = 0; $i < $current_block_cnt_index; $i++) {
            $blocks = $current_block_cnts[$i];
            for ($j = 0; $j < count($blocks); $j++) {
                if ($blocks[$j]['type'] == 'button_list') {
                    $next_block_cnt_index += count($blocks[$j]['options']);
                } else if ($blocks[$j]['type'] == 'get_user_details') {
                    $next_block_cnt_index++;
                } else if ($blocks[$j]['type'] == 'condition') {
                    $next_block_cnt_index += 2;
                }
            }
        }
        return [$flow[$current_step_index + 1][$next_block_cnt_index], $next_block_cnt_index];
    }
    return false;
}

function sb_flows_on_conversation_start_or_load($messages, $language, $conversation_id, $is_on_load = false) {
    $flows = sb_flows_get();
    $response = false;
    for ($i = 0; $i < count($flows); $i++) {
        $flow = $flows[$i];
        if ($flow) {
            $start_step = $flow['steps'][0][0][0];
            if ($start_step['start'] == ($is_on_load ? 'load' : 'conversation') && !$start_step['disabled'] && sb_automations_validate($start_step['conditions'], true)) {
                $next_block_cnt = sb_isset($flow['steps'][1], 0, []);
                $code = '';
                if (!empty($next_block_cnt)) {
                    $flow_id = $flow['name'] . '_1_0_';
                    for ($j = 0; $j < count($next_block_cnt); $j++) {
                        $code = sb_flows_merge_actions($code, sb_flows_get_block_code($next_block_cnt[$j], $flow_id . $j));
                    }
                }
                if ($is_on_load) {
                    return $code;
                }
                $action = sb_flows_execute($code, $messages, $language, $conversation_id);
                sb_send_message(sb_get_bot_id(), $conversation_id, $action[0] ? $action[0] : $code, $action[2]);
                $response = $action[0] ? $action[0] : $code;
            }
        }
    }
    return $response;
}

function sb_flows_execute($message, $messages, $language, $conversation_id) {
    global $SB_OPEN_AI_PLAYGROUND;
    $action = sb_get_shortcode($message, 'action');
    $count = count($messages);
    $response = false;
    $attachments_response = [];
    $client_side_payload = [];
    if ($action) {
        $response = str_replace($action['shortcode'], '', $message);
        $flow_shortcode = sb_isset($action, 'flow-so');
        if ($flow_shortcode) {
            $user_message_payload = $count ? json_decode(sb_isset($messages[$count - 1], 'payload', '{}'), true) : [];
            $user_message_payload['flow_so'] = $flow_shortcode;
            $block = sb_flows_get_by_string($flow_shortcode);
            if ($count) {
                sb_db_query('UPDATE sb_messages SET payload = "' . sb_db_json_escape($user_message_payload) . '" WHERE id = ' . $messages[$count - 1]['id']);
            }
            if ($SB_OPEN_AI_PLAYGROUND !== null) {
                $SB_OPEN_AI_PLAYGROUND['payload'] = $user_message_payload;
            }
            $response = sb_merge_fields(sb_t($block['message'], $language ? (is_string($language) ? $language : $language[0]) : false));
        }
        if (isset($action['set-data'])) {
            $data = explode(',', $action['set-data']);
            $user_data = [];
            for ($i = 0; $i < count($data); $i++) {
                $data_item = explode(':', $data[$i]);
                $user_data[$data_item[0]] = $data_item[1];
            }
            sb_open_ai_execute_set_data($user_data);
        }
        if (isset($action['actions'])) {
            $data = explode(',', $action['actions']);
            $execute_actions = sb_open_ai_execute_actions(array_map(function ($item) {
                return explode(':', $item);
            }, $data), $conversation_id);
            $client_side_payload = $execute_actions['client_side_payload'];
            $attachments_response = $execute_actions['attachments'];
        }
        if (isset($action['rest-api'])) {
            $block = sb_flows_get_by_string($action['rest-api']);
            if ($block) {
                $headers = array_map(function ($items) {
                    return implode(':', $items);
                }, $block['headers']);
                $body = json_decode(sb_isset($block, 'body', '{}'), true);
                $body['sb'] = ['user' => sb_get_active_user(), 'user_language' => sb_get_user_language(sb_get_active_user_ID())];
                $body = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $response_call = sb_curl($block['url'], $body, $headers, $block['method'], false, ['Content-Type: application/json', 'Content-Length: ' . strlen($body)]);
                $response_rest_api = is_array($response_call) ? $response_call : json_decode($response_call, true);
                $save_response = sb_isset($block, 'save_response');
                if ($save_response) {
                    $user_data = [];
                    for ($i = 0; $i < count($save_response); $i++) {
                        $keys = explode('.', $save_response[$i][1]);
                        $response_rest_api_now = $response_rest_api;
                        foreach ($keys as $key) {
                            if (isset($response_rest_api_now[$key])) {
                                $response_rest_api_now = $response_rest_api_now[$key];
                            } else {
                                $response_rest_api_now = false;
                                break;
                            }
                        }
                        if ($response_rest_api_now) {
                            $user_data[$save_response[$i][0]] = $response_rest_api_now;
                        }
                        if (!empty($user_data)) {
                            sb_update_user(sb_get_active_user_ID(), $user_data, $user_data, true, true);
                        }
                    }
                }
            }
        }
    }
    return [$response, $client_side_payload, $attachments_response, $action];
}

function sb_flows_merge_actions($actions_string, $action_string) {
    if (strpos($actions_string, '[action ') === false || strpos($action_string, '[action ') === false) {
        return $actions_string . ' ' . $action_string;
    }
    return str_replace('[action', '[action ' . str_replace(['[action', ']'], '', $action_string), $actions_string);
}

function sb_flows_get_open_ai_message_response($flow_name, $current_step_index, $current_block_cnt_index, $current_connector_index, $payload) {
    $next_block_cnt = sb_flows_get_next_block_cnt($flow_name, $current_step_index, $current_block_cnt_index, $current_connector_index);
    $response = false;
    if ($next_block_cnt) {
        $response = '';
        for ($i = 0; $i < count($next_block_cnt[0]); $i++) {
            $next_flow_name = $flow_name . '_' . ($current_step_index + 1) . '_' . $next_block_cnt[1] . '_' . $i;
            $block_code = sb_flows_get_block_code($next_block_cnt[0][$i], $next_flow_name);
            if (strpos($block_code, '[action ') !== false) {
                if ($next_block_cnt[0][$i]['type'] == 'get_user_details') {
                    $payload['flow_so'] = $next_flow_name;
                }
                $response = sb_flows_merge_actions($response, $block_code);
            } else {
                $response .= ' ' . $block_code;
            }
        }
    }
    $attachments = sb_isset($next_block_cnt[0][0], 'attachments');
    if ($attachments) {
        for ($i = 0; $i < count($attachments); $i++) {
            $attachments[$i] = [basename($attachments[$i]), $attachments[$i]];
        }
        $payload['attachments'] = $attachments;
    }
    return [$response, $payload];
}

function sb_open_ai_get_max_tokens($model) {
    $max_tokens_list = ['gpt-3.5-turbo' => 16385, 'gpt-3.5-turbo-instruct' => 4096, 'gpt-4' => 8192, 'gpt-4-turbo' => 128000, 'gpt-4o' => 128000, 'gpt-4o-mini' => 128000, 'o1' => 200000, 'o1-mini' => 128000, 'o3-mini' => 200000, 'o4-mini' => 200000, 'gpt-4.1-nano' => 1047576, 'gpt-4.1-mini' => 1047576, 'gpt-4.1' => 1047576];
    $open_ai_max_tokens = sb_isset($max_tokens_list, $model);
    if (!$open_ai_max_tokens) {
        foreach ($max_tokens_list as $key => $value) {
            if (strpos($model, $key) !== false) {
                return $value;
            }
        }
        return 99999;
    }
    return $open_ai_max_tokens;
}

/*
 * -----------------------------------------------------------
 * machinery ASSISTANT
 * -----------------------------------------------------------
 *
 * machinery Assistant integration functions for industrial machine support
 *
 */

/**
 * Download image from MinIO using authenticated request
 */
function sb_machinery_assistant_download_minio_image($minio_url) {
    // MinIO credentials
    $access_key = 'SapientaMinio';
    $secret_key = 'SapReady7^&';
    
    // Parse MinIO URL to get bucket and object key
    // URL format: http://172.211.100.52:9000/images-test/uploads/2025/09/29/filename.png
    $parsed = parse_url($minio_url);
    $path_parts = explode('/', trim($parsed['path'], '/'));
    $bucket = $path_parts[0]; // images-test
    $object_key = implode('/', array_slice($path_parts, 1)); // uploads/2025/09/29/filename.png
    
    error_log("🔐 [MACHINERY ASSISTANT] Downloading MinIO image: {$bucket}/{$object_key}");
    
    // Create presigned URL for GET request
    $expires = time() + 300; // 5 minutes
    $resource = "/{$bucket}/{$object_key}";
    $string_to_sign = "GET\n\n\n{$expires}\n{$resource}";
    $signature = base64_encode(hash_hmac('sha1', $string_to_sign, $secret_key, true));
    $signature = urlencode($signature);
    
    // Build presigned GET URL
    $presigned_url = $parsed['scheme'] . '://' . $parsed['host'] . ':' . $parsed['port'] . $resource . '?' .
                     "AWSAccessKeyId=" . urlencode($access_key) .
                     "&Expires={$expires}" .
                     "&Signature={$signature}";
    
    error_log("🌐 [MACHINERY ASSISTANT] Using presigned GET URL for MinIO image");
    
    // Download using presigned URL
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $presigned_url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => true
    ]);
    
    $content = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error) {
        error_log("❌ [MACHINERY ASSISTANT] cURL Error downloading MinIO image: {$error}");
        return false;
    }
    
    if ($http_code === 200) {
        error_log("✅ [MACHINERY ASSISTANT] Successfully downloaded MinIO image (" . strlen($content) . " bytes)");
        return $content;
    } else {
        error_log("❌ [MACHINERY ASSISTANT] Failed to download MinIO image: HTTP {$http_code}");
        return false;
    }
}

function sb_machinery_assistant_message($message, $conversation_id = false, $extra = false, $attachments = []) {
    $att_count = count($attachments);
    $msg_preview = strlen($message) > 50 ? substr($message, 0, 50) . '...' : $message;
    sb_chatbot_log("🤖 [MACHINERY AI] Request: '{$msg_preview}' | conv:{$conversation_id} | attachments:{$att_count}");
    
    if (sb_is_cloud()) {
        sb_cloud_membership_validation(true);
    }
    
    $api_key = sb_machinery_assistant_key();
    $plant_name = sb_get_multi_setting('machinery-assistant', 'machinery-assistant-plant-name');
    
    if (!$api_key) {
        return sb_error('machinery-assistant-error', 'sb_machinery_assistant_message', 'Missing API key');
    }
    
    // Plant name is optional - use default if not provided
    if (!$plant_name) {
        $plant_name = 'default-project';
        sb_chatbot_log("🔧 [MACHINERY] Using default project name: {$plant_name}");
    }
    
    // Get user language and settings
    $language = strtolower(sb_isset($extra, 'language'));
    $user_id = sb_isset($extra, 'user_id', sb_get_active_user_ID());
    $attachments_response = [];
    $payload = [];
    $client_side_payload = [];
    
    // Voice transcription is now handled earlier in sb_send_message()
    // Machinery assistant receives only transcribed text, not audio files
    
    // Human takeover settings
    $human_takeover_settings = sb_dialogflow_get_human_takeover_settings();
    $human_takeover_active = $human_takeover_settings['active'];
    $dialogflow_active = sb_chatbot_active(true, false);
    
    // Check for human takeover
    if (!$dialogflow_active && $human_takeover_active && $conversation_id) {
        $is_human_takeover = sb_dialogflow_is_human_takeover($conversation_id);
        if ($is_human_takeover) {
            $time = sb_gmt_now(600, true);
            $message_fallback = $human_takeover_active ? $human_takeover_settings['message_fallback'] : false;
            
            // Check if agent is online
            $messages = sb_db_get('SELECT A.id, A.message, A.payload, A.user_id, A.creation_time, B.user_type FROM sb_messages A, sb_users B, sb_conversations C WHERE A.conversation_id = ' . sb_db_escape($conversation_id, true) . ' AND A.conversation_id = C.id AND B.id = A.user_id ORDER BY A.id ASC LIMIT 1000', false);
            $count = count($messages);
            
            for ($i = $count - 1; $i > -1; $i--) {
                if (sb_is_agent($messages[$i]['user_type'], true) && sb_is_user_online($messages[$i]['user_id'])) {
                    return [true, false];
                }
            }
            
            if ($message_fallback) {
                for ($i = $count - 1; $i > -1; $i--) {
                    if (strpos($messages[$i]['payload'], 'human-takeover-message-fallback')) {
                        if (strtotime($messages[$i]['creation_time']) > $time) {
                            $message_fallback = false;
                        }
                        break;
                    }
                }
                if ($message_fallback) {
                    sb_send_message(sb_get_bot_id(), $conversation_id, $message_fallback, $attachments_response, false, ['human-takeover-message-fallback' => true]);
                    return [true, $message_fallback, false, true];
                }
            }
            
            if (sb_isset($human_takeover_settings, 'disable_chatbot')) {
                return [true, false];
            }
        }
    }
    
    // Get or create chat ID
    $chat_id = sb_machinery_assistant_get_chat_id($conversation_id, $plant_name);
    if (sb_is_error($chat_id)) {
        return $chat_id;
    }
    
    // Process image attachments
    $image_base64 = null;
    $image_urls = [];
    $attachments = sb_json_array($attachments);
    foreach ($attachments as $att) {
        // Skip voice messages - they're handled separately above
        if (strpos($att[0], 'voice_message') !== false) {
            continue;
        }
        // $att[1] is the URL/value in your attachment tuple
        if (preg_match('/\.(jpe?g|png|webp|gif|bmp|tiff?)$/i', $att[1])) {
            $image_urls[] = $att[1];
        }
    }
    
    // Send image URL directly to machinery assistant
    $image_url = null;
    if (!empty($image_urls)) {
        $image_url = $image_urls[0]; // Take first image only as API supports single image
        
        // Convert local URLs to MinIO ngrok URLs for AI access (same as OpenAI does)
        if (strpos($image_url, '/uploads/') !== false || strpos($image_url, '/script/uploads/') !== false) {
            // Extract the date folder and filename from the path
            // Format: /uploads/16-10-25/filename.jpg or /script/uploads/16-10-25/filename.jpg
            if (preg_match('/\/uploads\/([^\/]+)\/([^\/]+\.(jpe?g|png|webp|gif|bmp|tiff?))$/i', $image_url, $matches)) {
                $date_folder = $matches[1];  // e.g., "16-10-25"
                $filename = $matches[2];      // e.g., "image.jpg"
                
                // Convert date format from DD-MM-YY to YYYY/MM/DD
                if (preg_match('/^(\d{2})-(\d{2})-(\d{2})$/', $date_folder, $date_parts)) {
                    $day = $date_parts[1];
                    $month = $date_parts[2];
                    $year = '20' . $date_parts[3];  // Assume 20xx for 2-digit year
                    $minio_date_path = $year . '/' . $month . '/' . $day;
                } else {
                    // Fallback to current date if parsing fails
                    $minio_date_path = date('Y/m/d');
                }
                
                // Construct MinIO ngrok URL (dynamic)
                $minio_base = sb_get_minio_ngrok_url();
                $minio_url = $minio_base . '/images-test/uploads/' . $minio_date_path . '/' . $filename;
                error_log("🔄 [MACHINERY ASSISTANT] Converting local image URL to MinIO ngrok for AI access");
                error_log("   Original: {$image_url}");
                error_log("   Date folder: {$date_folder} → MinIO path: {$minio_date_path}");
                error_log("   MinIO: {$minio_url}");
                $image_url = $minio_url;
            }
        }
        
        error_log("🖼️ [MACHINERY ASSISTANT] Sending image URL to AI: {$image_url}");
    }
    
    // If message is empty but there's an image, provide a default prompt
    if (empty(trim($message)) && $image_url) {
        $message = "What is this? Please analyze this image.";
        error_log("📝 [MACHINERY ASSISTANT] Image-only message detected - using default prompt");
    }
    
    // Send message to Machinery Assistant (matching API schema exactly)
    $post_data = [
        'chatID' => $chat_id,
        'userPrompt' => $message
    ];
    
    // Add image URL if available - using correct field name 'image' per API schema
    if ($image_url) {
        $post_data['image'] = $image_url;  // Fixed: API expects 'image', not 'image_url'
        error_log("🔗 [MACHINERY ASSISTANT] Added image to request: {$image_url}");
    }
    
    $response = sb_machinery_assistant_curl('legacy/', $post_data);
    
    if (isset($response['prompt'])) {
        $response_text = $response['prompt'];
        
        // ✅ FUZZY LOGIC: Check response quality
        // Ensure message is a string for quality checking
        $user_message = is_string($message) ? $message : (string) $message;
        list($is_quality_response, $quality_score, $quality_reasons) = sb_ai_response_quality_check($response_text, $user_message);
        
        // Log response with preview (truncated to 100 chars)
        $response_preview = strlen($response_text) > 100 ? substr($response_text, 0, 100) . '...' : $response_text;
        $status_icon = $quality_score >= 50 ? '✅' : '⚠️';
        sb_chatbot_log("{$status_icon} [MACHINERY AI] Response: \"{$response_preview}\" | score:{$quality_score}/100");
        
        // Check if user explicitly requested human connection
        $user_requested_human = sb_dialogflow_is_user_requesting_human($message);
        
        // If quality is too low and human takeover is active, handle based on mode
        if (!$is_quality_response && $conversation_id && $human_takeover_active) {
            error_log("⚠️ [MACHINERY] Low quality response detected (score: {$quality_score})");
            error_log("⚠️ [MACHINERY] Quality issues: " . json_encode($quality_reasons));
            
            // Check if auto mode is enabled or user explicitly requested human
            if ($human_takeover_settings['auto'] || $user_requested_human) {
                $reason = $user_requested_human ? 'user requested' : 'auto mode';
                sb_chatbot_log("👨‍💼 [HUMAN TAKEOVER] Routing to agent ({$reason}) | conv:{$conversation_id}");
            } else {
                sb_chatbot_log("🔘 [CHOICE CHIPS] Showing options: 'Try Sapienta AI' or 'Talk to Real Person' | conv:{$conversation_id}");
            }
            
            // Check if human takeover is not already active
            if (!sb_dialogflow_is_human_takeover($conversation_id)) {
                // Return special flag to trigger human takeover in parent function
                // The parent function will check auto mode and show chips if manual
                // Include user_requested_human flag in payload
                return [true, 'sb-human-takeover', false, false, false, $client_side_payload, $attachments_response, ['quality_score' => $quality_score, 'reasons' => $quality_reasons, 'user_requested_human' => $user_requested_human, 'is_auto' => $human_takeover_settings['auto']]];
            }
        }
        
        // Save message to database if conversation exists and not in special modes
        if ($conversation_id && !sb_isset($extra, 'smart_reply') && !sb_isset($extra, 'rewrite')) {
            // Add quality score to payload for tracking
            $payload['quality_score'] = $quality_score;
            
            sb_send_message(sb_get_bot_id(), $conversation_id, $response_text, $attachments_response, false, $payload);
            sb_webhooks('SBMachineryMessage', ['response' => $response_text, 'message' => $message, 'conversation_id' => $conversation_id, 'quality_score' => $quality_score, 'quality_reasons' => $quality_reasons]);
        }
        
        return [true, $response_text, false, false, false, $client_side_payload, $attachments_response, $payload];
    }
    
    // Fallback: API failed to return proper response
    // Return special flag to trigger OpenAI or Human choice
    if (sb_is_debug()) {
        error_log("⚠️ [MACHINERY] API did not return 'prompt' - triggering fallback choice");
    }
    
    // Return flag to show user choice between OpenAI or Human
    return [true, 'sb-machinery-fallback', false, false, false, $client_side_payload, $attachments_response, $payload];
}

function sb_machinery_assistant_create_chat($plant_name) {
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_create_chat() called with plant_name: " . $plant_name);
    
    $post_data = ['plant' => $plant_name];
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_create_chat() post_data: " . json_encode($post_data));
    
    $response = sb_machinery_assistant_curl('legacy/chat/create', $post_data);
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_create_chat() response: " . json_encode($response));
    
    // Check for API errors first
    if (isset($response['detail'])) {
        error_log("❌ [MACHINERY API] Error: " . $response['detail']);
        return sb_error('machinery-assistant-error', 'sb_machinery_assistant_create_chat', 'API Error: ' . $response['detail']);
    }
    
    // Check for nested chat.id structure
    if (isset($response['chat']['id'])) {
        sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_create_chat() success - chatID: " . $response['chat']['id']);
        return $response['chat']['id'];
    }
    
    // Check for direct chatID field
    if (isset($response['chatID'])) {
        sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_create_chat() success - chatID: " . $response['chatID']);
        return $response['chatID'];
    }
    
    // Check for id field
    if (isset($response['id'])) {
        sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_create_chat() success - chatID: " . $response['id']);
        return $response['id'];
    }

    error_log("❌ DEBUG: sb_machinery_assistant_create_chat() failed - no chatID in response. Response keys: " . implode(', ', array_keys($response)));
    return sb_error('machinery-assistant-error', 'sb_machinery_assistant_create_chat', 'Failed to create chat session - unexpected response format');
}

function sb_machinery_assistant_get_chat_id($conversation_id, $plant_name) {
    if (!$conversation_id) {
        return sb_machinery_assistant_create_chat($plant_name);
    }
    
    // Check if chat_id exists for conversation
    $conversation = sb_db_get('SELECT chat_id FROM sb_conversations WHERE id = ' . sb_db_escape($conversation_id, true));
    $chat_id = sb_isset($conversation, 'chat_id');
    
    if ($chat_id) {
        return $chat_id;
    }
    
    // Create new chat and store it
    $new_chat_id = sb_machinery_assistant_create_chat($plant_name);
    if (!sb_is_error($new_chat_id)) {
        sb_db_query('UPDATE sb_conversations SET chat_id = "' . sb_db_escape($new_chat_id) . '" WHERE id = ' . sb_db_escape($conversation_id, true));
        return $new_chat_id;
    }
    
    return $new_chat_id;
}

function sb_machinery_assistant_curl($endpoint, $post_data = []) {
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_curl() called with endpoint: {$endpoint}");
    $api_key = sb_machinery_assistant_key();
    
    if (!$api_key) {
        error_log("❌ [MACHINERY ERROR] Missing API key");
        return sb_error('machinery-assistant-error', 'sb_machinery_assistant_curl', 'Missing API key');
    }
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_curl() api_key: SET");
    
    $headers = [
        'Content-Type: application/json',
        'X-API-Key: ' . $api_key
    ];
    
    // Log the API key format for debugging (first 8 chars only for security)
    $api_key_preview = substr($api_key, 0, 8) . '...';
    sb_chatbot_log("🔧 DEBUG: Using API key: {$api_key_preview}");
    
    $url = 'https://machinery-assistant.sapienta.ai/' . $endpoint;
    $post_json = json_encode($post_data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
    
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_curl() URL: {$url}");
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_curl() post_data: " . json_encode($post_data));
    
    // Log API call with chat ID if available
    $chat_id = isset($post_data['chatID']) ? substr($post_data['chatID'], 0, 8) . '...' : 'new';
    sb_chatbot_log("📡 [MACHINERY API] POST /{$endpoint} | chatID:{$chat_id}");
    
    $response = sb_curl($url, $post_json, $headers, 'POST', 30);
    
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_curl() raw response: " . json_encode($response));
    
    if (isset($response['error'])) {
        error_log("❌ [MACHINERY ERROR] API error: " . json_encode($response['error']));
        sb_chatbot_log("❌ [MACHINERY API] Error: " . json_encode($response['error']));
        return sb_error('machinery-assistant-error', 'sb_machinery_assistant_curl', $response['error']);
    }
    
    return $response;
}

function sb_machinery_assistant_key() {
    $is_manual_sync = sb_ai_is_manual_sync('machinery-assistant');
    $api_key = sb_get_multi_setting('machinery-assistant', 'machinery-assistant-api-key');
    
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_key() is_manual_sync: " . ($is_manual_sync ? 'true' : 'false'));
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_key() api_key: " . ($api_key ? 'SET' : 'MISSING'));
    
    return $is_manual_sync ? trim($api_key) : '';
}

// ===== MY-COMPANY AI INTEGRATION =====

function sb_mycompany_assistant_key() {
    $is_manual_sync = sb_ai_is_manual_sync('machinery-assistant');
    $api_key = sb_get_multi_setting('machinery-assistant', 'machinery-assistant-api-key');
    
    sb_chatbot_log("🔧 DEBUG: sb_mycompany_assistant_key() is_manual_sync: " . ($is_manual_sync ? 'true' : 'false'));
    sb_chatbot_log("🔧 DEBUG: sb_mycompany_assistant_key() api_key: " . ($api_key ? 'SET' : 'MISSING'));
    
    return $is_manual_sync ? trim($api_key) : '';
}

function sb_convert_local_urls_to_ngrok($text) {
    if (empty($text) || !is_string($text)) {
        return $text;
    }
    
    $original_text = $text;
    
    // Pattern to match local image URLs (supports various formats)
    if (preg_match_all('/(https?:\/\/[^\/\s]+)?\/?(script\/)?uploads\/([^\/\s]+)\/([^\s]+\.(jpe?g|png|webp|gif|bmp|tiff?))/i', $text, $matches, PREG_SET_ORDER)) {
        error_log("🔍 [URL CONVERSION] Found " . count($matches) . " local image URLs to convert");
        
        foreach ($matches as $match) {
            $original_url = $match[0];
            $date_folder = $match[3];  // e.g., "04-11-25"
            $filename = $match[4];     // e.g., "98316797057_837852112087232.jpg"
            
            error_log("🔍 [URL CONVERSION] Processing: {$original_url}");
            error_log("   Date folder: {$date_folder}, Filename: {$filename}");
            
            // Convert date format from DD-MM-YY to YYYY/MM/DD
            if (preg_match('/^(\d{2})-(\d{2})-(\d{2})$/', $date_folder, $date_parts)) {
                $day = $date_parts[1];
                $month = $date_parts[2];
                $year = '20' . $date_parts[3];  // Assume 20xx for 2-digit year
                $minio_date_path = $year . '/' . $month . '/' . $day;
            } else {
                // Fallback to current date if parsing fails
                $minio_date_path = date('Y/m/d');
                error_log("⚠️  [URL CONVERSION] Date parse failed, using fallback: {$minio_date_path}");
            }
            
            // Construct MinIO ngrok URL
            $minio_base = sb_get_minio_ngrok_url();
            $minio_url = $minio_base . '/images-test/uploads/' . $minio_date_path . '/' . $filename;
            
            // Replace local URL with ngrok URL
            $text = str_replace($original_url, $minio_url, $text);
            error_log("✅ [URL CONVERSION] {$original_url} → {$minio_url}");
        }
    }
    
    if ($original_text !== $text) {
        error_log("📝 [URL CONVERSION] Text modified - URLs converted successfully");
    }
    
    return $text;
}

function sb_get_minio_ngrok_url() {
    // Try to get current ngrok URL from minio-upload.php
    $minio_upload_file = __DIR__ . '/../../account/minio-upload.php';
    if (file_exists($minio_upload_file)) {
        $content = file_get_contents($minio_upload_file);
        if (preg_match('/\$ngrok_url = \'(https?:\/\/[^\/\']+)/', $content, $matches)) {
            // Extract just the domain, not the full path
            $base_url = rtrim($matches[1], '/');
            error_log("🔍 [MINIO NGROK] Extracted base URL: {$base_url}");
            return $base_url;
        }
    }
    
    // Fallback to hardcoded URL if extraction fails
    error_log("⚠️  [MINIO NGROK] Using fallback URL");
    return 'https://d0fa175b7046.ngrok-free.app';
}

function sb_get_middleware_ngrok_url() {
    // 1. Try environment variable first
    $env_url = getenv('SAPIENTA_AI_MIDDLEWARE_URL');
    if ($env_url && !empty(trim($env_url)) && strpos($env_url, 'your-ngrok-url') === false) {
        error_log("🔍 [MIDDLEWARE URL] Using ENV: {$env_url}");
        return rtrim($env_url, '/');
    }
    
    // 2. Try config constant
    if (defined('SAPIENTA_AI_MIDDLEWARE_URL') && SAPIENTA_AI_MIDDLEWARE_URL && strpos(SAPIENTA_AI_MIDDLEWARE_URL, 'your-ngrok-url') === false) {
        error_log("🔍 [MIDDLEWARE URL] Using CONFIG: " . SAPIENTA_AI_MIDDLEWARE_URL);
        return rtrim(SAPIENTA_AI_MIDDLEWARE_URL, '/');
    }
    
    // 3. Try from settings (configured in admin panel)
    $external_endpoint_url = sb_get_multi_setting('open-ai', 'open-ai-external-endpoint-url');
    error_log("🔍 [MIDDLEWARE URL] Checking settings 'open-ai' -> 'open-ai-external-endpoint-url': " . ($external_endpoint_url ? $external_endpoint_url : 'NULL'));
    if ($external_endpoint_url && !empty(trim($external_endpoint_url))) {
        error_log("✅ [MIDDLEWARE URL] Using SETTINGS: {$external_endpoint_url}");
        return rtrim($external_endpoint_url, '/');
    }
    
    // 4. Fallback to production URL
    error_log("⚠️  [MIDDLEWARE URL] Using FALLBACK: https://supa-board.sapienta.ai/api/ai");
    return 'https://supa-board.sapienta.ai/api/ai';
}

function sb_mycompany_assistant_active() {
    $provider = sb_get_multi_setting('machinery-assistant', 'machinery-assistant-provider');
    $is_active = sb_get_multi_setting('machinery-assistant', 'machinery-assistant-active');
    $has_key = sb_mycompany_assistant_key();
    
    sb_chatbot_log("🔧 DEBUG: sb_mycompany_assistant_active() provider: " . ($provider ? $provider : 'NULL'));
    sb_chatbot_log("🔧 DEBUG: sb_mycompany_assistant_active() is_active: " . ($is_active ? 'true' : 'false'));
    sb_chatbot_log("🔧 DEBUG: sb_mycompany_assistant_active() has_key: " . ($has_key ? 'true' : 'false'));
    
    $result = $provider === 'my-company' && $is_active && $has_key;
    sb_chatbot_log("🔧 DEBUG: sb_mycompany_assistant_active() result: " . ($result ? 'TRUE' : 'FALSE'));
    
    return $result;
}

function sb_machinery_assistant_is_active() {
    $provider = sb_get_multi_setting('machinery-assistant', 'machinery-assistant-provider', 'machinery-ai');
    $is_active = sb_get_multi_setting('machinery-assistant', 'machinery-assistant-active');
    $has_key = sb_machinery_assistant_key();
    
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_is_active() provider: " . ($provider ? $provider : 'NULL'));
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_is_active() is_active: " . ($is_active ? 'true' : 'false'));
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_is_active() has_key: " . ($has_key ? 'true' : 'false'));
    
    $result = $provider === 'machinery-ai' && $is_active && $has_key;
    sb_chatbot_log("🔧 DEBUG: sb_machinery_assistant_is_active() result: " . ($result ? 'TRUE' : 'FALSE'));
    
    return $result;
}

function sb_mycompany_assistant_curl($endpoint, $post_data = []) {
    sb_chatbot_log("🔧 DEBUG: sb_mycompany_assistant_curl() called with endpoint: {$endpoint}");
    $api_key = sb_mycompany_assistant_key();
    
    if (!$api_key) {
        error_log("❌ [MY-COMPANY ERROR] Missing API key");
        return sb_error('mycompany-assistant-error', 'sb_mycompany_assistant_curl', 'Missing API key');
    }
    sb_chatbot_log("🔧 DEBUG: sb_mycompany_assistant_curl() api_key: SET");
    
    $headers = [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $api_key
    ];
    
    $url = 'https://my-company.sapienta.ai/core/' . $endpoint;
    $post_json = json_encode($post_data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
    
    sb_chatbot_log("🔧 DEBUG: sb_mycompany_assistant_curl() URL: {$url}");
    sb_chatbot_log("🔧 DEBUG: sb_mycompany_assistant_curl() post_data: " . json_encode($post_data));
    
    // Log API call
    sb_chatbot_log("📡 [MY-COMPANY API] POST /{$endpoint}");
    
    $response = sb_curl($url, $post_json, $headers, 'POST', 30);
    
    sb_chatbot_log("🔧 DEBUG: sb_mycompany_assistant_curl() raw response: " . json_encode($response));
    
    if (isset($response['error'])) {
        error_log("❌ [MY-COMPANY ERROR] API error: " . json_encode($response['error']));
        sb_chatbot_log("❌ [MY-COMPANY API] Error: " . json_encode($response['error']));
        return sb_error('mycompany-assistant-error', 'sb_mycompany_assistant_curl', $response['error']);
    }
    
    return $response;
}

function sb_mycompany_assistant_get_conversation_id($conversation_id) {
    // Check if we already have a My-Company conversation ID for this Support Board conversation
    $mycompany_conversation_id = sb_get_external_setting('mycompany_conversation_id_' . $conversation_id);
    
    if ($mycompany_conversation_id) {
        sb_chatbot_log("🔍 [MY-COMPANY] Using existing conversation ID: {$mycompany_conversation_id}");
        return $mycompany_conversation_id;
    }
    
    // Create a new conversation
    $post_data = [
        'name' => 'Research Discussion'
    ];
    
    $response = sb_mycompany_assistant_curl('v3/conversations', $post_data);
    
    if (sb_is_error($response)) {
        return $response;
    }
    
    // Check for results.id structure (My-Company API format)
    if (isset($response['results']['id'])) {
        $mycompany_conversation_id = $response['results']['id'];
        // Store the mapping
        sb_save_external_setting('mycompany_conversation_id_' . $conversation_id, $mycompany_conversation_id);
        sb_chatbot_log("✅ [MY-COMPANY] Created new conversation ID: {$mycompany_conversation_id}");
        return $mycompany_conversation_id;
    }
    
    // Check for direct id field (fallback)
    if (isset($response['id'])) {
        $mycompany_conversation_id = $response['id'];
        // Store the mapping
        sb_save_external_setting('mycompany_conversation_id_' . $conversation_id, $mycompany_conversation_id);
        sb_chatbot_log("✅ [MY-COMPANY] Created new conversation ID: {$mycompany_conversation_id}");
        return $mycompany_conversation_id;
    }
    
    error_log("❌ [MY-COMPANY] Failed to create conversation - unexpected response format. Response keys: " . implode(', ', array_keys($response)));
    return sb_error('mycompany-assistant-error', 'sb_mycompany_assistant_get_conversation_id', 'Failed to create conversation');
}

function sb_mycompany_assistant_message($message, $conversation_id = false, $extra = false, $attachments = []) {
    $att_count = count($attachments);
    $msg_preview = strlen($message) > 50 ? substr($message, 0, 50) . '...' : $message;
    sb_chatbot_log("🤖 [MY-COMPANY AI] Request: '{$msg_preview}' | conv:{$conversation_id} | attachments:{$att_count}");
    
    if (sb_is_cloud()) {
        sb_cloud_membership_validation(true);
    }
    
    $api_key = sb_mycompany_assistant_key();
    
    if (!$api_key) {
        return sb_error('mycompany-assistant-error', 'sb_mycompany_assistant_message', 'Missing API key');
    }
    
    // Get user language and settings
    $language = strtolower(sb_isset($extra, 'language'));
    $user_id = sb_isset($extra, 'user_id', sb_get_active_user_ID());
    $attachments_response = [];
    $payload = [];
    $client_side_payload = [];
    
    // Human takeover settings
    $human_takeover_settings = sb_dialogflow_get_human_takeover_settings();
    $human_takeover_active = $human_takeover_settings['active'];
    $dialogflow_active = sb_chatbot_active(true, false);
    
    // Check for human takeover
    if (!$dialogflow_active && $human_takeover_active && $conversation_id) {
        $is_human_takeover = sb_dialogflow_is_human_takeover($conversation_id);
        if ($is_human_takeover) {
            $time = sb_gmt_now(600, true);
            $message_fallback = $human_takeover_active ? $human_takeover_settings['message_fallback'] : false;
            
            // Check if agent is online
            $messages = sb_db_get('SELECT A.id, A.message, A.payload, A.user_id, A.creation_time, B.user_type FROM sb_messages A, sb_users B, sb_conversations C WHERE A.conversation_id = ' . sb_db_escape($conversation_id, true) . ' AND A.conversation_id = C.id AND B.id = A.user_id ORDER BY A.id ASC LIMIT 1000', false);
            $count = count($messages);
            
            for ($i = $count - 1; $i > -1; $i--) {
                if (sb_is_agent($messages[$i]['user_type'], true) && sb_is_user_online($messages[$i]['user_id'])) {
                    return [true, false];
                }
            }
            
            if ($message_fallback) {
                for ($i = $count - 1; $i > -1; $i--) {
                    if (strpos($messages[$i]['payload'], 'human-takeover-message-fallback')) {
                        if (strtotime($messages[$i]['creation_time']) > $time) {
                            $message_fallback = false;
                        }
                        break;
                    }
                }
                if ($message_fallback) {
                    sb_send_message(sb_get_bot_id(), $conversation_id, $message_fallback, $attachments_response, false, ['human-takeover-message-fallback' => true]);
                    return [true, $message_fallback, false, true];
                }
            }
            
            if (sb_isset($human_takeover_settings, 'disable_chatbot')) {
                return [true, false];
            }
        }
    }
    
    // Get or create My-Company conversation ID
    $mycompany_conversation_id = sb_mycompany_assistant_get_conversation_id($conversation_id);
    if (sb_is_error($mycompany_conversation_id)) {
        return $mycompany_conversation_id;
    }
    
    // Process image attachments (similar to Machinery)
    $image_urls = [];
    $attachments = sb_json_array($attachments);
    foreach ($attachments as $att) {
        // Skip voice messages
        if (strpos($att[0], 'voice_message') !== false) {
            continue;
        }
        // Check for image files
        if (preg_match('/\.(jpe?g|png|webp|gif|bmp|tiff?)$/i', $att[1])) {
            $image_urls[] = $att[1];
        }
    }
    
    // If message is empty but there's an image, provide a default prompt
    if (empty(trim($message)) && !empty($image_urls)) {
        $message = "What is this? Please analyze this image.";
        sb_chatbot_log("📝 [MY-COMPANY] Image-only message detected - using default prompt");
    }
    
    // Send message to My-Company Assistant
    // Prepare message object
    $message_obj = [
        'role' => 'user',
        'content' => $message
    ];
    
    // Add image URL if available - convert to MinIO ngrok URL for My-Company API access
    if (!empty($image_urls)) {
        $image_url = $image_urls[0]; // Take first image
        
        // Convert local URLs to MinIO ngrok URLs for AI access (same as Machinery does)
        if (strpos($image_url, '/uploads/') !== false || strpos($image_url, '/script/uploads/') !== false) {
            // Extract the date folder and filename from the path
            // Format: /uploads/31-10-25/filename.jpg or /script/uploads/31-10-25/filename.jpg
            if (preg_match('/\/uploads\/([^\/]+)\/([^\/]+\.(jpe?g|png|webp|gif|bmp|tiff?))$/i', $image_url, $matches)) {
                $date_folder = $matches[1];  // e.g., "31-10-25"
                $filename = $matches[2];      // e.g., "49347_download-5.jpeg"
                
                // Convert date format from DD-MM-YY to YYYY/MM/DD
                if (preg_match('/^(\d{2})-(\d{2})-(\d{2})$/', $date_folder, $date_parts)) {
                    $day = $date_parts[1];
                    $month = $date_parts[2];
                    $year = '20' . $date_parts[3];  // Assume 20xx for 2-digit year
                    $minio_date_path = $year . '/' . $month . '/' . $day;
                } else {
                    // Fallback to current date if parsing fails
                    $minio_date_path = date('Y/m/d');
                }
                
                // Construct MinIO ngrok URL (dynamic, same as Machinery)
                $minio_base = sb_get_minio_ngrok_url();
                $minio_url = $minio_base . '/images-test/uploads/' . $minio_date_path . '/' . $filename;
                sb_chatbot_log("🔄 [MY-COMPANY] Converting local image URL to MinIO ngrok for AI access");
                sb_chatbot_log("   Original: {$image_url}");
                sb_chatbot_log("   Date folder: {$date_folder} → MinIO path: {$minio_date_path}");
                sb_chatbot_log("   MinIO: {$minio_url}");
                $image_url = $minio_url;
            }
        }
        
        sb_chatbot_log("🖼️ [MY-COMPANY] Sending image URL to AI: {$image_url}");
        
        // Add image_url to message object (correct My-Company API format)
        $message_obj['image_url'] = $image_url;
    }
    
    // Use correct My-Company API format
    $post_data = [
        'messages' => [$message_obj],
        'generation_config' => [
            'model' => 'openai/gpt-4o',
            'temperature' => 0.7,
            'stream' => false
        ]
    ];
    
    $response = sb_mycompany_assistant_curl('v3/retrieval/completion', $post_data);
    
    // Check for different possible response structures from My-Company API
    if (isset($response['results']['choices'][0]['message']['content'])) {
        // My-Company completion API format (wrapped in results)
        $response_text = $response['results']['choices'][0]['message']['content'];
    } else if (isset($response['choices'][0]['message']['content'])) {
        // Standard completion API format
        $response_text = $response['choices'][0]['message']['content'];
    } else if (isset($response['results']['messages'][0]['content'])) {
        // Previous retrieval/agent format (fallback)
        $response_text = $response['results']['messages'][0]['content'];
    } else if (isset($response['content'])) {
        // Simple content format (fallback)
        $response_text = $response['content'];
    } else {
        error_log("⚠️ [MY-COMPANY] API did not return expected content structure");
        sb_chatbot_log("⚠️ [MY-COMPANY API] Response keys: " . implode(', ', array_keys($response)));
        sb_chatbot_log("⚠️ [MY-COMPANY API] No content in response - may need fallback");
        
        // Return fallback flag to trigger choice chips or cascade
        return [true, 'sb-mycompany-fallback', false, false, false, $client_side_payload, $attachments_response];
    }
    
    if (isset($response_text)) {
        
        // ✅ FUZZY LOGIC: Check response quality
        // Ensure message is a string for quality checking
        $user_message = is_string($message) ? $message : (string) $message;
        list($is_quality_response, $quality_score, $quality_reasons) = sb_ai_response_quality_check($response_text, $user_message);
        
        // Log response with preview (truncated to 100 chars)
        $response_preview = strlen($response_text) > 100 ? substr($response_text, 0, 100) . '...' : $response_text;
        $status_icon = $quality_score >= 50 ? '✅' : '⚠️';
        sb_chatbot_log("{$status_icon} [MY-COMPANY AI] Response: \"{$response_preview}\" | score:{$quality_score}/100");
        
        // Check if user explicitly requested human connection
        $user_requested_human = sb_dialogflow_is_user_requesting_human($message);
        
        // If quality is too low and human takeover is active, handle based on mode
        if (!$is_quality_response && $conversation_id && $human_takeover_active) {
            error_log("⚠️ [MY-COMPANY] Low quality response detected (score: {$quality_score})");
            error_log("⚠️ [MY-COMPANY] Quality issues: " . json_encode($quality_reasons));
            
            // Check if auto mode is enabled or user explicitly requested human
            if ($human_takeover_settings['auto'] || $user_requested_human) {
                $reason = $user_requested_human ? 'user requested' : 'auto mode';
                sb_chatbot_log("👨‍💼 [HUMAN TAKEOVER] Routing to agent ({$reason}) | conv:{$conversation_id}");
            } else {
                sb_chatbot_log("🔘 [CHOICE CHIPS] Showing options: 'Try Sapienta AI' or 'Talk to Real Person' | conv:{$conversation_id}");
            }
            
            // Check if human takeover is not already active
            if (!sb_dialogflow_is_human_takeover($conversation_id)) {
                // Return special flag to trigger human takeover in parent function
                return [true, 'sb-human-takeover', false, false, false, $client_side_payload, $attachments_response, ['quality_score' => $quality_score, 'reasons' => $quality_reasons, 'user_requested_human' => $user_requested_human, 'is_auto' => $human_takeover_settings['auto']]];
            }
        }
        
        // Save message to database if conversation exists and not in special modes
        if ($conversation_id && !sb_isset($extra, 'smart_reply') && !sb_isset($extra, 'rewrite')) {
            // Add quality score to payload for tracking
            $payload['quality_score'] = $quality_score;
            sb_send_message(sb_get_bot_id(), $conversation_id, $response_text, $attachments_response, false, $payload);
        }
        
        return [true, $response_text, false, false, false, $client_side_payload, $attachments_response];
    }
}

function sb_machinery_assistant_playground_message($messages) {
    $response = false;
    $count = $messages ? count($messages) : false;
    if ($count) {
        sb_db_query('DELETE FROM sb_users WHERE first_name = "machinery-assistant-temp-user"');
        $conversation_id = sb_machinery_assistant_dummy_data($messages);
        $message = $messages[$count - 1][1];
        
        // Check provider setting to route to correct assistant
        $provider = sb_get_multi_setting('machinery-assistant', 'machinery-assistant-provider', 'machinery-ai');
        
        if ($provider === 'my-company' && sb_mycompany_assistant_active()) {
            // Use My-Company Assistant
            $response = sb_mycompany_assistant_message($message, $conversation_id);
        } else if ($provider === 'machinery-ai' && sb_machinery_assistant_is_active()) {
            // Use Machinery Assistant
            $response = sb_machinery_assistant_message($message, $conversation_id);
        } else {
            // No AI assistant configured
            return sb_error('machinery-assistant-error', 'sb_machinery_assistant_playground_message', 'No AI assistant was configured');
        }
        
        if (!sb_is_error($response)) {
            $response[1] = $response[0] ? preg_replace("/(\n){3,}/", "\n\n", str_replace(["\r", "\t"], "", is_string($response[1]) || empty($response[1][0]) ? $response[1] : $response[1][0]['message'])) : sb_isset(sb_isset($response[1], 'error'), 'message');
            sb_machinery_assistant_dummy_data('delete');
            array_push($response, $conversation_id);
        }
    }
    return $response;
}

function sb_machinery_assistant_dummy_data($messages) {
    sb_db_query('DELETE FROM sb_users WHERE first_name = "machinery-assistant-temp-user"');
    if ($messages === 'delete') {
        return;
    }
    $user_id = sb_db_query('INSERT INTO sb_users(first_name, last_name, user_type, token, creation_time) VALUES ("machinery-assistant-temp-user", "", "lead", "machinery-assistant-temp-user", NOW())', true);
    $conversation_id = sb_db_query('INSERT INTO sb_conversations(user_id, title, creation_time) VALUES (' . $user_id . ', "machinery-assistant-temp-conversation", NOW())', true);
    $query = '';
    for ($i = 0; $i < count($messages); $i++) {
        $query .= '(' . (sb_is_agent($messages[$i][0]) ? sb_get_bot_id() : $user_id) . ', ' . $conversation_id . ', "' . sb_db_escape($messages[$i][1]) . '", "", "' . sb_db_json_escape(sb_isset($messages[$i], 2, '')) . '", NOW()),';
    }
    if ($query) {
        sb_db_query('INSERT INTO sb_messages(user_id, conversation_id, message, attachments, payload, creation_time) VALUES ' . substr($query, 0, -1));
    }
    return $conversation_id;
}

function sb_flows_run_on_load($message, $conversation_id, $language = false) {
    $is_action = strpos($message, '[action') !== false;
    $shortcode = sb_get_shortcode($message, $is_action ? 'action' : false);
    $language = $language ? (is_array($language) ? $language[0] : $language) : false;
    if (!empty($shortcode)) {
        if ($is_action) {
            $flow_shortcode = sb_isset($shortcode, 'flow-so');
            if ($flow_shortcode) {
                $block = sb_flows_get_by_string($flow_shortcode);
                return sb_send_message(sb_get_bot_id(), $conversation_id, sb_merge_fields(sb_t($block['message'], $language)), [], 3, ['flow_so' => $flow_shortcode]);
            } else {
                sb_flows_execute($message, [], $language, $conversation_id);
            }
        } else {
            $shortcode = $shortcode[0];
        }
        return sb_send_message(sb_get_bot_id(), $conversation_id, sb_merge_fields(sb_t($message, $language)), [], 3);
    }
    return false;
}

/*
 * -----------------------------------------------------------
 * GOOGLE
 * -----------------------------------------------------------
 *
 * 1. Detect the language of a string
 * 2. Retrieve the full language name in the desired language
 * 3. Text translation
 * 4. Analyze Entities
 * 5. Return the client ID and secret key
 * 6. Return the message in the desired language
 * 7. Google troubleshooting
 *
 */

function sb_google_language_detection($string, $token = false) {
    $token = $token ? $token : sb_dialogflow_get_token(sb_defined('GOOGLE_REFRESH_TOKEN'));
    $query = json_encode(['q' => $string], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
    if (!sb_cloud_membership_has_credits('google')) {
        $response = sb_error('no-credits', 'sb_google_get_language_name');
        return sb_is_debug() ? $response : false;
    }
    $response = sb_curl('https://translation.googleapis.com/language/translate/v2/detect', $query, ['Content-Type: application/json', 'Authorization: Bearer ' . $token, 'Content-Length: ' . strlen($query)]);
    sb_cloud_membership_use_credits('translation', 'google', $string);
    if (isset($response['error']) && $response['error']['status'] == 'UNAUTHENTICATED') {
        global $sb_recursion_dialogflow;
        if ($sb_recursion_dialogflow[0]) {
            $sb_recursion_dialogflow[0] = false;
            $token = sb_dialogflow_get_token(sb_defined('GOOGLE_REFRESH_TOKEN'));
            return sb_google_language_detection($string, $token);
        }
    }
    return isset($response['data']) && !empty($response['data']['detections']) ? sb_language_code($response['data']['detections'][0][0]['language']) : false;
}

function sb_google_get_language_name($target_language_code, $token = false) {
    $token = $token ? $token : sb_dialogflow_get_token(sb_defined('GOOGLE_REFRESH_TOKEN'));
    $query = json_encode(['target' => $target_language_code], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
    $response = sb_curl('https://translation.googleapis.com/language/translate/v2/languages', $query, ['Content-Type: application/json', 'Authorization: Bearer ' . $token, 'Content-Length: ' . strlen($query)]);
    if (isset($response['data'])) {
        $languages = $response['data']['languages'];
        for ($i = 0; $i < count($languages); $i++) {
            if ($languages[$i]['language'] == $target_language_code) {
                return $languages[$i]['name'];
            }
        }
    }
    return $response;
}

function sb_google_translate($strings, $language_code, $token = false, $message_ids = false, $conversation_id = false) {
    if (empty($language_code)) {
        return [$strings, $token];
    }
    $translations = [];
    $token = $token ? $token : sb_dialogflow_get_token(sb_defined('GOOGLE_REFRESH_TOKEN'));
    $chunks = array_chunk($strings, 125);
    $language_code = strtolower(substr(sb_dialogflow_language_code($language_code), 0, 2));
    $language_code = sb_isset(['br' => 'pt'], $language_code, $language_code);
    $shortcode_replacements = [
        ['[chips ', '[buttons ', '[button ', '[select ', '[email ', '[articles ', '[rating ', '[list ', '[list-image ', '[table ', '[inputs ', '[card ', '[slider ', '[slider-images ', '[video ', '[image ', '[share ', '[registration]', '[timetable]', '[email]', '[articles]', ' options="', ' title="', ' message="', ' success="', ' placeholder="', ' name="', ' phone="', ' phone-required="', ' link="', ' label="', '  label-positive="', ' label-negative="', ' success-negative="', ' values="', ' header="', ' button="', ' image="', ' target="', ' extra="', ' link-text="', ' type="', ' height="', ' id="', ' url="', ' numeric="true', ']', ',', ':'],
        ['[1 ', '[2 ', '[3 ', '[4 ', '[5 ', '[7 ', '[9 ', '[10 ', '[11 ', '[12 ', '[13 ', '[14 ', '[15 ', '[16 ', '[17', '[18', '[19', '[20', '[21', ' 22="', ' 23="', ' 24="', ' 25="', ' 26="', ' 27="', ' 28="', ' 29="', ' 30="', ' 31="', ' 32="', ' 33="', ' 34="', ' 35="', ' 36="', ' 37="', ' 38="', ' 39="', ' 40="', ' 41="', ' 42="', ' 43="', ' 44="', ' 45="', ' 46=', ' 47=', ' 48=', ' 49=', '{R}', '{T}']
    ];
    $skipped_translations = [];
    $strings_original = $strings;
    if (!sb_cloud_membership_has_credits('google')) {
        return sb_error('no-credits', 'sb_dialogflow_message');
    }
    for ($j = 0; $j < count($chunks); $j++) {
        $strings = $chunks[$j];
        for ($i = 0; $i < count($strings); $i++) {
            $string = $strings[$i];
            if (strpos($string, '[') !== false || strpos($string, '="') !== false) {
                $string = str_replace($shortcode_replacements[0], $shortcode_replacements[1], $string);
                $string = str_replace('="true"', '="1"', $string);
            }
            preg_match_all('/`[\S\s]*?`/', $string, $matches);
            $matches = $matches[0];
            array_push($skipped_translations, $matches);
            for ($y = 0; $y < count($matches); $y++) {
                if ($matches[$y] != '``') {
                    $string = str_replace($matches[$y], '"' . $y . '"', $string);
                }
            }
            $strings[$i] = str_replace('"', '«»', str_replace(['\r\n', PHP_EOL, '\r', '\n'], '~~', $string));
        }
        $query = json_encode(['q' => $strings, 'target' => $language_code, 'format' => 'text'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
        $response = sb_curl('https://translation.googleapis.com/language/translate/v2', $query, ['Content-Type: application/json', 'Authorization: Bearer ' . $token, 'Content-Length: ' . strlen($query)]);
        if ($response && isset($response['data'])) {
            sb_cloud_membership_use_credits('translation', 'google', json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE));
            $translations_partial = sb_isset($response['data'], 'translations', []);
            for ($i = 0; $i < count($translations_partial); $i++) {
                $string = $translations_partial[$i]['translatedText'];
                while (mb_substr($string, 0, 1) == '"') {
                    $string = mb_substr($string, 1);
                }
                $string = str_replace([PHP_EOL, '\r\n', '\r', '<br>', '~~', '”', '«»', '« »', '»»', '««', '_}', '“', '""'], ["\n", "\n", "\n", "\n", "\n", '"', '"', '"', '"', '"', '}', '', '"'], $string);
                for ($y = 0; $y < count($skipped_translations[$i]); $y++) {
                    $string = str_replace('"' . $y . '"', $skipped_translations[$i][$y], $string);
                }
                $string = str_replace($shortcode_replacements[1], $shortcode_replacements[0], str_replace(['44 =', '{R}'], ['44=', '{RR}'], $string));
                $shortcodes = sb_get_shortcode($string);
                foreach ($shortcodes as $shortcode) {
                    if ($shortcode && $shortcode['shortcode_name'] == 'list') {
                        $string = str_replace($shortcode['values'], str_replace([':', ','], ['\:', '\,'], str_replace(['\\:', '\\,'], [':', ','], $shortcode['values'])), $string);
                    }
                }
                $string = str_replace('{RR}', ',', $string);
                $string = str_replace('="1"', '="true"', $string);
                $string = str_replace(['{R}', '{T}', '\,\,', ',,'], [',', ':', '\,', ','], $string);
                array_push($translations, $string);
            }
        } else {
            $error = sb_isset($response, 'error');
            if ($error) {
                if (sb_isset($error, 'status') == 'UNAUTHENTICATED') {
                    global $sb_recursion_dialogflow;
                    if ($sb_recursion_dialogflow[0]) {
                        $sb_recursion_dialogflow[0] = false;
                        $token = sb_dialogflow_get_token(sb_defined('GOOGLE_REFRESH_TOKEN'));
                        return sb_google_translate($strings_original, $language_code, $token);
                    }
                }
                sb_error('error', 'sb_google_translate', $error, sb_is_agent());
                return [$strings_original, $token];
            }
        }
    }
    $count = count($translations);
    if ($count && $message_ids && $conversation_id && $count == count($message_ids)) {
        $data = sb_db_get('SELECT id, payload FROM sb_messages WHERE id IN (' . sb_db_escape(implode(',', $message_ids)) . ') AND conversation_id = ' . sb_db_escape($conversation_id, true), false);
        for ($i = 0; $i < $count; $i++) {
            if (strlen($string) > 1) {
                $payload = json_decode($data[$i]['payload'], true);
                $payload['translation'] = $translations[$i];
                $payload['translation-language'] = $language_code;
                sb_db_query('UPDATE sb_messages SET payload = "' . sb_db_json_escape($payload) . '" WHERE id = ' . $data[$i]['id']);
            }
        }
    }
    return [$count ? $translations : $response, $token];
}

function sb_google_translate_auto($string, $user_id) {
    if (is_numeric($user_id) && (sb_get_setting('google-translation') || sb_get_multi_setting('google', 'google-translation'))) { // Deprecated: sb_get_setting('google-translation')
        $recipient_language = sb_get_user_language($user_id);
        $active_user_language = sb_get_user_language(sb_get_active_user_ID());
        if ($recipient_language && $active_user_language && $recipient_language != $active_user_language) {
            $translation = sb_google_translate([$string], $recipient_language)[0];
            if (count($translation)) {
                $translation = trim($translation[0]);
                if (!empty($translation)) {
                    return $translation;
                }
            }
        }
    }
    return $string;
}

function sb_google_translate_article($article_id, $language_code) {
    $article = sb_get_articles($article_id, false, true);
    if (count($article)) {
        $article = $article[0];
        $editos_js = json_decode($article['editor_js'], true);
        $blocks = sb_isset($editos_js, 'blocks', []);
        $strings = [$article['title']];
        foreach ($blocks as $block) {
            switch ($block['type']) {
                case 'header':
                case 'paragraph':
                    array_push($strings, html_entity_decode($block['data']['text']));
                    break;
                case 'list':
                    foreach ($block['data']['items'] as $item) {
                        array_push($strings, html_entity_decode($item));
                    }
                    break;
            }
        }
        $strings_translated = sb_google_translate($strings, $language_code);
        if (sb_is_error($strings_translated)) {
            return $article;
        }
        $index = 1;
        for ($i = 0; $i < count($blocks); $i++) {
            switch ($blocks[$i]['type']) {
                case 'header':
                case 'paragraph':
                    $blocks[$i]['data']['text'] = $strings_translated[0][$index];
                    $index++;
                    break;
                case 'list':
                    $items = [];
                    foreach ($blocks[$i]['data']['items'] as $item) {
                        array_push($items, $strings_translated[0][$index]);
                        $index++;
                    }
                    $blocks[$i]['data']['items'] = $items;
            }
        }
        for ($i = 0; $i < count($strings); $i++) {
            $article['content'] = str_replace(htmlentities($strings[$i]), htmlentities($strings_translated[0][$i]), $article['content']);
        }
        $editos_js['blocks'] = $blocks;
        $article['title'] = $strings_translated[0][0];
        $article['language'] = $language_code;
        $article['parent_id'] = $article_id;
        $article['editor_js'] = $editos_js;
        unset($article['id']);
        return $article;
    }
    return false;
}

function sb_google_language_detection_update_user($string, $user_id = false, $token = false) {
    $user_id = $user_id ? $user_id : sb_get_active_user_ID();
    $detected_language = sb_google_language_detection($string, $token);
    $language = sb_get_user_language($user_id);
    if ($detected_language != $language[0] && !empty($detected_language)) {
        $response = sb_language_detection_db($user_id, $detected_language);
        if ($response) {
            unset($GLOBALS['SB_LANGUAGE']);
            return sb_get_current_translations();
        }
    }
    return false;
}

function sb_language_detection_db($user_id, $detected_language) {
    if ($detected_language == 'un') {
        return false;
    }
    $response = sb_update_user_value($user_id, 'language', $detected_language);
    sb_db_query('DELETE FROM sb_users_data WHERE user_id = ' . sb_db_escape($user_id) . ' AND slug = "browser_language"');
    return $response;
}

function sb_google_language_detection_get_user_extra($message) {
    if ($message && (sb_get_multi_setting('google', 'google-language-detection') || sb_get_multi_setting('dialogflow-language-detection', 'dialogflow-language-detection-active'))) { // Deprecated: sb_get_multi_setting('dialogflow-language-detection', 'dialogflow-language-detection-active')
        return [sb_google_language_detection($message), 'Language'];
    }
    return '';
}

function sb_google_analyze_entities($string, $language = false, $token = false) {
    if (!strpos(trim($string), ' ')) {
        return false;
    }
    $token = $token ? $token : sb_dialogflow_get_token();
    $query = ['document' => ['type' => 'PLAIN_TEXT', 'content' => ucwords($string)]];
    if ($language) {
        $query['document']['language'] = $language;
    }
    $query = json_encode($query, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
    $response = sb_curl('https://language.googleapis.com/v1/documents:analyzeEntities', $query, ['Content-Type: application/json', 'Authorization: Bearer ' . $token, 'Content-Length: ' . strlen($query)]);
    if (isset($response['error'])) {
        trigger_error($response['error']['message']);
    }
    return $response;
}

function sb_google_key() {
    return sb_ai_is_manual_sync('google') ? [trim(sb_get_multi_setting('google', 'google-client-id')), trim(sb_get_multi_setting('google', 'google-client-secret'))] : [GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET];
}

function sb_google_get_message_translation($message, $language = false) {
    $payload = json_decode(sb_isset($message, 'payload'), true);
    $translation = sb_isset($payload, 'original-message');
    if ($translation && (!$language || $language == sb_isset($payload, 'original-message-language'))) {
        $message['message'] = $translation;
    } else {
        $translation = sb_isset($payload, 'translation');
        if ($translation && (!$language || $language == sb_isset($payload, 'translation-language'))) {
            $message['message'] = $translation;
        }
    }
    return $message;
}

function sb_google_troubleshoot($debug = false) {
    if ($debug) {
        $_GET['debug'] = true;
    }
    if (sb_chatbot_active(true, false) || sb_get_setting('ai-smart-reply')) {
        $response = sb_dialogflow_message(false, 'Hello world');
        if (sb_is_error($response)) {
            return $response;
        }
        if ($response && isset($response['response']) && isset($response['response']['error'])) {
            return $response['response']['error']['message'];
        }
    }
    if (sb_get_multi_setting('google', 'google-multilingual-translation') || sb_get_multi_setting('google', 'google-translation') || sb_get_multi_setting('google', 'google-language-detection')) {
        $query = json_encode(['q' => ['hello world'], 'target' => 'it', 'format' => 'text']);
        $token = sb_dialogflow_get_token();
        if (sb_is_error($token)) {
            return $token;
        }
        $response = sb_curl('https://translation.googleapis.com/language/translate/v2', $query, ['Content-Type: application/json', 'Authorization: Bearer ' . $token, 'Content-Length: ' . strlen($query)]);
        if ($response && isset($response['error'])) {
            return $response['error']['message'];
        }
    }
    if ($debug) {
        return true;
    } else {
        return sb_google_troubleshoot(true);
    }
}