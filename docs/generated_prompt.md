# machinery-assistant Integration - Critical response

## 🔧 API ENDPOINTS & AUTHENTICATION

### Base Configuration
- **Base API URL**: https://machinery-assistant.sapienta.ai
- **API Key Location**: header
- **API Key Header Name**: X-API-Key

### Specific Endpoints
- **Chat Creation Endpoint**: POST /chat/create
- **Message Sending Endpoint**: POST legacy/ (with leading slash)
- **Authentication Method**: API key

### Request Format Examples
```json
// Chat Creation Request
{
  "plant": "ADMIN-PLANT-NAME"
}

// Message Sending Request  
{
  "chatID": "chatID",
  "userPrompt": "message content",
  "additionalOptions": {}
}
```

## 🆔 CHAT ID LIFECYCLE MANAGEMENT

### ChatID Validity
- **ChatID Expiration**: No
- **ChatID Reuse**: create new chat for each conversation
- **Invalid ChatID Handling**: fallback conversation message saying that there is a problem retrieving the chat

### Caching Strategy
- **Storage Location**: saved inside the admin database nder the sb_conversations table adding a column called chat_id.
- **Cache Duration**: until the conversation record exist
- **Cache Invalidation**: the legacy/ service validate the chat not the support board

## 🏭 PLANT NAME SCOPE & MANAGEMENT

### Admin Plant Assignment
- **Plant Quantity per Admin**: 1
- **Plant Name Configuration**: admin
- **Plant Name per Conversation**: Same plant for all conversations related to admin. support board already create a unique db that manage conversations that are created by a admin user.

### Plant Name Format
- **Plant Name Format**: none
- **Plant Name Validation**: new chat creation will fail, i that case send a fallback conversation message that say the plant name is not found
- **Default Plant Behavior**: empty

## ⚠️ ERROR HANDLING & FALLBACKS

### API Failure Scenarios
- **API Unavailable**: show a fallback conversation message that tells the service is actually down
- **Invalid Plant Name**: send a fallback conversation message that say the plant name is not found
- **ChatID Creation Fails**: show a fallback conversation message that tells the chat feature is failing
- **Message Send Fails**: fallback message, Unable to send message to Machinery Assistant. Please try again or contact support.

## 🔄 PROVIDER SELECTION LOGIC

### Selection Mechanism
- **Provider Choice**: leave as-is
- **Priority Order**: leave as-is
- **User Type Restrictions**: leave as-is
- **Provider Activation Mechanism**: leave as-is (use a logic similar to the existing activation logics)

### Provider Switching
- **Mid-Conversation Switch**: leave as-is
- **Existing Conversations**: leave as-is
- **Fallback Triggers**: leave as-is

## 💬 CONVERSATION MIGRATION & COMPATIBILITY

### Existing Data
- **Current Conversations**: leave as-is
- **Conversation History**: leave as-is
- **Message Threading**: leave as-is

### Data Structure
- **Conversation ID Mapping**: any time a new message inside a conversation is sent if the sb_conversations.chat_id exist use it for contact the endpoint if not call the new chat endpoint
- **Message Storage**: machinery response will be use as the SB message to be save

## 📝 RESPONSE FORMAT HANDLING

### Current Implementation
- **Immediate Need**: Just render the 'prompt' field
- **Future Extensions**: Add images and metadata management.

### Response Processing
```json
// Full response structure planning
{
  "reply": {
    "prompt": "Main response text",
    "images": "Image handling needed later?",
    "metadata": {
      "results": {
        "messages": "ignore",
        "conversation_id": "ignore"
      }
    }
  }
}
```

## 🔐 SECURITY & VALIDATION

### API Security
- **Rate Limiting**: leave as is
- **API Key Security**: leave as is (check how openai api key is stored)
- **Plant Name Security**: no

### Access Control
- **Admin Validation**: none
- **Cross-Plant Access**: none


### Multi-Setting Storage
- **Setting Key Format**: machinery-assistant should have its own settings section in settings.json
- **Setting Scope**: per-admin setting (sb_get_multi_setting('machinery-assistant', 'plant-name'))

---