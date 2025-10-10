# AI Middleware Integration Guide

This guide explains how to integrate the external AI middleware with your Sapienta installation.

## Overview

The AI middleware acts as a proxy between Sapienta and OpenAI API, providing:
- Centralized API key management
- Token usage tracking
- Request/response logging
- Fallback support

## Architecture

```
User Message → Sapienta → Middleware (Replit) → OpenAI API
                                ↓
                         Token usage tracked
                                ↓
                         Response returned
```

## Prerequisites

1. ✅ Middleware deployed on Replit (follow `REPLIT_MIDDLEWARE_SPECIFICATION.md`)
2. ✅ Middleware URL (e.g., `https://your-repl.replit.app`)
3. ✅ OpenAI API key configured in middleware
4. ✅ Sapienta codebase updated (already done)

## Configuration Steps

### Step 1: Deploy Middleware on Replit

1. Create a new Node.js Repl on Replit
2. Follow the specification in `REPLIT_MIDDLEWARE_SPECIFICATION.md`
3. Add your OpenAI API key in Replit Secrets:
   - Key: `OPENAI_API_KEY`
   - Value: `sk-your-openai-api-key`
4. Start the service and copy the public URL

### Step 2: Configure Sapienta

1. **Login to Sapienta Admin Panel**

2. **Navigate to Settings:**
   ```
   Settings → Artificial Intelligence → Sapienta AI
   ```

3. **Enable External Endpoint:**
   - Find "**Use external AI endpoint**" checkbox
   - ✅ Check this option to enable middleware

4. **Enter Middleware URL:**
   - Find "**External endpoint URL**" field
   - Enter your Replit URL: `https://your-repl.replit.app`
   - ⚠️ Do NOT include `/api/proxy` - just the base URL

5. **Save Settings**

### Step 3: Keep Existing Settings

You can keep your existing OpenAI settings:
- ✅ **Sync mode** - Keep as is
- ✅ **API key** - Optional (middleware uses its own key)
- ✅ **Chatbot mode** - Keep your preferred mode
- ✅ **Model** - Keep your preferred model
- ✅ All other OpenAI settings work the same

## How It Works

### When External Endpoint is ENABLED:

```php
// Request Flow:
Sapienta → sends to → Middleware URL + /api/proxy
Middleware → validates token → calls OpenAI
OpenAI → returns response → Middleware → Sapienta

// Token tracking still works!
Sapienta receives usage data and tracks tokens normally
```

### When External Endpoint is DISABLED:

```php
// Request Flow (original):
Sapienta → directly calls → OpenAI API
Token tracking works as before
```

## Request Format (Automatic)

When enabled, Sapienta automatically sends requests in this format:

```json
{
  "url_part": "chat/completions",
  "post_fields": {
    "model": "gpt-4o-mini",
    "messages": [...]
  },
  "type": "POST",
  "conversation_id": 123,
  "token": "admin-user-token"
}
```

You don't need to do anything - this happens automatically!

## Testing

### Test 1: Health Check

```bash
curl https://your-repl.replit.app/health
```

**Expected Response:**
```json
{
  "status": "ok",
  "timestamp": "2025-10-10T12:00:00.000Z",
  "service": "openai-middleware"
}
```

### Test 2: Send Chat Message

1. Login to Sapienta
2. Open a conversation
3. Send a message that triggers AI
4. Check:
   - ✅ AI responds correctly
   - ✅ Response time is reasonable
   - ✅ Token usage is tracked in Sapienta

### Test 3: Check Middleware Logs

1. Open Replit console
2. Send a test message in Sapienta
3. Check logs show:
   ```
   [2025-10-10 12:00:00] Request: POST /api/proxy
     - Token: ***abcd
     - URL Part: chat/completions
     - Model: gpt-4o-mini
     - Conversation ID: 123
   
   [2025-10-10 12:00:05] Response: 200
     - Duration: 2.3s
     - Tokens Used: 150
     - Status: success
   ```

## Troubleshooting

### Error: "external-endpoint-error"

**Cause:** Middleware returned an error

**Solutions:**
1. Check middleware is running on Replit
2. Verify URL is correct (no trailing slash)
3. Check Replit logs for errors
4. Verify OpenAI API key is valid

### Error: Connection timeout

**Cause:** Cannot reach middleware

**Solutions:**
1. Verify middleware URL is publicly accessible
2. Check Replit service is running
3. Test health endpoint: `curl https://your-repl.replit.app/health`

### AI not responding

**Cause:** Middleware not receiving requests

**Solutions:**
1. Verify "Use external AI endpoint" is checked
2. Check "External endpoint URL" is correct
3. Clear browser cache
4. Check admin token is valid (logout/login)

### Token tracking not working

**Cause:** Middleware not returning usage data

**Solutions:**
1. Check middleware code returns full OpenAI response
2. Verify `usage` object is included in response
3. Check Replit logs for errors
4. Test with direct OpenAI call (disable external endpoint)

## Fallback Mode

If middleware fails, you can quickly switch back:

1. Uncheck "**Use external AI endpoint**"
2. Save settings
3. Sapienta will use direct OpenAI calls again

## Benefits

✅ **Centralized Control** - All OpenAI requests go through one service  
✅ **Easy Monitoring** - Check Replit logs for all API activity  
✅ **Token Tracking** - Still works with existing system  
✅ **Flexible** - Can add features without changing Sapienta  
✅ **Secure** - API key stored only in middleware  
✅ **Fallback** - Can disable and use direct calls anytime  

## Code Changes Summary

### Modified Files:

1. **`script/apps/dialogflow/functions.php`**
   - Updated `sb_open_ai_curl()` function
   - Added middleware support with fallback

2. **`script/apps/dialogflow/settings.json`**
   - Added "Use external AI endpoint" checkbox
   - Added "External endpoint URL" text field

3. **`script/resources/languages/admin/settings/source.json`**
   - Added translations for new settings

### How It Works in Code:

```php
// In sb_open_ai_curl():
$use_external = sb_get_multi_setting('open-ai', 'open-ai-use-external-endpoint');
$external_url = sb_get_multi_setting('open-ai', 'open-ai-external-endpoint-url');

if ($use_external && $external_url) {
    // Route through middleware
    $response = sb_curl($external_url . '/api/proxy', ...);
} else {
    // Direct OpenAI call (original behavior)
    $response = sb_curl('https://api.openai.com/v1/' . $url_part, ...);
}

// Token tracking works either way
sb_cloud_membership_use_credits($model, 'open-ai', $tokens, $conversation_id);
```

## Security Notes

- ✅ Admin token required for all requests
- ✅ Middleware validates token exists
- ✅ OpenAI API key never exposed to Sapienta
- ✅ HTTPS enforced (Replit provides SSL)
- ✅ No sensitive data logged (tokens hashed)

## Next Steps

1. ✅ Deploy middleware on Replit
2. ✅ Configure Sapienta settings
3. ✅ Test with sample conversations
4. ✅ Monitor Replit logs
5. ✅ Enjoy centralized AI management!

## Support

If you encounter issues:

1. Check middleware logs in Replit console
2. Test health endpoint
3. Verify all configuration steps
4. Try fallback mode (disable external endpoint)

---

**Last Updated:** October 2025  
**Version:** 1.0.0

