<?php

/*
 * ==========================================================
 * WHATSAPP BATCH PROCESSOR
 * ==========================================================
 *
 * Background processor for WhatsApp message batching.
 * This file is called via delayed HTTP request to ensure
 * single messages are processed even without follow-up messages.
 *
 */

// Security check - only allow internal/private network requests
$remote_ip = $_SERVER['REMOTE_ADDR'] ?? '';

// Function to check if IP is private/internal
function is_private_ip($ip) {
    // Localhost
    if (in_array($ip, ['127.0.0.1', '::1', 'localhost'])) {
        return true;
    }
    
    // Private networks: 10.x.x.x, 172.16-31.x.x, 192.168.x.x
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return true;
    }
    
    return false;
}

// Allow: localhost, private IPs, same server, or same domain referer
$is_allowed = is_private_ip($remote_ip) || $remote_ip === ($_SERVER['SERVER_ADDR'] ?? '');

if (!$is_allowed) {
    // Last check: same domain referer
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (strpos($referer, $host) === false) {
        error_log("📦 [WA BATCH PROCESSOR] Blocked request from: $remote_ip");
        http_response_code(403);
        exit('Access denied');
    }
}

// Load Support Board
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/../../include/functions.php');
require_once(__DIR__ . '/functions_batch.php');

error_log("📦 [WA BATCH PROCESSOR] Background processor triggered");

// Process all expired batches
sb_whatsapp_batch_process_expired();

error_log("📦 [WA BATCH PROCESSOR] Processing complete");

// Return success
http_response_code(200);
echo json_encode(['success' => true, 'message' => 'Batch processing complete']);

?>


