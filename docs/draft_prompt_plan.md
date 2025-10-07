# machinery-assistant Integration - Main Goals & Requirements

## 🎯 OBJECTIVE:
Integrate a new AI provider called "machinery-assistant" specialized in industrial machine support into the Sapienta_SB system as a **third AI provider option** alongside existing OpenAI and Dialogflow providers in **"Settings → Artificial Intelligence"**.

## 🔧 PROVIDER FUNCTIONALITY:
- **API Integration**: https://machinery-assistant.sapienta.ai
- **Authentication**: API_KEY via X-API-Key header
- **Chat Management**: Requires chatID before sending messages
- **Plant Scope**: Each admin has access to one specific plant
- **Response Format**: Returns structured JSON with prompt, images, and metadata

### API Workflow:
1. **Chat Creation**: `POST /chat/create` with `{"plant": "ADMIN-PLANT-NAME"}` → returns chatID
2. **Message Sending**: `POST /legacy/` with `{"chatID": "existing_chatID", "userPrompt": "message", "additionalOptions": {}}`

## 🏗️ INTEGRATION APPROACH:
**IMPORTANT**: machinery-assistant will be integrated as a **third AI provider option** in the existing **"Settings → Artificial Intelligence"** section, following the same architectural pattern as OpenAI and Dialogflow providers.

- **Location**: Same settings area as OpenAI and Dialogflow
- **Structure**: Multi-input configuration section 
- **Functions**: Added to existing `dialogflow/functions.php`
- **Pattern**: Follows `sb_get_multi_setting('provider', 'setting')` convention

### Response Structure:

```json
{
    "reply": {
        "prompt": "Hello! I am Machinery AI Assistant, specialized in supporting technicians, service engineers, and end-users of industrial machines—specifically for the CAST_ACS1500 project and its components. I can help you with:\n\n- Troubleshooting and diagnostics for machine faults or alarms\n- Step-by-step maintenance and repair procedures\n- Wiring diagrams, part identification, and BOM lookups\n- Operating instructions and parameter settings\n- Locating and interpreting technical documentation, manuals, and service notes\n- Visual references (photos, diagrams) if needed\n\nIf you have a specific question or need help with a particular node or component (e.g., an extruder, doser, pump, etc.), just let me know! What would you like assistance with today?",
        "images": [],
        "metadata": {
            "results": {
                "messages": [
                    {
                        "role": "assistant",
                        "content": "Hello! I am Machinery AI Assistant, specialized in supporting technicians, service engineers, and end-users of industrial machines—specifically for the CAST_ACS1500 project and its components. I can help you with:\n\n- Troubleshooting and diagnostics for machine faults or alarms\n- Step-by-step maintenance and repair procedures\n- Wiring diagrams, part identification, and BOM lookups\n- Operating instructions and parameter settings\n- Locating and interpreting technical documentation, manuals, and service notes\n- Visual references (photos, diagrams) if needed\n\nIf you have a specific question or need help with a particular node or component (e.g., an extruder, doser, pump, etc.), just let me know! What would you like assistance with today?",
                        "name": null,
                        "function_call": null,
                        "tool_calls": null,
                        "tool_call_id": null,
                        "metadata": {
                            "citations": [],
                            "tool_calls": [],
                            "aggregated_search_result": "[]"
                        },
                        "structured_content": null,
                        "image_url": null,
                        "image_data": null
                    }
                ],
                "conversation_id": "2490a89a-bf5e-4917-b2b2-8ffbbea04d95"
            }
        }
    }
}
```

## 📋 KEY REQUIREMENTS:

### 1. **System Compatibility & Integration Architecture**
- Sapienta_SB continues working exactly as before
- **Integration Location**: Add machinery-assistant to existing AI settings in `script/apps/dialogflow/settings.json`
- **Functions Location**: Add API functions to existing `script/apps/dialogflow/functions.php`
- **Settings Pattern**: Follow OpenAI/Dialogflow multi-setting structure:
  - `sb_get_multi_setting('machinery-assistant', 'machinery-assistant-active')`
  - `sb_get_multi_setting('machinery-assistant', 'machinery-assistant-api-key')`
  - `sb_get_multi_setting('machinery-assistant', 'machinery-assistant-plant-name')`
- **Admin Interface**: Accessible via **Settings → Artificial Intelligence → Machinery Assistant** section

### 2. **Conversation Management**
- **ChatID Creation**: Automatically create chatID when starting new conversations
- **ChatID Storage**: Store in new `chat_id` field in `sb_conversations` table
- **ChatID Reuse**: Use existing chatID for ongoing conversations
- **Fallback Logic**: Show user-friendly error messages when API fails

### 3. **Admin Plant Access**
- **One Plant per Admin**: Each admin user has access to exactly one plant
- **Plant Storage**: Store plant name using `sb_get_multi_setting('machinery-assistant', 'machinery-assistant-plant-name')`
- **Conversation Scope**: All conversations by an admin use their assigned plant
- **Settings Integration**: Plant configuration stored alongside API key in same multi-input section

### 4. **Response Handling**
- **Initial Implementation**: Render only the `prompt` field from responses
- **Future Extensions**: Plan for images and metadata handling later
- **Message Storage**: Save machinery-assistant responses as standard SB messages

### 5. **Implementation Architecture (Following Existing AI Provider Pattern)**
- **Settings File**: `script/apps/dialogflow/settings.json`
  - Add new `multi-input` section with id `machinery-assistant`
  - Include: Enable checkbox, API key, Plant name, Sync mode
- **Functions File**: `script/apps/dialogflow/functions.php`
  - Add functions: `sb_machinery_assistant_message()`, `sb_machinery_assistant_create_chat()`, etc.
- **AJAX Integration**: `script/include/ajax.php`
  - Add case: `machinery-assistant-message`
- **Frontend Integration**: `script/js/main.js`
  - Add `SBApps.machineryAssistant` object following OpenAI pattern
- **Settings Integration**: `script/include/functions_settings.php`
  - Add settings to frontend CHAT_SETTINGS object

## 🎯 IMPLEMENTATION GOALS:

✅ **Phase 1 (Current)**: Basic integration with prompt rendering  
🔄 **Phase 2 (Future)**: Enhanced response handling with images/metadata  
🔄 **Phase 3 (Future)**: Advanced plant management features  

## 🛡️ ERROR HANDLING STRATEGY:

- **API Unavailable**: "Service is currently down"
- **Invalid Plant**: "Plant name not found"  
- **Chat Creation Failed**: "Chat feature is failing"
- **Message Send Failed**: "Unable to send message to Machinery Assistant"

---

*For detailed technical specifications, see `generated_prompt.md`*

TASK:
PLAN THE DEVELOPMENT FOR AI PROVIDER INTEGRATION
IMPLEMENT machinery-assistant AS THIRD AI OPTION IN "SETTINGS → ARTIFICIAL INTELLIGENCE"

---