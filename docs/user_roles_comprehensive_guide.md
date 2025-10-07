# Support Board: A Comprehensive Guide to User Roles & Authentication

This document provides a detailed overview of the user roles, permissions, and authentication systems within Support Board. It is intended for administrators and developers who need to understand and manage user access and system security.

---

## 1. Role System Architecture

The role system is built on a flexible architecture that combines database-level role definitions with a robust backend access control layer.

### 1.1. Database Schema

User information, including their role, is stored in the `sb_users` table. The key column for access control is `user_type`.

```sql
-- From docker/sb_cloud_complete.sql
CREATE TABLE IF NOT EXISTS `sb_users` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `first_name` VARCHAR(100) NOT NULL,
  `last_name` VARCHAR(100) NOT NULL,
  `password` VARCHAR(100),
  `email` VARCHAR(191) UNIQUE,
  `profile_image` VARCHAR(191),
  `user_type` VARCHAR(10) NOT NULL, -- Defines the user's role
  `creation_time` DATETIME NOT NULL,
  `token` VARCHAR(50) NOT NULL UNIQUE,
  `last_activity` DATETIME,
  `typing` INT DEFAULT -1,
  `department` TINYINT,
  PRIMARY KEY (id)
);
```

### 1.2. Authentication Endpoints & Login Flow

The system provides multiple frontend endpoints for authentication, each serving a different level of access.

| **Access Level** | **URL Endpoint** | **Purpose** | **Authentication Details** |
|---|---|---|---|
| **Super Admin** | `domain/account/super.php` | (Cloud Only) Manages the entire SaaS platform and all customer instances. | Uses `SUPER_EMAIL` and `SUPER_PASSWORD` constants defined in the environment. |
| **Account/Admin** | `domain/account/` | (Cloud & Self-Hosted) Manages a single Support Board instance, including billing and high-level settings. | Authenticates against the `users` (cloud) or `sb_users` (local) tables. |
| **Regular Admin/Agent** | `domain/script/admin.php` | The standard operational dashboard for support agents and administrators. | Authenticates against the `sb_users` table. |

The core login logic, especially for cloud instances, merges data from both the cloud `users` table and the instance-specific `sb_users` table, as seen in `account/functions.php`:

```php
// From account/functions.php
function account_login($email, $password = false, $token = false) {
    // ...
    $cloud_user = db_get('SELECT ... FROM users WHERE email = "' . $email . '" ...');
    if (!$cloud_user) {
        $agent = db_get('SELECT ... FROM users A, agents B WHERE B.email = "' . $email . '" ...');
        if ($agent) {
            // ... loads instance-specific config and user details ...
            $cloud_user = sb_db_get('SELECT * FROM sb_users WHERE email = "' . $email . '"');
        }
    }
    // ...
}
```

### 1.3. Access Control Hierarchy

Permissions are enforced at the API level through a security matrix defined in `script/include/ajax.php`. This array maps specific functions (API endpoints) to the roles that are authorized to execute them.

```php
// From script/include/ajax.php
$security = [
    'admin' => ['open-ai-save-conversation-embeddings', 'import-users', ...],
    'agent' => ['shopify-get-product-link', 'update-conversation-extra', ...],
    'user' => ['shopify-cart-sync', 'open-ai-send-fallback-message', ...]
];
```

Any attempt to call a function not whitelisted for the user's role will be blocked.

---

## 2. Comprehensive Role Definitions

Here is a detailed breakdown of each role, its purpose, and its capabilities.

| Role Type | Database Value | Access Level | Admin Panel Access | Primary Use Cases | Creation Method | Special Features |
|---|---|---|---|---|---|---|
| **Super Admin** | N/A (Cloud only) | Global | ✅ All instances | Cloud platform management, Multi-tenant oversight | Cloud system only | Manages multiple SB instances |
| **Account Owner** | N/A (Cloud only) | Instance Owner | ✅ Full access | Cloud customer, Instance billing management | Cloud registration | Billing, subscription management |
| **Admin** | `'admin'` | Full System | ✅ Complete access | System configuration, User management, App setup | Manual creation by other admins | All permissions, Cannot be restricted |
| **Supervisor** | `'admin'` (with config) | Configurable | ✅ Limited access | Team oversight, Report access, Agent management | Admin designation + configuration | Granular permission control |
| **Agent** | `'agent'` | Conversation + Limited | ✅ Conversation focus | Customer support, Ticket handling, Chat management | Manual creation by admins | Configurable privileges |
| **User** | `'user'` | Chat participation | ❌ No access | Chat with support, Submit tickets, Receive help | Registration forms, Manual creation | Profile management only |
| **Lead** | `'lead'` | Chat participation | ❌ No access | Social media interactions, Pre-sales support | Social integrations, Manual creation | Lead tracking, Conversion focus |
| **Bot** | `'bot'` | System automated | ❌ No login | AI responses, Automated messages, System notifications | System generated | Special message handling |

### Role Hierarchy (Highest to Lowest Access):
1. **Super Admin**
2. **Account Owner**
3. **Admin**
4. **Supervisor**
5. **Agent**
6. **User/Lead**
7. **Bot**

---

## 3. User & Role Management

### 3.1. Registration and Creation

| Role Type | Registration Location | Access Required | URL Path | Interface Details |
|---|---|---|---|---|
| **Admin** | Admin Panel → Users Area | Admin access only | `domain/script/admin.php` | Click "Add new user", select "Admin" from dropdown |
| **Agent** | Admin Panel → Users Area | Admin access only | `domain/script/admin.php` | Click "Add new user", select "Agent" from dropdown |
| **Supervisor** | Settings → Admin → Supervisors | Admin access only | `domain/script/admin.php` → Settings | Configure existing Admin IDs as supervisors |
| **User/Lead** | Multiple locations | Various | Multiple | Registration forms, social media, manual creation |

**JavaScript Handler for User Creation:** `script/js/admin.js` (lines 7241-7254)

### 3.2. Admin vs. Agent Privilege Comparison

Admins have full control, while Agent permissions are intentionally limited but can be expanded by an Admin.

| Privilege Category | Admin | Agent | Configurable for Agents? | Setting Location |
|---|---|---|---|---|
| **Users Area Access** | ✅ Always | ❌ Default | ✅ Yes | `Settings > Admin > Agent privileges` |
| **Settings Access** | ✅ Full Access | ❌ No Access | ❌ No | N/A |
| **Reports Access** | ✅ Always | ❌ No Access | ❌ No | N/A |
| **Articles Management** | ✅ Always | ❌ Default | ✅ Yes | `Settings > Admin > Agent privileges` |
| **Edit Users** | ✅ Always | ❌ Default | ✅ Yes | `Settings > Admin > Agent privileges` |
| **Delete Conversations**| ✅ Always | ❌ Default | ✅ Yes | `Settings > Admin > Agent privileges` |
| **AI/Chatbot Settings**| ✅ Always | ❌ No Access | ❌ No | N/A |
| **App Management** | ✅ Always | ❌ No Access | ❌ No | N/A |

### 3.3. Technical Implementation Details

- **Core Permission Check Function**: `sb_is_agent()` in `script/include/functions_users.php` is used throughout the backend to verify if a user is an admin or agent.
- **Frontend UI Control**: Logic in `script/include/components.php` (e.g., line 510) dynamically shows or hides parts of the admin interface based on the active user's role and configured privileges.

This granular system ensures that each user type has access to only the features and data necessary for their role, providing a secure and efficient operational environment.