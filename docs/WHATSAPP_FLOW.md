# 📱 WhatsApp Flow

## Complete WhatsApp Message Flow

```mermaid
sequenceDiagram
    actor User
    participant WA as WhatsApp
    participant Webhook as whatsapp/post.php<br/>Webhook Handler
    participant Download as sb_download_file()
    participant MinIO as MinIO<br/>Object Storage
    participant DB as Database
    participant Cron as Cron Job<br/>(every 2s)
    participant Batch as Batching Engine<br/>functions_batch.php
    participant Whisper as Whisper API<br/>(Voice Transcription)
    participant Bot as Bot Trigger
    participant AI as Machinery/OpenAI
    
    Note over User,WA: User sends Image + Voice
    
    User->>WA: Sends IMAGE
    WA->>Webhook: Webhook call #1
    Webhook->>Download: Download from WhatsApp URL
    Download->>MinIO: Upload image
    MinIO-->>Download: ✅ Stored
    Download->>DB: Save message<br/>status='pending'
    
    Note over User,DB: 1.5 seconds later...
    
    User->>WA: Sends VOICE
    WA->>Webhook: Webhook call #2
    Webhook->>Download: Download .ogg file
    Download->>DB: Save message<br/>status='pending'
    
    Note over DB,Cron: Cron runs every 2s
    
    loop Every 2 seconds
        Cron->>DB: Check pending messages
        alt Messages < 5s old
            DB-->>Cron: Too recent, skip
        else Messages ≥ 5s old
            DB-->>Cron: Ready to process!
            Cron->>Batch: Process batch
        end
    end
    
    rect rgb(255, 240, 200)
        Note over Batch: Batching Logic
        Batch->>DB: Get all pending messages<br/>for conversation
        Batch->>Whisper: Transcribe voice<br/>(if present)
        Whisper-->>Batch: "What is this?"
        Batch->>Batch: Combine:<br/>text="What is this?"<br/>attachments=[image.jpg]
        Batch->>DB: Mark as 'processed'
    end
    
    rect rgb(220, 255, 220)
        Note over Batch,Bot: Race Prevention
        Batch->>DB: Check ai_processing_[conv_id]
        alt Flag exists & < 10s
            DB-->>Batch: AI already running
            Batch-->>Batch: Skip if duplicate
        else No flag or stale
            DB-->>Batch: Safe to proceed
            Batch->>DB: Set ai_processing_[conv_id]<br/>timestamp
        end
    end
    
    Batch->>Bot: Trigger bot with combined message
    Bot->>AI: "What is this?" + [image.jpg]
    
    Note over AI: Convert local URL to ngrok<br/>for external API access
    
    AI-->>Bot: "This is a QR code..."
    Bot->>DB: Clear ai_processing_[conv_id]
    Bot->>WA: Send response
    WA->>User: ✅ "This is a QR code..."
```

## Batching Engine Timing

```mermaid
gantt
    title WhatsApp Message Batching Timeline
    dateFormat X
    axisFormat %Ss
    
    section User Actions
    Send Image              :done, img, 0, 1s
    Send Voice              :done, voice, 1500, 2500
    
    section System Processing
    Image webhook           :active, wh1, 0, 500
    Image to MinIO          :active, minio, 500, 1000
    Save to DB (pending)    :active, db1, 1000, 1500
    
    Voice webhook           :active, wh2, 1500, 2000
    Save to DB (pending)    :active, db2, 2000, 2500
    
    section Cron Checks
    Cron #1 (2s)            :crit, c1, 2000, 2100
    Messages too recent     :crit, skip1, 2100, 2200
    
    Cron #2 (4s)            :crit, c2, 4000, 4100
    Messages too recent     :crit, skip2, 4100, 4200
    
    Cron #3 (6s)            :milestone, c3, 6000, 6100
    Messages ready!         :active, ready, 6100, 6200
    
    section Batch Processing
    Get messages from DB    :active, get, 6200, 6500
    Transcribe voice        :active, trans, 6500, 9500
    Combine messages        :active, combine, 9500, 10000
    Mark as processed       :active, mark, 10000, 10500
    
    section AI Processing
    Bot trigger             :active, bot, 10500, 11000
    Machinery API call      :active, mach, 11000, 17000
    Quality check           :active, qual, 17000, 17500
    Send to WhatsApp        :active, send, 17500, 18000
    
    section User Receives
    Response delivered      :milestone, done, 18000, 18000
```

**Total Time: ~18 seconds** (from first message to response)

## Race Condition Prevention

```mermaid
stateDiagram-v2
    [*] --> Idle: Conversation Ready
    
    Idle --> Checking: Batch 1 Arrives
    
    Checking --> SetFlag: No flag exists
    SetFlag --> Processing: ai_processing_X = timestamp
    Processing --> Responding: AI Call in Progress
    Responding --> ClearFlag: Response Ready
    ClearFlag --> Idle: Flag Deleted
    
    Checking --> Duplicate: Flag exists & < 10s old
    Duplicate --> CheckContent: Analyze new message
    
    CheckContent --> Allow: Has new attachments<br/>OR choice selection
    CheckContent --> Skip: Generic follow-up<br/>(e.g., "ok", "thanks")
    
    Allow --> Processing
    Skip --> [*]: Ignored
    
    Checking --> StaleCleanup: Flag exists & > 30s old
    StaleCleanup --> SetFlag: Delete stale flag
    
    note right of Processing
        Flag prevents duplicate
        AI calls from multiple
        batches processing same
        conversation
    end note
    
    note right of Skip
        Prevents "What is this?"
        being asked twice when
        image + voice arrive
        in separate batches
    end note
```

## WhatsApp Image Processing

```mermaid
graph TD
    subgraph "1. User Sends Image"
        UserSend[User sends image<br/>via WhatsApp]
    end
    
    subgraph "2. Download from WhatsApp"
        UserSend --> WHWebhook[WhatsApp Webhook]
        WHWebhook --> GetURL[Get media URL<br/>from WhatsApp API]
        GetURL --> Download[sb_download_file]
        Download --> LocalSave[Save to local:<br/>/uploads/DD-MM-YY/]
    end
    
    subgraph "3. Upload to MinIO"
        LocalSave --> DetectImg{Is image<br/>extension?}
        DetectImg -->|Yes| MinIOUpload[minio-upload.php]
        DetectImg -->|No| Skip[Skip upload]
        MinIOUpload --> MinIOStore[Store in MinIO:<br/>/images-test/uploads/<br/>YYYY/MM/DD/]
    end
    
    subgraph "4. AI Processing"
        MinIOStore --> BotTrigger[Bot receives message]
        BotTrigger --> URLConvert[Convert URL format]
        URLConvert --> ParseDate[Parse DD-MM-YY<br/>from local path]
        ParseDate --> BuildURL[Build ngrok URL:<br/>YYYY/MM/DD format]
        BuildURL --> SendAI[Send to Machinery AI:<br/>https://xxx.ngrok.io/...]
    end
    
    subgraph "5. Response"
        SendAI --> AIAnalyze[AI analyzes image]
        AIAnalyze --> Response[Return response<br/>to user]
    end
    
    style MinIOStore fill:#9b59b6
    style SendAI fill:#3498db
    style Response fill:#2ecc71
```

## Key Differences: Web Chat vs WhatsApp

```mermaid
graph TB
    subgraph WebChat["🌐 Web Chat Widget"]
        direction TB
        WC1[Direct AJAX<br/>to ajax.php]
        WC2[Immediate<br/>Processing]
        WC3[No Batching]
        WC4[Real-time<br/>Response]
        
        WC1 --> WC2 --> WC3 --> WC4
    end
    
    subgraph WhatsApp["📱 WhatsApp"]
        direction TB
        WA1[Webhook<br/>to post.php]
        WA2[Mark as<br/>Pending]
        WA3[5s Batching<br/>Window]
        WA4[Combine<br/>Messages]
        WA5[Process<br/>Together]
        
        WA1 --> WA2 --> WA3 --> WA4 --> WA5
    end
    
    WebChat --> Compare{Compare}
    WhatsApp --> Compare
    
    Compare --> Diff1[⚡ Web: Instant<br/>📱 WA: Delayed 5s]
    Compare --> Diff2[🔢 Web: One at a time<br/>📱 WA: Batched]
    Compare --> Diff3[🖼️ Web: Direct upload<br/>📱 WA: WhatsApp → MinIO]
    Compare --> Diff4[🎙️ Web: Direct<br/>📱 WA: Transcribed]
    Compare --> Diff5[🔄 Web: Rare duplicates<br/>📱 WA: Race prevention needed]
    
    style WebChat fill:#4a90e2
    style WhatsApp fill:#25d366
    style Diff1 fill:#ffeaa7
    style Diff2 fill:#ffeaa7
    style Diff3 fill:#ffeaa7
    style Diff4 fill:#ffeaa7
    style Diff5 fill:#ffeaa7
```

---

*File: WHATSAPP_FLOW.md*



