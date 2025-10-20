# 🌐 Web Chat Widget Flow

## Detailed Message Flow

```mermaid
sequenceDiagram
    actor User
    participant Frontend as Chat Widget<br/>(chat.js)
    participant Ajax as ajax.php<br/>Send Message
    participant Pref as AI Preference<br/>Storage
    participant Smart as Smart Routing<br/>Detection
    participant Machinery as Machinery<br/>Assistant API
    participant Quality as Quality Check<br/>(Fuzzy Logic)
    participant OpenAI as OpenAI API<br/>(Fallback)
    
    User->>Frontend: Types message
    Frontend->>Ajax: AJAX POST<br/>send-message
    
    rect rgb(200, 220, 255)
        Note over Ajax,Pref: Priority 1: Check User Preference
        Ajax->>Pref: ai_preference_[conv_id]?
        alt Preference = OpenAI
            Pref-->>Ajax: OpenAI saved
            Ajax->>OpenAI: Direct route
            OpenAI-->>Ajax: Response
            Ajax-->>User: ✅ Answer
        else No Preference
            Pref-->>Ajax: None
        end
    end
    
    rect rgb(255, 240, 200)
        Note over Ajax,Smart: Priority 2: Smart Routing
        Ajax->>Smart: Check message content
        alt "Try Sapienta AI"
            Smart->>Pref: Save OpenAI preference
            Smart->>Ajax: Get original question
            Ajax->>OpenAI: Call with original Q<br/>(suppress_human_takeover)
            OpenAI-->>Ajax: Response
            Ajax-->>User: ✅ Answer
        else "Talk to Real Person"
            Smart->>Ajax: Route to human
            Ajax-->>User: 👨‍💼 Human takeover
        else Normal message
            Smart-->>Ajax: Continue
        end
    end
    
    rect rgb(200, 255, 220)
        Note over Ajax,Machinery: Priority 3: Primary AI
        Ajax->>Machinery: POST to machinery-assistant.sapienta.ai
        Note over Machinery: Timeout: 30s
        
        alt Success
            Machinery-->>Ajax: Response text
            Ajax->>Quality: Check quality
            Quality->>Quality: Analyze user input<br/>(Technical? Complexity?)
            Quality->>Quality: Score response (0-100)<br/>Penalties & Bonuses
            
            alt Score ≥ 40 (general) or ≥ 50 (technical)
                Quality-->>Ajax: ✅ PASS
                Ajax-->>User: Response
            else Score < Threshold (Manual Mode)
                Quality-->>Ajax: ❌ FAIL
                Ajax-->>User: Show chips:<br/>🔘 Try Sapienta AI<br/>🔘 Talk to Real Person
            end
            
        else Timeout/Error (sb-machinery-fallback)
            Machinery-->>Ajax: Fallback flag
            Note over Ajax,OpenAI: NEW: Auto-fallback (no chips!)
            Ajax->>OpenAI: Try OpenAI
            alt OpenAI Success
                OpenAI-->>Ajax: Response
                Ajax-->>User: ✅ Answer
            else OpenAI Fails
                OpenAI-->>Ajax: Error
                Ajax-->>User: 👨‍💼 Human takeover
            end
        end
    end
```

## Response Time Comparison

```mermaid
gantt
    title Message Response Timeline
    dateFormat X
    axisFormat %Ss
    
    section Normal Flow
    User sends message          :0, 1s
    AJAX request                :1s, 2s
    Machinery API call          :2s, 8s
    Quality check               :8s, 9s
    Response to user            :9s, 10s
    
    section Timeout Scenario (OLD)
    User sends message          :10s, 11s
    AJAX request                :11s, 12s
    Machinery timeout           :12s, 42s
    Show chips (wait for click) :42s, 52s
    User clicks                 :52s, 53s
    OpenAI call                 :53s, 58s
    Response to user            :58s, 59s
    
    section Timeout Scenario (NEW)
    User sends message          :60s, 61s
    AJAX request                :61s, 62s
    Machinery timeout           :62s, 92s
    Auto-fallback to OpenAI     :92s, 97s
    Response to user            :97s, 98s
```

**Time Saved: ~15 seconds** (no user interaction needed!)

## Quality Scoring Flow

```mermaid
graph LR
    subgraph Input
        UserQ[User Question]
    end
    
    subgraph Analysis
        UserQ --> Analyze[Analyze User Input]
        Analyze --> TechCheck{Technical<br/>Question?}
        TechCheck -->|Yes<br/>Complexity ≥15| Tech[Technical<br/>Threshold: 50]
        TechCheck -->|No<br/>Complexity <15| Gen[General<br/>Threshold: 40]
    end
    
    subgraph Scoring
        AIResp[AI Response] --> Score[Start: 100]
        Score --> Penalties[Apply Penalties<br/>-30 to -100]
        Penalties --> Bonuses[Apply Bonuses<br/>+10 to +25]
        Bonuses --> Final[Final Score]
    end
    
    subgraph Decision
        Final --> Compare{Score ≥<br/>Threshold?}
        Tech --> Compare
        Gen --> Compare
        
        Compare -->|Yes| Pass[✅ Send Response]
        Compare -->|No| Fail[❌ Show Chips<br/>or Fallback]
    end
    
    style Tech fill:#ff6b6b
    style Gen fill:#4ecdc4
    style Pass fill:#2ecc71
    style Fail fill:#e74c3c
```

---

*File: WEB_CHAT_FLOW.md*



