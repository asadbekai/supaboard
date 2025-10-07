# Message Batching Implementation

This system implements message batching for both the web chat widget and WhatsApp to provide a better conversational experience.

## How It Works

When users send multiple messages in quick succession, the system waits 2.5 seconds of inactivity before combining all messages and sending a single response to the AI chatbot.

### Web Chat (Client-Side)
- **Location**: `script/js/main.js`
- **How**: JavaScript debouncing in the browser
- **Typing Detection**: Monitors user typing activity
- **Behavior**: Waits until user stops typing + 2.5 seconds before responding

### WhatsApp (Server-Side)
- **Location**: `script/apps/whatsapp/functions_batch.php`
- **How**: Database queue + time-based processing with micro-cron triggers
- **Behavior**: 
  - First message in a conversation responds immediately
  - Subsequent messages are queued for 5 seconds to catch multi-message bursts
  - If a new message arrives and the oldest queued message is > 5 seconds old, all queued messages are combined and processed
  - Single queued messages are processed automatically after 5 seconds via:
    - Background scheduled processor (if shell_exec available) - triggers after ~6s
    - Micro-cron triggers (admin panel polling) - backup method
    - Main cron job (fallback)

## Technical Details

### Database Table
```sql
CREATE TABLE sb_wa_message_queue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT NOT NULL,
    user_id INT NOT NULL,
    message TEXT,
    created_at DATETIME NOT NULL,
    processed TINYINT DEFAULT 0,
    INDEX idx_conversation (conversation_id, processed),
    INDEX idx_created (created_at)
)
```

### Key Functions

**WhatsApp Batching:**
- `sb_whatsapp_batch_init()` - Creates the queue table
- `sb_whatsapp_batch_message()` - Queues or processes messages
- `sb_whatsapp_batch_process_expired()` - Cron job to process old queued messages

**Web Chat Batching:**
- `SBApps.dialogflow.processBatch()` - Combines and sends queued messages
- `SBApps.dialogflow.processMachineryBatch()` - Same for Machinery Assistant

### Configuration

**Batch Delay**: 
- **Web chat**: 2.5 seconds
- **WhatsApp**: 5 seconds (allows users time to complete multi-message thoughts)

To change the delay:
- **Web chat**: Edit `batching_delay` in `script/js/main.js` (line ~6800)
- **WhatsApp**: Edit `$batch_delay` in `script/apps/whatsapp/functions_batch.php` (lines 62 & 163)

## Files Modified

1. `script/js/main.js` - Client-side batching for web chat
2. `script/apps/whatsapp/post.php` - WhatsApp webhook integration with micro-cron
3. `script/apps/whatsapp/functions_batch.php` - WhatsApp batching logic (NEW)
4. `script/apps/whatsapp/batch_processor.php` - Background batch processor endpoint (NEW)
5. `script/include/functions.php` - Main cron job integration
6. `script/include/ajax.php` - Micro-cron triggers in frequently-called AJAX actions

## Testing

### Web Chat
1. Open the chat widget
2. Send multiple messages quickly (< 2.5 seconds apart)
3. The chatbot should wait until you stop typing and then respond to all messages at once

### WhatsApp
1. Send a message from WhatsApp (first message responds immediately)
2. Send 2-3 more messages within 5 seconds
3. The chatbot should combine them and respond once with a single combined answer
4. Single messages are processed automatically after ~6 seconds via background processor (or sooner via micro-cron)

## Troubleshooting

**Web chat not batching:**
- Check browser console for errors
- Ensure `main.js` is loaded (not cached)
- Clear browser cache

**WhatsApp not batching:**
- Check error logs: `tail -f /var/www/html/error_log`
- Verify table was created: `SHOW TABLES LIKE 'sb_wa_message_queue'`
- Check micro-cron triggers are working (look for "WA BATCH CRON" in logs)
- First messages in new conversations always respond immediately (by design)
- The micro-cron runs automatically when:
  - New WhatsApp messages arrive
  - Admin checks for new conversations
  - Admin checks for new messages in active conversations

## Why Not "User is Typing" for WhatsApp?

WhatsApp Business API does not expose "user is typing" events to servers. The typing indicator you see in the consumer WhatsApp app is a peer-to-peer presence signal that's not available via webhook.

Instead, we use a time-based approach: if messages arrive within 5 seconds of each other, they're batched together. The system includes:
- **Background scheduled processing**: Automatically processes single messages after 5-6 seconds
- **Multiple micro-cron triggers**: Admin panel polling can process messages sooner if agent is actively monitoring
- **Fallback cron**: Main system cron provides additional reliability

This multi-layered approach gives users 5 seconds to send multiple messages (realistic typing time) while ensuring single messages are automatically processed within 6 seconds.
