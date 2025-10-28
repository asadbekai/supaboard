# Sapienta Support Board

[![License](https://img.shields.io/badge/license-Commercial-blue.svg)](LICENSE)
[![Version](https://img.shields.io/badge/version-3.4.8-green.svg)](https://sb-dev.sapienta.ai/)
[![PHP](https://img.shields.io/badge/PHP-8.1+-777BB4.svg)](https://php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8.0+-4479A1.svg)](https://mysql.com/)

An AI-powered customer support platform that integrates WhatsApp Business, intelligent chatbots, and multi-channel messaging for seamless customer service automation.

## 🏗️ Project Architecture

```
sapienta-support-board/
├── 📁 script/                    # Core application files
│   ├── 📁 apps/                  # Integration modules
│   │   ├── 📁 whatsapp/         # WhatsApp Business API
│   │   ├── 📁 dialogflow/       # AI & Chatbot engine
│   │   ├── 📁 messenger/        # Facebook Messenger
│   │   └── 📁 telegram/         # Telegram integration
│   ├── 📁 include/              # Core PHP functions
│   ├── 📁 resources/            # Configuration files
│   └── 📁 uploads/              # File attachments
├── 📁 account/                   # Cloud management
├── 📁 docker/                    # Docker configuration
├── 📁 migrations/               # Database migrations
└── 📁 docs/                     # Documentation
```

### Technology Stack
- **Backend**: PHP 8.1+, MySQL 8.0+
- **Frontend**: JavaScript, HTML5, CSS3
- **Real-time**: Pusher WebSockets
- **AI Engine**: Sapienta AI, OpenAI GPT
- **Messaging**: WhatsApp Business API, Telegram, Messenger
- **Deployment**: Docker, Apache/Nginx

## 🚀 Installation Guide

### Prerequisites
- PHP 8.1 or higher
- MySQL 8.0 or higher
- Apache/Nginx web server
- SSL certificate (required for WhatsApp)
- Composer (for dependencies)

### Method 1: Docker Installation (Recommended)

1. **Access Repository**
   ```bash
   # Contact support for repository access
   # git clone https://your-private-repo-url/sapienta-support-board.git
   cd support-board
   ```

2. **Environment Setup**
   ```bash
   cp docker/environment.conf.example .env
   ```

3. **Configure Environment Variables**
   ```bash
   # Edit .env file with your credentials
   DB_NAME=sapienta_chat
   DB_USER=your_db_user
   DB_PASSWORD=your_secure_password
   APP_URL=https://sb-dev.sapienta.ai
   ```

4. **Start Services**
   ```bash
   docker-compose up -d --build
   ```

5. **Access Application**
   - Main App: https://sb-dev.sapienta.ai
   - Admin Panel: https://sb-dev.sapienta.ai/script/admin.php
   - phpMyAdmin: http://localhost:8081

### Method 2: Manual Installation

1. **Download & Extract**
   ```bash
   # Download from authorized source (requires license)
   wget https://releases.sapienta.ai/support-board-latest.zip
   # Or extract from provided installation package
   unzip support-board-latest.zip -d /var/www/html/
   ```

2. **Set Permissions**
   ```bash
   chmod -R 755 /var/www/html/support-board/
   chown -R www-data:www-data /var/www/html/support-board/
   ```

3. **Database Setup**
   ```sql
   CREATE DATABASE sapienta_chat CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'sb_user'@'localhost' IDENTIFIED BY 'secure_password';
   GRANT ALL PRIVILEGES ON sapienta_chat.* TO 'sb_user'@'localhost';
   FLUSH PRIVILEGES;
   ```

4. **Configuration**
   ```bash
   cp script/config.php.example script/config.php
   # Edit config.php with your database credentials
   ```

5. **Web Server Configuration**
   
   **Apache (.htaccess)**
   ```apache
   RewriteEngine On
   RewriteCond %{REQUEST_FILENAME} !-f
   RewriteCond %{REQUEST_FILENAME} !-d
   RewriteRule ^(.*)$ index.php [QSA,L]
   ```

   **Nginx**
   ```nginx
   server {
       listen 443 ssl;
       server_name sb-dev.sapienta.ai;
       root /var/www/html/support-board;
       index index.php;
       
       location / {
           try_files $uri $uri/ /index.php?$query_string;
       }
       
       location ~ \.php$ {
           fastcgi_pass unix:/var/run/php/php8.1-fpm.sock;
           fastcgi_index index.php;
           include fastcgi_params;
       }
   }
   ```

### Method 3: Cloud Deployment

Deploy to your preferred cloud platform:

**AWS/DigitalOcean/Linode**
```bash
# Use our deployment script
curl -sSL https://install.sapienta.ai/deploy.sh | bash
```

**Heroku**
```bash
# Requires private repository access
git clone https://your-private-repo-url/sapienta-support-board.git
cd support-board
heroku create your-app-name
git push heroku main
```

## 🔧 Initial Setup

### 1. First Login
- Navigate to `https://sb-dev.sapienta.ai/script/admin.php`
- **Default Credentials**: 
  - Email: `admin@localhost`
  - Password: `password`
- **⚠️ Change default password immediately**

### 2. System Requirements Check
1. Go to **Settings → Miscellaneous → System Requirements**
2. Click "Check Requirements"
3. Resolve any red warnings before proceeding

### 3. License Activation
1. Navigate to **Settings → Miscellaneous**
2. Enter your **Envato Purchase Code**
3. Enable **Automatic Updates**

## 🎯 Quick Configuration

After installation, configure these essential services in order:

## ⚙️ Essential Configurations

### 1. WhatsApp Business Integration

Navigate to **Settings → Apps → WhatsApp**

#### Cloud API Settings

```
┌─────────────────────────────────────────────────────────────┐
│                    WhatsApp Configuration                   │
├─────────────────────────────────────────────────────────────┤
│ Secret Key:        [Enter Meta Business Secret Key]        │
│ Configuration URL: [Get configuration URL] 📋             │
│                                                             │
│ Phone Numbers:                                              │
│ ├─ Label:           [Customer Support]                      │
│ ├─ Phone Number ID: [123456789012345]                      │
│ ├─ Business Acc ID: [Your WABA ID]                         │
│ └─ Token:           [Access Token from Meta]               │
└─────────────────────────────────────────────────────────────┘
```

**Step 1: Basic Setup**
- **Secret Key**: Enter your Meta Business secret key (from Meta Business Manager)
- **Configuration URL**: Click "Get configuration URL" button to generate webhook URL
- Copy the generated URL to your Meta Business Manager webhook settings

**Step 2: Phone Number Configuration**
- **Label**: Friendly name for your WhatsApp number (e.g., "Customer Support")
- **Phone Number ID**: From Meta Business Manager (format: `123456789012345`)
- **Business Account ID**: Your WhatsApp Business Account ID
- **Token**: Access token from Meta Business Manager
- **Department ID**: Optional - assign to specific support department
- **Tags**: Optional - for message categorization

**Step 3: Template Fallback (Optional)**
Configure fallback templates for when messages fail:
- **Template Name**: Name of your approved WhatsApp template
- **Template Languages**: Supported languages (e.g., `en, es, fr`)
- **Header/Body/Button Variables**: Template parameters

#### Verification Steps
1. Click "Get configuration URL" and copy the webhook URL
2. In Meta Business Manager, add webhook URL: `https://sb-dev.sapienta.ai/account/whatsapp.php`
3. Set webhook token to match your secret key
4. Test by sending a message to your WhatsApp Business number
5. Verify message appears in Support Board dashboard

---

### 2. Sapienta AI Configuration

Navigate to **Settings → Apps → Sapienta AI** (or **Settings → AI & Chatbots**)

#### Sapienta AI Settings


**API Configuration**
- **External Endpoint URL**: `https://sb-dev.sapienta.ai/api/ai` (or your custom endpoint)
- **API Key**: Your Sapienta AI API key (obtain from [Sapienta AI Dashboard](https://sb-dev.sapienta.ai/account/))


**Chatbot Behavior**
- **Chatbot Mode**: 
  - `All questions` - Handles any customer query (recommended)
  - `Only questions related to your sources` - Knowledge base only
  - `Only general questions` - General support queries
  - `Assistant` - Advanced assistant mode

- **Model Selection**:
  - `Big` - Most capable, higher cost (recommended for production)
  - `Small (Default)` - Balanced performance and cost
  - `Micro` - Fastest, lowest cost

**Advanced Settings**
- **Fallback Message**: Message when AI can't help (e.g., "Let me connect you with a human agent")
- **Prompt**: Custom instructions for AI behavior
- **Training Data Language**: Match your customer base language

**Feature Toggles**
- ✅ **Chatbot**: Enable AI responses
- ✅ **Speech Recognition**: Process voice messages
- ✅ **Image Recognition**: Analyze images sent by customers

#### Testing Sapienta AI
1. Enable "Chatbot" checkbox
2. Set mode to "All questions"
3. Add a fallback message
4. Test by sending a message through your chat widget
5. Verify AI responds appropriately

---

### 3. AI Assistant Configuration

Navigate to **Settings → Apps → Sapienta AI → AI Assistant**

#### Secondary AI Setup


**Basic Configuration**
- **API Key**: Secondary AI provider key (optional)
- **Project Name**: Your assistant project identifier
- **Fallback Message**: When assistant is unavailable
- ✅ **Chatbot**: Enable secondary assistant

**When to Use AI Assistant**
- Specialized industry knowledge
- Complex technical support
- Multilingual support
- Custom trained models

---

## 🔧 Additional Essential Settings

### Real-time Messaging (Pusher)
Navigate to **Settings → Miscellaneous → Pusher**

Required for instant message delivery:
- **App ID**: Your Pusher app ID
- **App Key**: Your Pusher key  
- **App Secret**: Your Pusher secret
- **App Cluster**: Your region (e.g., `us2`, `eu`)
- ✅ **Active**: Enable real-time messaging

### Email Notifications
Navigate to **Settings → Notifications**

Configure SMTP for email alerts:
- **SMTP Host**: Your email server (e.g., `smtp.gmail.com`)
- **SMTP Port**: Usually `587` or `465`
- **Username/Password**: Your email credentials
- **Sender Email**: From address for notifications

---

## 🛡️ Security Best Practices

### API Key Management
- **Never share API keys** in public repositories
- **Use different keys** for development and production
- **Rotate keys regularly** (monthly recommended)
- **Monitor usage** to detect unauthorized access

### WhatsApp Security
- **Verify webhook URLs** use HTTPS
- **Keep secret keys secure** and rotate monthly
- **Monitor message delivery** in Meta Business Manager
- **Verify phone number ownership** before activation

### Access Control
- **Limit admin access** to essential personnel only
- **Use strong passwords** and enable 2FA when available
- **Regular audit** of user permissions
- **Log configuration changes** for compliance

---

## 🔍 Troubleshooting

### WhatsApp Issues

| Problem | Symptoms | Solution |
|---------|----------|----------|
| **Messages not received** | WhatsApp messages don't appear in dashboard | 1. Check webhook URL is accessible<br>2. Verify secret key matches<br>3. Check Meta Business Manager logs |
| **Can't send messages** | Outbound messages fail | 1. Verify phone number is approved<br>2. Check access token validity<br>3. Ensure business verification complete |
| **Template messages failing** | Template notifications rejected | 1. Verify template is approved<br>2. Check variable formatting<br>3. Ensure language matches user locale |

### AI Configuration Issues

| Problem | Symptoms | Solution |
|---------|----------|----------|
| **AI not responding** | Bot appears offline or doesn't reply | 1. Check API key is valid<br>2. Verify endpoint URL is accessible<br>3. Ensure "Chatbot" is enabled |
| **Poor response quality** | AI gives irrelevant answers | 1. Adjust chatbot mode setting<br>2. Improve custom prompt<br>3. Set appropriate training language |
| **High costs** | Unexpected API charges | 1. Switch to smaller model<br>2. Set usage limits<br>3. Monitor conversation volume |

### General Diagnostics

**Quick Health Check**
1. **Dashboard Access**: Can you log into admin panel?
2. **Real-time Status**: Are messages appearing instantly?
3. **AI Status**: Send test message - does AI respond?
4. **WhatsApp Status**: Send WhatsApp message - appears in dashboard?
5. **Email Alerts**: Are notifications being sent?

**Log Analysis**
- Navigate to **Settings → Miscellaneous → Logs**
- Look for error messages related to your integrations
- Check timestamps to correlate with issues
- Contact support with specific error codes

---

## 📞 Support & Resources

### Getting Help
- **Live Demo**: [https://sb-dev.sapienta.ai](https://sb-dev.sapienta.ai)
- **Private Documentation**: Contact support for access
- **WhatsApp Setup**: [Meta Business Help Center](https://business.facebook.com/help)
- **Technical Support**: dev@sapienta.ai
- **Commercial Inquiries**: sales@sapienta.ai

### Configuration Backup
- **Export Settings**: Settings → Miscellaneous → Export Settings
- **Regular Backups**: Monthly configuration exports recommended
- **Version Control**: Document major configuration changes
- **Disaster Recovery**: Keep backup of API keys and credentials

---

## ✅ Configuration Checklist

### Pre-Launch Verification
- [ ] WhatsApp webhook URL configured and tested
- [ ] Sapienta AI responding to test queries
- [ ] Real-time messaging working (Pusher configured)
- [ ] Email notifications sending properly
- [ ] Admin access secured with strong credentials
- [ ] API keys valid and properly configured
- [ ] Fallback messages configured for AI failures
- [ ] Human escalation working when AI can't help

### Post-Launch Monitoring
- [ ] Monitor WhatsApp message delivery rates
- [ ] Track AI response quality and user satisfaction
- [ ] Review API usage and costs regularly
- [ ] Check system logs for errors weekly
- [ ] Verify backup systems are working
- [ ] Update API keys before expiration

---

## 🔄 Updates & Maintenance

### Automatic Updates
- Enable in **Settings → Miscellaneous → Automatic Updates**
- Requires valid Envato Purchase Code
- Updates applied during low-traffic periods

### Manual Updates
```bash
# Backup current installation
cp -r /var/www/html/support-board /var/backups/sb-backup-$(date +%Y%m%d)

# Download latest version
wget https://releases.sapienta.ai/support-board-latest.zip
unzip support-board-latest.zip -d /tmp/

# Apply update (preserves config and data)
rsync -av --exclude='script/config.php' --exclude='script/uploads/' /tmp/support-board/ /var/www/html/support-board/
```

### Database Migrations
```bash
# Run pending migrations
php script/migrations/migrate.php

# Check migration status
php script/migrations/status.php
```


## 📄 License

This is a **private commercial project** with restricted access. 

- **Commercial License**: Proprietary software
- **Access**: By invitation/purchase only
- **Distribution**: Not permitted without authorization
- **Usage**: Licensed customers only

For licensing inquiries, contact: [licensing@sapienta.ai](mailto:licensing@sapienta.ai)

## 🌟 Features

- ✅ **Multi-Channel Support**: WhatsApp, Telegram, Messenger, Email
- ✅ **AI-Powered Chatbots**: Sapienta AI integration with GPT models
- ✅ **Real-time Messaging**: Instant message delivery with Pusher
- ✅ **Smart Routing**: Automatic conversation assignment
- ✅ **Rich Media Support**: Images, documents, voice messages
- ✅ **Analytics Dashboard**: Comprehensive reporting and insights
- ✅ **Multi-language Support**: 40+ languages supported
- ✅ **Mobile Responsive**: Works on all devices
- ✅ **API Integration**: RESTful API for custom integrations
- ✅ **Cloud Ready**: Docker and cloud deployment support

---

**🎯 Quick Start Summary**: Install → Configure WhatsApp (webhook + secret key) → Set up Sapienta AI (endpoint + API key) → Enable Pusher (real-time messaging) → Test everything works → Go live!

**🔗 Live Demo**: [https://sb-dev.sapienta.ai](https://sb-dev.sapienta.ai)

For immediate assistance, check the built-in help system in your dashboard or contact technical support at dev@sapienta.ai.
