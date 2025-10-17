<?php

/*
 * ==========================================================
 * WHATSAPP MESSAGE BATCHING
 * ==========================================================
 *
 * Simple message batching for WhatsApp to combine multiple messages
 * sent in quick succession into a single chatbot response.
 *
 * Processing States:
 * - 0 = Pending (waiting to be batched)
 * - 1 = Processed (successfully combined and sent to AI)
 * - 2 = Expired (too old, excluded from batching)
 *
 * Timing:
 * - Batch delay: 5 seconds (messages within 5s are combined)
 * - Max batch age: 30 seconds (messages older than 30s are auto-expired)
 *
 */

/*
 * Initialize WhatsApp batching table
 */
function sb_whatsapp_batch_init() {
    $table_exists = sb_db_get("SHOW TABLES LIKE 'sb_wa_message_queue'");
    if (!$table_exists) {
        sb_db_query("CREATE TABLE IF NOT EXISTS sb_wa_message_queue (
            id INT AUTO_INCREMENT PRIMARY KEY,
            conversation_id INT NOT NULL,
            user_id INT NOT NULL,
            message TEXT,
            attachments TEXT,
            created_at DATETIME NOT NULL,
            processed TINYINT DEFAULT 0,
            INDEX idx_conversation (conversation_id, processed),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        error_log("✅ [WA BATCH] Message queue table created");
    } else {
        // Check if attachments column exists, add it if not
        $columns = sb_db_get("SHOW COLUMNS FROM sb_wa_message_queue LIKE 'attachments'");
        if (!$columns) {
            sb_db_query("ALTER TABLE sb_wa_message_queue ADD COLUMN attachments TEXT AFTER message");
            error_log("✅ [WA BATCH] Added attachments column to existing table");
        }
    }
}

/*
 * Queue or process a WhatsApp message with batching
 */
function sb_whatsapp_batch_message($conversation_id, $user_id, $message, $attachments, $user, $extra_data) {
    // Skip batching for new conversations (first message should respond immediately)
    if ($extra_data['new_conversation']) {
        return false;
    }

    // Create table if doesn't exist
    sb_whatsapp_batch_init();
    
    $batch_delay = 5; // 5 seconds - wait for users to finish their thought burst
    $max_batch_age = 30; // 30 seconds - auto-expire old batches that weren't processed
    $now = time();
    
    // Serialize attachments for storage
    $attachments_json = !empty($attachments) ? json_encode($attachments) : '';
    
    // First, check for very old pending messages and mark them as expired
    $expired_cutoff = date('Y-m-d H:i:s', $now - $max_batch_age);
    $old_messages = sb_db_get('SELECT id FROM sb_wa_message_queue WHERE conversation_id = ' . $conversation_id . ' AND processed = 0 AND created_at < "' . $expired_cutoff . '"', false);
    if ($old_messages) {
        error_log("🗑️ [WA BATCH] Found " . count($old_messages) . " expired message(s) older than " . $max_batch_age . "s - marking as processed to prevent stale batching");
        sb_db_query('UPDATE sb_wa_message_queue SET processed = 2 WHERE conversation_id = ' . $conversation_id . ' AND processed = 0 AND created_at < "' . $expired_cutoff . '"');
    }
    
    // Check for pending messages in this conversation (excluding expired ones)
    $pending = sb_db_get('SELECT id, message, attachments, created_at FROM sb_wa_message_queue WHERE conversation_id = ' . $conversation_id . ' AND processed = 0 ORDER BY created_at ASC', false);
    
    if ($pending) {
        $oldest_time = strtotime($pending[0]['created_at']);
        $time_since_oldest = $now - $oldest_time;
        
        // If oldest message is older than batch_delay, process all pending + new message
        if ($time_since_oldest >= $batch_delay) {
            error_log("📦 [WA BATCH] Processing " . count($pending) . " pending message(s) + new message for conversation $conversation_id");
            
            // Combine all pending messages + new message
            $combined_messages = [];
            $combined_attachments = [];
            
            foreach ($pending as $p) {
                if (!empty($p['message'])) {
                    $combined_messages[] = $p['message'];
                }
                if (!empty($p['attachments'])) {
                    $pending_attachments = json_decode($p['attachments'], true);
                    if (is_array($pending_attachments)) {
                        $combined_attachments = array_merge($combined_attachments, $pending_attachments);
                    }
                }
            }
            
            if (!empty($message)) {
                $combined_messages[] = $message;
            }
            if (!empty($attachments)) {
                $combined_attachments = array_merge($combined_attachments, $attachments);
            }
            
            $combined_message = implode("\n\n", $combined_messages);
            
            // Mark all pending as processed
            sb_db_query('UPDATE sb_wa_message_queue SET processed = 1 WHERE conversation_id = ' . $conversation_id);
            
            // Process the combined message with all attachments
            error_log("📦 [WA BATCH] Combined message: " . strlen($combined_message) . " chars, " . count($combined_attachments) . " attachments");
            sb_messaging_platforms_functions($conversation_id, $combined_message, $combined_attachments, $user, $extra_data);
            
            return true; // Batched and processed
        } else {
            // Still within batch window - queue this new message and wait for more
            error_log("📦 [WA BATCH] Queueing message for conversation $conversation_id (waiting for more messages in burst)");
            sb_db_query("INSERT INTO sb_wa_message_queue (conversation_id, user_id, message, attachments, created_at, processed) VALUES (" . $conversation_id . ", " . $user_id . ", '" . sb_db_escape($message) . "', '" . sb_db_escape($attachments_json) . "', NOW(), 0)");
            return true; // Queued
        }
    } else {
        // No pending messages - queue this one BUT with a very short delay
        // If another message arrives within batch_delay, they'll be combined
        // If not, the cron will process it
        error_log("📦 [WA BATCH] First message in potential burst for conversation $conversation_id - waiting " . $batch_delay . "s for more messages");
        sb_db_query("INSERT INTO sb_wa_message_queue (conversation_id, user_id, message, attachments, created_at, processed) VALUES (" . $conversation_id . ", " . $user_id . ", '" . sb_db_escape($message) . "', '" . sb_db_escape($attachments_json) . "', NOW(), 0)");
        
        // Schedule a delayed processing check to ensure single messages are processed after batch_delay
        sb_whatsapp_schedule_batch_processing($conversation_id, $batch_delay);
        
        return true; // Queued
    }
}

/*
 * Schedule delayed batch processing (ensures single messages get processed)
 */
function sb_whatsapp_schedule_batch_processing($conversation_id, $delay_seconds) {
    // Use a background HTTP request to trigger processing after delay
    // This ensures messages are processed even if no new messages arrive
    $url = SB_URL . '/apps/whatsapp/batch_processor.php?conversation_id=' . $conversation_id;
    
    // Using shell_exec with sleep in background (works on most Linux servers)
    if (function_exists('shell_exec') && !in_array('shell_exec', array_map('trim', explode(',', ini_get('disable_functions'))))) {
        $cmd = 'sleep ' . intval($delay_seconds + 1) . ' && curl -s "' . $url . '" > /dev/null 2>&1 &';
        @shell_exec($cmd);
        error_log("📦 [WA BATCH] Scheduled delayed processing for conversation $conversation_id in " . ($delay_seconds + 1) . "s");
    } else {
        error_log("📦 [WA BATCH] Warning: shell_exec not available - relying on micro-cron for processing");
    }
}

/*
 * Process expired batches (called by cron)
 */
function sb_whatsapp_batch_process_expired() {
    // Check if table exists before processing
    $table_exists = sb_db_get("SHOW TABLES LIKE 'sb_wa_message_queue'");
    if (!$table_exists) {
        // Table doesn't exist yet - initialize it on first use
        sb_whatsapp_batch_init();
        return; // No messages to process on first run
    }
    
    $batch_delay = 5; // 5 seconds - wait for users to finish their thought burst
    $cutoff_time = date('Y-m-d H:i:s', time() - intval($batch_delay));
    
    // Get total pending count for logging
    $total_pending = sb_db_get('SELECT COUNT(*) as count FROM sb_wa_message_queue WHERE processed = 0');
    $pending_count = $total_pending ? $total_pending['count'] : 0;
    
    // Only log when there are actually pending messages (don't spam when idle)
    if ($pending_count > 0) {
        sb_chatbot_log("📦 [WA BATCH] Found {$pending_count} pending message(s) older than {$batch_delay}s (cutoff: {$cutoff_time})");
    }
    
    // Find conversations with unprocessed messages older than batch_delay
    $conversations = sb_db_get('SELECT DISTINCT conversation_id FROM sb_wa_message_queue WHERE processed = 0 AND created_at < "' . $cutoff_time . '"', false);
    
    if ($conversations) {
        sb_chatbot_log("📦 [WA BATCH] Processing " . count($conversations) . " conversation(s) with expired messages");
        
        foreach ($conversations as $conv) {
            $conversation_id = $conv['conversation_id'];
            
            // Get all pending messages for this conversation
            $pending = sb_db_get('SELECT id, user_id, message, attachments FROM sb_wa_message_queue WHERE conversation_id = ' . $conversation_id . ' AND processed = 0 ORDER BY created_at ASC', false);
            
            if ($pending) {
                // Combine messages and attachments
                $combined_messages = [];
                $combined_attachments = [];
                
                foreach ($pending as $p) {
                    if (!empty($p['message'])) {
                        $combined_messages[] = $p['message'];
                    }
                    if (!empty($p['attachments'])) {
                        $pending_attachments = json_decode($p['attachments'], true);
                        if (is_array($pending_attachments)) {
                            $combined_attachments = array_merge($combined_attachments, $pending_attachments);
                        }
                    }
                }
                $combined_message = implode("\n\n", $combined_messages);
                
                // Get conversation details
                $conversation = sb_db_get('SELECT user_id, source, extra FROM sb_conversations WHERE id = ' . $conversation_id);
                if ($conversation) {
                    $user = sb_get_user($conversation['user_id']);
                    if ($user) {
                        // Get phone from user
                        $phone = sb_isset($user, 'phone', '');
                        
                        // Mark as processed
                        sb_db_query('UPDATE sb_wa_message_queue SET processed = 1 WHERE conversation_id = ' . $conversation_id);
                        
                        // Process the combined message with attachments
                        // Get message preview for logging
                        $msg_texts = array_map(function($msg) {
                            return isset($msg['message']) ? $msg['message'] : '';
                        }, $pending);
                        $combined_text = implode(' ', array_filter($msg_texts));
                        $msg_preview = strlen($combined_text) > 60 ? substr($combined_text, 0, 60) . '...' : $combined_text;
                        
                        sb_chatbot_log("📦 [WA BATCH] Processing " . count($pending) . " msg(s): \"{$msg_preview}\" | conv:{$conversation_id} | att:" . count($combined_attachments));
                        sb_messaging_platforms_functions($conversation_id, $combined_message, $combined_attachments, $user, [
                            'source' => 'wa',
                            'platform_value' => $phone,
                            'new_conversation' => false,
                            'extra' => $conversation['extra']
                        ]);
                    }
                }
            }
        }
    }
}

?>
