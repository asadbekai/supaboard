<?php

/*
 * ==========================================================
 * SECURITY_DASHBOARD.PHP
 * ==========================================================
 *
 * Security monitoring dashboard for cloud admin panel
 * © 2017-2025 board.support. All rights reserved.
 *
 */

global $cloud_settings;
require_once('functions.php');
sb_cloud_load();
$account = account();

if (!$account) {
    header('Location: index.php');
    die();
}

// Check if user is admin
if (!super_admin()) {
    die('Unauthorized access');
}

$cloud_settings = super_get_settings();
$rtl = defined('SB_CLOUD_DEFAULT_RTL') || sb_is_rtl();

// Load security middleware
require_once(SB_PATH . '/include/security_middleware.php');
sb_security_init();
require_once(SB_PATH . '/include/security_maintenance.php');

// Get security stats
$stats_24h = sb_security_get_stats(24);
$stats_7d = sb_security_get_stats(168); // 7 days

// Create direct API endpoint for this dashboard page
if (isset($_POST['dashboard_action'])) {
    header('Content-Type: application/json');
    
    $action = $_POST['dashboard_action'];
    $response = ['error' => 'Unknown action'];
    
    switch ($action) {
        case 'get-logs':
            $filters = [
                'severity' => $_POST['severity'] ?? '',
                'type' => $_POST['type'] ?? '',
                'ip' => $_POST['ip'] ?? '',
                'user_id' => $_POST['user_id'] ?? '',
                'hours' => $_POST['hours'] ?? 24
            ];
            $response = sb_security_get_violations($_POST['limit'] ?? 100, $_POST['offset'] ?? 0, array_filter($filters));
            break;
            
        case 'get-blacklist':
            $response = sb_security_blacklist_get($_POST['limit'] ?? 100, $_POST['offset'] ?? 0);
            break;
            
        case 'add-blacklist':
            $response = [
                'success' => sb_security_blacklist_add(
                    $_POST['type'],
                    $_POST['value'],
                    $_POST['reason'],
                    $_POST['expires_at'] ?? null
                ) !== false
            ];
            break;
            
        case 'remove-blacklist':
            $response = [
                'success' => sb_security_blacklist_remove($_POST['id']) !== false
            ];
            break;
            
        case 'save-settings':
            $settings = json_decode($_POST['settings'], true);
            if ($settings) {
                foreach ($settings as $key => $value) {
                    sb_db_query('UPDATE sb_settings SET value = "' . sb_db_escape($value) . '" WHERE name = "' . sb_db_escape($key) . '"');
                }
                $response = ['success' => true];
            }
            break;
    }
    
    echo json_encode($response);
    exit;
}

?>
<!DOCTYPE html>
<html lang="en-US">
<head>
    <meta charset="UTF-8" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1" />
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1.0, user-scalable=no" />
    <title>Security Dashboard - <?php echo SB_CLOUD_BRAND_NAME ?></title>
    
    <script src="../script/js/min/jquery.min.js"></script>
    <script>
        // Prevent main.js errors from breaking the dashboard
        window.addEventListener('error', function(e) {
            if (e.message && e.message.includes('lastIndexOf')) {
                e.preventDefault();
                console.warn('Suppressed Support Board main.js error (not critical for security dashboard)');
                return true;
            }
        });
        
        // Provide default values that main.js might expect
        window.SB_URL = window.SB_URL || '<?php echo CLOUD_URL ?>';
        window.SB_AJAX_URL = window.SB_AJAX_URL || '../script/include/ajax.php';
    </script>
    <script src="../script/js/<?php echo sb_is_debug() ? 'main' : 'min/main.min' ?>.js?v=<?php echo SB_VERSION ?>"></script>
    
    <link rel="stylesheet" href="../script/css/admin.css?v=<?php echo SB_VERSION ?>" type="text/css" media="all" />
    <link rel="stylesheet" href="css/skin.min.css?v=<?php echo SB_VERSION ?>" type="text/css" media="all" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    
    <?php if ($rtl) { ?>
        <link rel="stylesheet" href="../script/css/rtl-admin.css?v=<?php echo SB_VERSION ?>" />
    <?php } ?>
    
    <link rel="shortcut icon" href="<?php echo SB_CLOUD_BRAND_ICON ?>" />
    
    <style>
        :root {
            --primary-color: #667eea;
            --primary-dark: #5568d3;
            --success-color: #10b981;
            --warning-color: #f59e0b;
            --danger-color: #ef4444;
            --info-color: #3b82f6;
            --bg-primary: #f9fafb;
            --bg-secondary: #ffffff;
            --text-primary: #1f2937;
            --text-secondary: #6b7280;
            --border-color: #e5e7eb;
            --shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        
        * {
            box-sizing: border-box;
        }
        
        body {
            margin: 0;
            padding: 0;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            line-height: 1.6;
        }
        
        /* Header */
        .security-header {
            background: var(--bg-secondary);
            border-bottom: 1px solid var(--border-color);
            padding: 1.5rem 2rem;
            box-shadow: var(--shadow);
        }
        
        .security-header-content {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        .security-header-left {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--text-secondary);
            text-decoration: none;
            font-size: 0.875rem;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            transition: all 0.2s;
        }
        
        .back-link:hover {
            background: var(--bg-primary);
            color: var(--primary-color);
        }
        
        .security-header h1 {
            font-size: 1.875rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .security-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            background: #10b98120;
            color: var(--success-color);
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        
        .security-badge i {
            font-size: 0.625rem;
        }
        
        /* Container */
        .security-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
        }
        
        /* Tabs */
        .security-tabs {
            background: var(--bg-secondary);
            border-radius: 0.75rem;
            padding: 0.5rem;
            display: flex;
            gap: 0.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow);
            overflow-x: auto;
        }
        
        .security-tab {
            flex: 1;
            min-width: max-content;
            padding: 0.75rem 1.5rem;
            border: none;
            background: transparent;
            color: var(--text-secondary);
            font-size: 0.875rem;
            font-weight: 500;
            border-radius: 0.5rem;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }
        
        .security-tab:hover {
            background: var(--bg-primary);
            color: var(--text-primary);
        }
        
        .security-tab.active {
            background: var(--primary-color);
            color: white;
        }
        
        .security-tab i {
            font-size: 1rem;
        }
        
        /* Tab Content */
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
            animation: fadeIn 0.3s ease-in;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        /* Metrics Grid */
        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .metric-card {
            background: var(--bg-secondary);
            border-radius: 0.75rem;
            padding: 1.5rem;
            box-shadow: var(--shadow);
            border-left: 4px solid var(--primary-color);
            transition: all 0.2s;
        }
        
        .metric-card:hover {
            box-shadow: var(--shadow-md);
            transform: translateY(-2px);
        }
        
        .metric-card.success { border-left-color: var(--success-color); }
        .metric-card.warning { border-left-color: var(--warning-color); }
        .metric-card.danger { border-left-color: var(--danger-color); }
        .metric-card.info { border-left-color: var(--info-color); }
        
        .metric-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
        }
        
        .metric-label {
            font-size: 0.875rem;
            color: var(--text-secondary);
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        
        .metric-icon {
            width: 2.5rem;
            height: 2.5rem;
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
        }
        
        .metric-icon.success { background: #10b98120; color: var(--success-color); }
        .metric-icon.warning { background: #f59e0b20; color: var(--warning-color); }
        .metric-icon.danger { background: #ef444420; color: var(--danger-color); }
        .metric-icon.info { background: #3b82f620; color: var(--info-color); }
        
        .metric-value {
            font-size: 2.25rem;
            font-weight: 700;
            color: var(--text-primary);
            line-height: 1;
        }
        
        .metric-change {
            font-size: 0.75rem;
            margin-top: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }
        
        .metric-change.positive { color: var(--success-color); }
        .metric-change.negative { color: var(--danger-color); }
        
        /* Data Table */
        .data-card {
            background: var(--bg-secondary);
            border-radius: 0.75rem;
            box-shadow: var(--shadow);
            overflow: hidden;
        }
        
        .data-card-header {
            padding: 1.5rem;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        .data-card-title {
            font-size: 1.125rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .data-card-actions {
            display: flex;
            gap: 0.5rem;
        }
        
        .btn {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 0.5rem;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .btn-primary {
            background: var(--primary-color);
            color: white;
        }
        
        .btn-primary:hover {
            background: var(--primary-dark);
        }
        
        .btn-secondary {
            background: var(--bg-primary);
            color: var(--text-primary);
        }
        
        .btn-secondary:hover {
            background: var(--border-color);
        }
        
        .btn-danger {
            background: var(--danger-color);
            color: white;
        }
        
        .btn-danger:hover {
            background: #dc2626;
        }
        
        .data-table-container {
            overflow-x: auto;
        }
        
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .data-table thead {
            background: var(--bg-primary);
        }
        
        .data-table th {
            padding: 1rem;
            text-align: left;
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            border-bottom: 1px solid var(--border-color);
        }
        
        .data-table td {
            padding: 1rem;
            border-bottom: 1px solid var(--border-color);
            font-size: 0.875rem;
        }
        
        .data-table tbody tr {
            transition: background 0.2s;
        }
        
        .data-table tbody tr:hover {
            background: var(--bg-primary);
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--text-secondary);
        }
        
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.3;
        }
        
        /* Badges */
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        
        .badge-low { background: #3b82f620; color: #3b82f6; }
        .badge-medium { background: #f59e0b20; color: #f59e0b; }
        .badge-high { background: #ef444420; color: #ef4444; }
        .badge-critical { background: #dc262620; color: #dc2626; }
        
        /* Filters */
        .filters {
            background: var(--bg-secondary);
            border-radius: 0.75rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: var(--shadow);
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            align-items: center;
        }
        
        .filter-group {
            flex: 1;
            min-width: 200px;
        }
        
        .filter-label {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 0.5rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        
        .filter-input,
        .filter-select {
            width: 100%;
            padding: 0.625rem 1rem;
            border: 1px solid var(--border-color);
            border-radius: 0.5rem;
            font-size: 0.875rem;
            transition: all 0.2s;
        }
        
        .filter-input:focus,
        .filter-select:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        /* Settings Form */
        .settings-grid {
            display: grid;
            gap: 2rem;
        }
        
        .setting-section {
            background: var(--bg-secondary);
            border-radius: 0.75rem;
            padding: 1.5rem;
            box-shadow: var(--shadow);
        }
        
        .setting-section-title {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .setting-item {
            margin-bottom: 1.5rem;
        }
        
        .setting-item:last-child {
            margin-bottom: 0;
        }
        
        .setting-label {
            font-size: 0.875rem;
            font-weight: 500;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .setting-description {
            font-size: 0.75rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }
        
        .setting-input {
            width: 100%;
            max-width: 400px;
            padding: 0.625rem 1rem;
            border: 1px solid var(--border-color);
            border-radius: 0.5rem;
            font-size: 0.875rem;
        }
        
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 48px;
            height: 24px;
        }
        
        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #cbd5e1;
            transition: 0.4s;
            border-radius: 24px;
        }
        
        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: 0.4s;
            border-radius: 50%;
        }
        
        input:checked + .toggle-slider {
            background-color: var(--primary-color);
        }
        
        input:checked + .toggle-slider:before {
            transform: translateX(24px);
        }
        
        /* Loading State */
        .loading {
            text-align: center;
            padding: 2rem;
            color: var(--text-secondary);
        }
        
        .loading i {
            font-size: 2rem;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Toast Notification */
        .toast {
            position: fixed;
            bottom: 2rem;
            right: 2rem;
            background: var(--bg-secondary);
            padding: 1rem 1.5rem;
            border-radius: 0.5rem;
            box-shadow: var(--shadow-lg);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            z-index: 1000;
            animation: slideUp 0.3s ease-out;
        }
        
        @keyframes slideUp {
            from {
                transform: translateY(100%);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        .toast.success { border-left: 4px solid var(--success-color); }
        .toast.error { border-left: 4px solid var(--danger-color); }
        .toast.info { border-left: 4px solid var(--info-color); }
        
        /* Responsive */
        @media (max-width: 768px) {
            .security-container {
                padding: 1rem;
            }
            
            .security-header-content {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }
            
            .metrics-grid {
                grid-template-columns: 1fr;
            }
            
            .filters {
                flex-direction: column;
            }
            
            .filter-group {
                width: 100%;
            }
            
            .security-tabs {
                flex-direction: column;
            }
            
            .security-tab {
                width: 100%;
            }
        }
    </style>
</head>
<body>

<!-- Header -->
<div class="security-header">
    <div class="security-header-content">
        <div class="security-header-left">
            <a href="index.php" class="back-link">
                <i class="fas fa-arrow-left"></i>
                Back to Dashboard
            </a>
        </div>
        <h1>
            <i class="fas fa-shield-halved"></i>
            Security Monitor
            <span class="security-badge">
                <i class="fas fa-circle"></i>
                Active
            </span>
        </h1>
    </div>
</div>

<!-- Main Container -->
<div class="security-container">
    
    <!-- Tabs -->
    <div class="security-tabs">
        <button class="security-tab active" onclick="switchTab('overview')">
            <i class="fas fa-chart-line"></i>
            Overview
        </button>
        <button class="security-tab" onclick="switchTab('violations')">
            <i class="fas fa-exclamation-triangle"></i>
            Violations
        </button>
        <button class="security-tab" onclick="switchTab('blacklist')">
            <i class="fas fa-ban"></i>
            Blacklist
        </button>
        <button class="security-tab" onclick="switchTab('settings')">
            <i class="fas fa-cog"></i>
            Settings
        </button>
    </div>
    
    <!-- Overview Tab -->
    <div id="tab-overview" class="tab-content active">
        <div class="metrics-grid">
            <div class="metric-card">
                <div class="metric-card-header">
                    <span class="metric-label">Total Violations</span>
                    <div class="metric-icon info">
                        <i class="fas fa-exclamation-circle"></i>
                    </div>
                </div>
                <div class="metric-value"><?php echo $stats_24h['total_violations'] ?></div>
                <div class="metric-change">
                    <i class="fas fa-clock"></i>
                    Last 24 hours
                </div>
            </div>
            
            <div class="metric-card warning">
                <div class="metric-card-header">
                    <span class="metric-label">Rate Limited</span>
                    <div class="metric-icon warning">
                        <i class="fas fa-tachometer-alt"></i>
                    </div>
                </div>
                <div class="metric-value"><?php echo $stats_24h['rate_limited'] ?></div>
                <div class="metric-change">
                    <i class="fas fa-hourglass-half"></i>
                    Currently blocked
                </div>
            </div>
            
            <div class="metric-card danger">
                <div class="metric-card-header">
                    <span class="metric-label">Blacklisted</span>
                    <div class="metric-icon danger">
                        <i class="fas fa-user-slash"></i>
                    </div>
                </div>
                <div class="metric-value"><?php echo $stats_24h['blacklisted'] ?></div>
                <div class="metric-change">
                    <i class="fas fa-shield-alt"></i>
                    Active bans
                </div>
            </div>
            
            <div class="metric-card success">
                <div class="metric-card-header">
                    <span class="metric-label">CAPTCHA Challenges</span>
                    <div class="metric-icon success">
                        <i class="fas fa-robot"></i>
                    </div>
                </div>
                <div class="metric-value"><?php echo $stats_24h['active_captcha'] ?></div>
                <div class="metric-change">
                    <i class="fas fa-check-circle"></i>
                    Active verifications
                </div>
            </div>
        </div>
        
        <div class="data-card">
            <div class="data-card-header">
                <h3 class="data-card-title">
                    <i class="fas fa-list"></i>
                    Recent Violations
                </h3>
                <div class="data-card-actions">
                    <button class="btn btn-secondary" onclick="loadRecentViolations()">
                        <i class="fas fa-sync-alt"></i>
                        Refresh
                    </button>
                </div>
            </div>
            <div class="data-table-container">
                <table class="data-table" id="recent-violations-table">
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>IP Address</th>
                            <th>Type</th>
                            <th>Severity</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td colspan="5" class="empty-state">
                                <div class="loading">
                                    <i class="fas fa-spinner"></i>
                                    <p>Loading violations...</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Violations Tab -->
    <div id="tab-violations" class="tab-content">
        <div class="filters">
            <div class="filter-group">
                <div class="filter-label">Severity</div>
                <select id="filter-severity" class="filter-select">
                    <option value="">All Severities</option>
                    <option value="low">Low</option>
                    <option value="medium">Medium</option>
                    <option value="high">High</option>
                    <option value="critical">Critical</option>
                </select>
            </div>
            
            <div class="filter-group">
                <div class="filter-label">Time Range</div>
                <select id="filter-hours" class="filter-select">
                    <option value="24">Last 24 Hours</option>
                    <option value="168">Last 7 Days</option>
                    <option value="720">Last 30 Days</option>
                </select>
            </div>
            
            <div class="filter-group">
                <div class="filter-label">IP Address</div>
                <input type="text" id="filter-ip" class="filter-input" placeholder="Filter by IP" />
            </div>
            
            <div class="filter-group" style="display: flex; gap: 0.5rem; align-items: flex-end;">
                <button class="btn btn-primary" onclick="filterViolations()">
                    <i class="fas fa-filter"></i>
                    Apply Filters
                </button>
                <button class="btn btn-secondary" onclick="exportViolations()">
                    <i class="fas fa-download"></i>
                    Export CSV
                </button>
            </div>
        </div>
        
        <div class="data-card">
            <div class="data-card-header">
                <h3 class="data-card-title">
                    <i class="fas fa-list-alt"></i>
                    Violation Logs
                </h3>
            </div>
            <div class="data-table-container">
                <table class="data-table" id="violations-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Timestamp</th>
                            <th>IP Address</th>
                            <th>User ID</th>
                            <th>Type</th>
                            <th>Severity</th>
                            <th>Details</th>
                            <th>Endpoint</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td colspan="8" class="empty-state">
                                <div class="loading">
                                    <i class="fas fa-spinner"></i>
                                    <p>Loading violations...</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Blacklist Tab -->
    <div id="tab-blacklist" class="tab-content">
        <div class="data-card">
            <div class="data-card-header">
                <h3 class="data-card-title">
                    <i class="fas fa-ban"></i>
                    Blacklist Management
                </h3>
                <div class="data-card-actions">
                    <button class="btn btn-primary" onclick="showAddBlacklistDialog()">
                        <i class="fas fa-plus"></i>
                        Add Entry
                    </button>
                    <button class="btn btn-secondary" onclick="loadBlacklist()">
                        <i class="fas fa-sync-alt"></i>
                        Refresh
                    </button>
                </div>
            </div>
            <div class="data-table-container">
                <table class="data-table" id="blacklist-table">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Value</th>
                            <th>Reason</th>
                            <th>Expires</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td colspan="6" class="empty-state">
                                <div class="loading">
                                    <i class="fas fa-spinner"></i>
                                    <p>Loading blacklist...</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Settings Tab -->
    <div id="tab-settings" class="tab-content">
        <div class="settings-grid">
            <div class="setting-section">
                <h3 class="setting-section-title">
                    <i class="fas fa-tachometer-alt"></i>
                    Rate Limiting
                </h3>
                <div class="setting-item">
                    <label class="setting-label">
                        <label class="toggle-switch">
                            <input type="checkbox" id="setting-rate-limit-enabled" checked />
                            <span class="toggle-slider"></span>
                        </label>
                        Enable Rate Limiting
                    </label>
                    <div class="setting-description">Limit the number of requests to prevent abuse</div>
                </div>
                <div class="setting-item">
                    <label class="setting-label">Messages per minute (per user)</label>
                    <input type="number" id="setting-rate-limit-messages" value="10" class="setting-input" />
                    <div class="setting-description">Maximum messages a logged-in user can send per minute</div>
                </div>
                <div class="setting-item">
                    <label class="setting-label">Messages per minute (per IP)</label>
                    <input type="number" id="setting-rate-limit-messages-ip" value="20" class="setting-input" />
                    <div class="setting-description">Maximum messages from one IP address per minute</div>
                </div>
            </div>
            
            <div class="setting-section">
                <h3 class="setting-section-title">
                    <i class="fas fa-shield-alt"></i>
                    WAF Protection
                </h3>
                <div class="setting-item">
                    <label class="setting-label">
                        <label class="toggle-switch">
                            <input type="checkbox" id="setting-waf-enabled" checked />
                            <span class="toggle-slider"></span>
                        </label>
                        Enable Web Application Firewall
                    </label>
                    <div class="setting-description">Block SQL injection, XSS, and other attacks</div>
                </div>
            </div>
            
            <div class="setting-section">
                <h3 class="setting-section-title">
                    <i class="fas fa-robot"></i>
                    CAPTCHA
                </h3>
                <div class="setting-item">
                    <label class="setting-label">
                        <label class="toggle-switch">
                            <input type="checkbox" id="setting-captcha-enabled" checked />
                            <span class="toggle-slider"></span>
                        </label>
                        Enable CAPTCHA Challenges
                    </label>
                    <div class="setting-description">Require CAPTCHA after suspicious activity</div>
                </div>
                <div class="setting-item">
                    <label class="setting-label">Trigger after violations</label>
                    <input type="number" id="setting-captcha-threshold" value="3" class="setting-input" />
                    <div class="setting-description">Number of violations before requiring CAPTCHA</div>
                </div>
                <div class="setting-item">
                    <label class="setting-label">reCAPTCHA Site Key</label>
                    <input type="text" id="setting-captcha-site-key" placeholder="6LdyC2cqAAAAAJX..." class="setting-input" style="max-width: 600px;" />
                    <div class="setting-description">Get from <a href="https://www.google.com/recaptcha/admin" target="_blank">Google reCAPTCHA</a></div>
                </div>
                <div class="setting-item">
                    <label class="setting-label">reCAPTCHA Secret Key</label>
                    <input type="password" id="setting-captcha-secret-key" placeholder="6LdyC2cqAAAAAFGL..." class="setting-input" style="max-width: 600px;" />
                    <div class="setting-description">Private key - keep this secure</div>
                </div>
            </div>
            
            <div class="setting-section">
                <h3 class="setting-section-title">
                    <i class="fas fa-user-slash"></i>
                    Auto-Blacklist
                </h3>
                <div class="setting-item">
                    <label class="setting-label">
                        <label class="toggle-switch">
                            <input type="checkbox" id="setting-blacklist-auto" checked />
                            <span class="toggle-slider"></span>
                        </label>
                        Enable Auto-Blacklist
                    </label>
                    <div class="setting-description">Automatically ban repeat offenders</div>
                </div>
                <div class="setting-item">
                    <label class="setting-label">Ban after violations (24h)</label>
                    <input type="number" id="setting-blacklist-threshold" value="10" class="setting-input" />
                    <div class="setting-description">Number of violations in 24 hours before auto-ban</div>
                </div>
            </div>
            
            <div class="setting-section">
                <h3 class="setting-section-title">
                    <i class="fas fa-database"></i>
                    Log Retention
                </h3>
                <div class="setting-item">
                    <label class="setting-label">Keep logs for (days)</label>
                    <input type="number" id="setting-log-retention-days" value="30" class="setting-input" />
                    <div class="setting-description">Logs older than this will be automatically deleted</div>
                </div>
            </div>
            
            <div style="margin-top: 2rem;">
                <button onclick="saveSecuritySettings()" class="btn btn-primary" style="padding: 0.75rem 2rem;">
                    <i class="fas fa-save"></i>
                    Save All Settings
                </button>
                <span id="settings-save-status" style="margin-left: 1rem; color: var(--success-color);"></span>
            </div>
        </div>
    </div>
    
</div>

<script>
// Use the same page as API endpoint
var DASHBOARD_API = window.location.pathname;

// Helper function for dashboard API requests
function securityAjax(action, params) {
    params = params || {};
    params.dashboard_action = action;
    
    return fetch(DASHBOARD_API, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams(params).toString()
    })
    .then(response => response.json())
    .then(data => {
        console.log('API Response (' + action + '):', data);
        return data;
    })
    .catch(error => {
        console.error('API Error:', error);
        throw error;
    });
}

// Switch tabs
function switchTab(tab) {
    document.querySelectorAll('.security-tab').forEach(btn => btn.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
    
    event.target.classList.add('active');
    document.getElementById('tab-' + tab).classList.add('active');
    
    // Load data when switching tabs
    if (tab === 'violations') {
        loadViolations();
    } else if (tab === 'blacklist') {
        loadBlacklist();
    } else if (tab === 'overview') {
        loadRecentViolations();
    } else if (tab === 'settings') {
        loadSettings();
    }
}

// Show toast notification
function showToast(message, type = 'success') {
    var toast = document.createElement('div');
    toast.className = 'toast ' + type;
    toast.innerHTML = '<i class="fas fa-' + (type === 'success' ? 'check-circle' : 'exclamation-circle') + '"></i><span>' + message + '</span>';
    document.body.appendChild(toast);
    
    setTimeout(function() {
        toast.remove();
    }, 3000);
}

// Load recent violations for overview
function loadRecentViolations() {
    securityAjax('get-logs', {
        limit: 10,
        hours: 24
    })
    .then(data => {
        var tbody = document.querySelector('#recent-violations-table tbody');
        
        // Handle various response formats
        if (data && data.error) {
            console.error('API Error:', data.error);
            tbody.innerHTML = '<tr><td colspan="5"><div class="empty-state"><i class="fas fa-exclamation-circle"></i><p>Error: ' + data.error + '</p></div></td></tr>';
            return;
        }
        
        // Check if data is array
        if (!Array.isArray(data) || data.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5"><div class="empty-state"><i class="fas fa-check-circle"></i><p>No violations in the last 24 hours</p></div></td></tr>';
            return;
        }
        
        var html = '';
        data.forEach(function(log) {
            if (!log) return; // Skip undefined entries
            
            html += '<tr>';
            html += '<td>' + (log.timestamp || '-') + '</td>';
            html += '<td><code>' + (log.ip_address || '-') + '</code></td>';
            html += '<td>' + (log.violation_type ? log.violation_type.replace(/_/g, ' ') : '-') + '</td>';
            html += '<td><span class="badge badge-' + (log.severity || 'low') + '">' + (log.severity ? log.severity.toUpperCase() : 'N/A') + '</span></td>';
            html += '<td>' + (log.details || '-') + '</td>';
            html += '</tr>';
        });
        tbody.innerHTML = html;
    })
    .catch(error => {
        console.error('Error loading violations:', error);
        var tbody = document.querySelector('#recent-violations-table tbody');
        tbody.innerHTML = '<tr><td colspan="5"><div class="empty-state"><i class="fas fa-exclamation-circle"></i><p>Failed to load data</p></div></td></tr>';
        showToast('Failed to load violations', 'error');
    });
}

// Load all violations with filters
function loadViolations() {
    securityAjax('get-logs', {
        limit: 100,
        hours: document.getElementById('filter-hours')?.value || 24,
        severity: document.getElementById('filter-severity')?.value || '',
        ip: document.getElementById('filter-ip')?.value || ''
    })
    .then(data => {
        var tbody = document.querySelector('#violations-table tbody');
        
        if (data && data.error) {
            tbody.innerHTML = '<tr><td colspan="8"><div class="empty-state"><i class="fas fa-exclamation-circle"></i><p>Error: ' + data.error + '</p></div></td></tr>';
            return;
        }
        
        if (!Array.isArray(data) || data.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8"><div class="empty-state"><i class="fas fa-info-circle"></i><p>No violations found</p></div></td></tr>';
            return;
        }
        
        var html = '';
        data.forEach(function(log) {
            if (!log) return;
            
            html += '<tr>';
            html += '<td>' + (log.id || '-') + '</td>';
            html += '<td>' + (log.timestamp || '-') + '</td>';
            html += '<td><code>' + (log.ip_address || '-') + '</code></td>';
            html += '<td>' + (log.user_id || '-') + '</td>';
            html += '<td>' + (log.violation_type ? log.violation_type.replace(/_/g, ' ') : '-') + '</td>';
            html += '<td><span class="badge badge-' + (log.severity || 'low') + '">' + (log.severity ? log.severity.toUpperCase() : 'N/A') + '</span></td>';
            html += '<td>' + (log.details || '-') + '</td>';
            html += '<td><code>' + (log.endpoint || '-') + '</code></td>';
            html += '</tr>';
        });
        tbody.innerHTML = html;
    })
    .catch(error => {
        console.error('Error:', error);
        var tbody = document.querySelector('#violations-table tbody');
        tbody.innerHTML = '<tr><td colspan="8"><div class="empty-state"><i class="fas fa-exclamation-circle"></i><p>Failed to load data</p></div></td></tr>';
    });
}

function filterViolations() {
    loadViolations();
    showToast('Filters applied');
}

// Load blacklist
function loadBlacklist() {
    securityAjax('get-blacklist', {
        limit: 100
    })
    .then(data => {
        var tbody = document.querySelector('#blacklist-table tbody');
        
        if (data && data.error) {
            tbody.innerHTML = '<tr><td colspan="6"><div class="empty-state"><i class="fas fa-exclamation-circle"></i><p>Error: ' + data.error + '</p></div></td></tr>';
            return;
        }
        
        if (!Array.isArray(data) || data.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6"><div class="empty-state"><i class="fas fa-check-circle"></i><p>No blacklisted entries</p></div></td></tr>';
            return;
        }
        
        var html = '';
        data.forEach(function(entry) {
            if (!entry) return;
            
            html += '<tr>';
            html += '<td><span class="badge badge-medium">' + (entry.type ? entry.type.toUpperCase() : 'N/A') + '</span></td>';
            html += '<td><code>' + (entry.value || '-') + '</code></td>';
            html += '<td>' + (entry.reason || '-') + '</td>';
            html += '<td>' + (entry.expires_at || '<span class="badge badge-high">Permanent</span>') + '</td>';
            html += '<td>' + (entry.created_at || '-') + '</td>';
            html += '<td><button onclick="removeFromBlacklist(' + (entry.id || 0) + ')" class="btn btn-danger btn-sm"><i class="fas fa-trash"></i></button></td>';
            html += '</tr>';
        });
        tbody.innerHTML = html;
    })
    .catch(error => {
        console.error('Error:', error);
        var tbody = document.querySelector('#blacklist-table tbody');
        tbody.innerHTML = '<tr><td colspan="6"><div class="empty-state"><i class="fas fa-exclamation-circle"></i><p>Failed to load data</p></div></td></tr>';
    });
}

function removeFromBlacklist(id) {
    if (!confirm('Remove this entry from blacklist?')) return;
    
    securityAjax('remove-blacklist', {
        id: id
    })
    .then(data => {
        if (data.success) {
            loadBlacklist();
            showToast('Entry removed from blacklist');
        } else {
            showToast('Failed to remove entry', 'error');
        }
    });
}

function showAddBlacklistDialog() {
    var type = prompt('Enter type (ip or user):');
    if (!type || (type !== 'ip' && type !== 'user')) {
        alert('Invalid type. Must be "ip" or "user"');
        return;
    }
    
    var value = prompt('Enter ' + type + ' to blacklist:');
    if (!value) return;
    
    var reason = prompt('Enter reason:');
    if (!reason) reason = 'Manually blacklisted';
    
    var duration = prompt('Ban duration in hours (leave empty for permanent):');
    var expires_at = '';
    if (duration) {
        var date = new Date();
        date.setHours(date.getHours() + parseInt(duration));
        expires_at = date.toISOString().slice(0, 19).replace('T', ' ');
    }
    
    securityAjax('add-blacklist', {
        type: type,
        value: value,
        reason: reason,
        expires_at: expires_at
    })
    .then(data => {
        if (data.success) {
            loadBlacklist();
            showToast('Entry added to blacklist');
        } else {
            showToast('Failed to add entry', 'error');
        }
    });
}

// Settings functions
function loadSettings() {
    // Settings would be loaded from the database
    // For now, placeholders are already in the form
}

function saveSecuritySettings() {
    var settings = {
        'security-rate-limit-enabled': document.getElementById('setting-rate-limit-enabled').checked,
        'security-rate-limit-messages-per-min': document.getElementById('setting-rate-limit-messages').value,
        'security-rate-limit-messages-per-min-ip': document.getElementById('setting-rate-limit-messages-ip').value,
        'security-waf-enabled': document.getElementById('setting-waf-enabled').checked,
        'security-captcha-enabled': document.getElementById('setting-captcha-enabled').checked,
        'security-captcha-threshold': document.getElementById('setting-captcha-threshold').value,
        'security-captcha-site-key': document.getElementById('setting-captcha-site-key').value,
        'security-captcha-secret-key': document.getElementById('setting-captcha-secret-key').value,
        'security-blacklist-auto': document.getElementById('setting-blacklist-auto').checked,
        'security-blacklist-threshold': document.getElementById('setting-blacklist-threshold').value,
        'security-log-retention-days': document.getElementById('setting-log-retention-days').value
    };
    
    // Save via AJAX
    securityAjax('save-settings', {
        settings: JSON.stringify(settings)
    })
    .then(data => {
        showToast('Settings saved successfully!');
    })
    .catch(error => {
        showToast('Failed to save settings', 'error');
    });
}

function exportViolations() {
    window.location.href = AJAX_URL + '?function=export-security-logs&hours=' + (document.getElementById('filter-hours')?.value || 24);
}

// Auto-refresh overview every 30 seconds
setInterval(function() {
    if (document.getElementById('tab-overview').classList.contains('active')) {
        loadRecentViolations();
    }
}, 30000);

// Initial load
loadRecentViolations();
</script>

</body>
</html>
