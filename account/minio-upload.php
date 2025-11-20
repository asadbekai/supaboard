<?php

/*
 * ==========================================================
 * MINIO UPLOAD HANDLER
 * ==========================================================
 *
 * Handle image uploads to MinIO object storage
 *
 */

// Only require functions.php if not already loaded (for compatibility with upload.php)
if (!function_exists('db_escape')) {
    error_log("🔗 [MINIO DEBUG] Loading functions.php");
    try {
        require_once('functions.php');
        error_log("✅ [MINIO DEBUG] functions.php loaded successfully");
    } catch (Exception $e) {
        error_log("❌ [MINIO DEBUG] Error loading functions.php: " . $e->getMessage());
        die(json_encode(['error' => 'Failed to load functions.php: ' . $e->getMessage()]));
    }
} else {
    error_log("✅ [MINIO DEBUG] functions.php already loaded");
}

// Only set CORS headers if this file is called directly (not included by upload.php)
if (basename($_SERVER['PHP_SELF']) === 'minio-upload.php') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Content-Type: application/json');
    
    // Handle preflight OPTIONS request
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        exit();
    }
}

// MinIO configuration - Your actual MinIO setup (via ngrok tunnel)
define('MINIO_ENDPOINT', 'http://minio:9000');       // Your MinIO API endpoint (internal Docker network)
define('MINIO_ACCESS_KEY', 'SapientaMinio');                  // Your MinIO access key
define('MINIO_SECRET_KEY', 'SapReady7^&');                   // Your MinIO secret key
define('MINIO_BUCKET', 'images-test');                        // Your existing bucket name
define('MINIO_REGION', 'us-east-1');                          // MinIO region

// Ngrok public URL for AI services to access MinIO files (updated by update-minio-url.sh)
$ngrok_url = 'https://a6c2828100c0.ngrok-free.app/';

function upload_to_minio($file_path, $file_name) {
    error_log("🚀 [MINIO DEBUG] Starting MinIO upload");
    error_log("📝 [MINIO DEBUG] File name: {$file_name}");
    
    $endpoint = MINIO_ENDPOINT;
    $bucket = MINIO_BUCKET;
    $object_key = 'uploads/' . date('Y/m/d') . '/' . $file_name;
    
    // Read file content
    if (!file_exists($file_path)) {
        error_log("❌ [MINIO DEBUG] File does not exist");
        return ['error' => 'File not found'];
    }
    
    $file_content = file_get_contents($file_path);
    $content_type = mime_content_type($file_path);
    
    error_log("📏 [MINIO DEBUG] File size: " . strlen($file_content) . " bytes");
    
    // Use AWS v2 signature (SHA1) - this works with MinIO!
    $expires = time() + 3600; // 1 hour
    $resource = "/{$bucket}/{$object_key}";
    $string_to_sign = "PUT\n\n{$content_type}\n{$expires}\nx-amz-acl:public-read\n{$resource}";
    $signature = base64_encode(hash_hmac('sha1', $string_to_sign, MINIO_SECRET_KEY, true));
    $signature = urlencode($signature);
    
    // Build presigned URL with ACL
    $presigned_url = "{$endpoint}{$resource}?" .
                     "AWSAccessKeyId=" . urlencode(MINIO_ACCESS_KEY) .
                     "&Expires={$expires}" .
                     "&Signature={$signature}" .
                     "&x-amz-acl=public-read";
    
    // Upload using presigned URL (v2 signature)
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $presigned_url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'PUT',
        CURLOPT_POSTFIELDS => $file_content,
        CURLOPT_HTTPHEADER => [
            'Content-Type: ' . $content_type,
            'x-amz-acl: public-read'
        ]
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    error_log("📊 [MINIO DEBUG] HTTP Status: {$http_code}");
    
    if ($error) {
        return ['error' => 'cURL error: ' . $error];
    }
    
    if ($http_code === 200 || $http_code === 201) {
        // Construct public URL - use the main app domain
        $app_url = defined('CLOUD_URL') ? CLOUD_URL : 'https://supa-board.sapienta.ai';
        $public_url = $app_url . '/minio/' . $bucket . '/' . $object_key;
        error_log("✅ [MINIO DEBUG] Upload successful, URL: {$public_url}");
        
        return ['success' => true, 'url' => $public_url];
    } else {
        error_log("❌ [MINIO DEBUG] Upload failed with HTTP {$http_code}");
        return ['error' => 'HTTP ' . $http_code . ': ' . $response];
    }
}

// DISABLED: Direct HTTP requests - use upload.php instead for dual-URL support
// This ensures local URLs are returned to frontend while AI uses ngrok URLs
if (basename($_SERVER['PHP_SELF']) === 'minio-upload.php' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log("⚠️ [MINIO DEBUG] Direct upload attempted - use upload.php for proper dual-URL handling");
    echo json_encode(['error' => 'Use upload.php']);
    exit();
}

// If this file is included by upload.php, don't output anything automatically