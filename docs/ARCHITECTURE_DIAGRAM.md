# 🏗️ Chatbot System Architecture

## Overall System Flow

```mermaid
graph TB
    User[👤 User] --> WebChat[🌐 Web Chat Widget]
    User --> WhatsApp[📱 WhatsApp]
    
    WebChat --> Ajax[ajax.php<br/>AJAX Handler]
    WhatsApp --> Webhook[whatsapp/post.php<br/>Webhook Handler]
    
    Webhook --> Batch[functions_batch.php<br/>Batching Engine<br/>⏱️ 5s window]
    
    Ajax --> BotTrigger[functions_messages.php<br/>Bot Trigger Engine]
    Batch --> BotTrigger
    
    BotTrigger --> PrefCheck{Check AI<br/>Preference?}
    
    PrefCheck -->|OpenAI Saved| OpenAIDirect[🤖 OpenAI Direct]
    PrefCheck -->|No Preference| SmartRoute{Smart<br/>Routing?}
    
    SmartRoute -->|Try Sapienta AI| OpenAIDirect
    SmartRoute -->|Talk to Real| Human[👨‍💼 Human Takeover]
    SmartRoute -->|Normal Message| Machinery[🏭 Machinery Assistant<br/>Primary AI]
    
    Machinery --> Quality[fuzzy_quality_check.php<br/>Quality Scoring<br/>0-100]
    
    Quality --> ScoreCheck{Score ≥<br/>Threshold?}
    
    ScoreCheck -->|✅ Pass<br/>≥40/50| SendUser[📤 Send to User]
    ScoreCheck -->|❌ Fail<br/><40/50| ModeCheck{Manual<br/>Mode?}
    
    ModeCheck -->|Yes| Chips[Show Choice Chips<br/>🔘 Try Sapienta AI<br/>🔘 Talk to Real Person]
    ModeCheck -->|No| FallbackAI[🔄 Auto-Fallback<br/>to OpenAI]
    
    FallbackAI --> OpenAIFallback{OpenAI<br/>Success?}
    OpenAIFallback -->|✅ Yes| SendUser
    OpenAIFallback -->|❌ No| Human
    
    Machinery -->|Timeout/Error| AutoFallback[⚡ Auto-Fallback<br/>to OpenAI<br/>NO CHIPS!]
    AutoFallback --> SendUser
    
    OpenAIDirect --> SendUser
    Chips --> SendUser
    Human --> SendUser
    
    style Machinery fill:#4a90e2
    style OpenAIDirect fill:#50c878
    style Quality fill:#ffa500
    style Chips fill:#ff6b6b
    style AutoFallback fill:#9b59b6
    style SendUser fill:#2ecc71
```

## Key Components

### 1. Entry Points
- **Web Chat Widget**: Direct AJAX to `ajax.php`
- **WhatsApp**: Webhook to `whatsapp/post.php` → Batching

### 2. Message Processing
- **Batching Engine**: Combines multiple WhatsApp messages within 5s window
- **Bot Trigger**: Routes to appropriate AI system
- **Smart Routing**: Detects choice chip selections

### 3. AI Systems
- **Machinery Assistant** (Primary): Specialized technical AI
- **OpenAI/Sapienta** (Fallback): General-purpose AI
- **Quality Check**: Fuzzy logic scoring (0-100)

### 4. Fallback Logic
- **Timeout**: Auto-fallback to OpenAI (no chips)
- **Low Quality**: Show chips (manual) or try OpenAI (auto)
- **User Choice**: Save preference for future messages

---

*Created: October 2025*
*System: Supa-Board Chatbot*



