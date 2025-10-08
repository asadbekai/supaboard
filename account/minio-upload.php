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

function upload_to_minio($file_path, $file_name) {
    error_log("🚀 [MINIO DEBUG] Starting MinIO upload");
    error_log("📂 [MINIO DEBUG] File path: {$file_path}");
    error_log("📝 [MINIO DEBUG] File name: {$file_name}");
    
    $endpoint = MINIO_ENDPOINT;
    $bucket = MINIO_BUCKET;
    $object_key = 'uploads/' . date('Y/m/d') . '/' . $file_name;
    
    error_log("🔗 [MINIO DEBUG] Endpoint: {$endpoint}");
    error_log("🪣 [MINIO DEBUG] Bucket: {$bucket}");
    error_log("🗂️ [MINIO DEBUG] Object key: {$object_key}");
    
    // Read file content
    if (!file_exists($file_path)) {
        error_log("❌ [MINIO DEBUG] File does not exist: {$file_path}");
        return ['error' => 'File not found'];
    }
    
    $file_content = file_get_contents($file_path);
    $content_type = mime_content_type($file_path);
    
    error_log("📏 [MINIO DEBUG] File size: " . strlen($file_content) . " bytes");
    error_log("🎭 [MINIO DEBUG] Content type: {$content_type}");
    
    // Use AWS v2 signature (SHA1) - this works with MinIO!
    $expires = time() + 3600; // 1 hour
    $resource = "/{$bucket}/{$object_key}";
    $string_to_sign = "PUT\n\n{$content_type}\n{$expires}\nx-amz-acl:public-read\n{$resource}";
    $signature = base64_encode(hash_hmac('sha1', $string_to_sign, MINIO_SECRET_KEY, true));
    $signature = urlencode($signature);
    
    error_log("🔐 [MINIO DEBUG] Using v2 signature (SHA1-based) with public-read ACL");
    error_log("📝 [MINIO DEBUG] String to sign: " . str_replace("\n", "\\n", $string_to_sign));
    
    // Build presigned URL with ACL
    $presigned_url = "{$endpoint}{$resource}?" .
                     "AWSAccessKeyId=" . urlencode(MINIO_ACCESS_KEY) .
                     "&Expires={$expires}" .
                     "&Signature={$signature}" .
                     "&x-amz-acl=public-read";
    
    error_log("🌐 [MINIO DEBUG] Presigned URL with ACL: " . substr($presigned_url, 0, 100) . "...");
    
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
        error_log("❌ [MINIO DEBUG] cURL Error: {$error}");
    }
    if ($response) {
        error_log("📄 [MINIO DEBUG] Response: " . substr($response, 0, 200) . "...");
    }
    
    if ($error) {
        return ['error' => 'cURL error: ' . $error];
    }
    
    if ($http_code === 200 || $http_code === 201) {
        // Construct public URL via ngrok
        $ngrok_url = 'https://8dfa91c2050d.ngrok-free.app/' . $bucket . '/' . $object_key;
        error_log("✅ [MINIO DEBUG] Upload successful! Public URL: {$ngrok_url}");
        error_log("🔗 [MINIO DEBUG] Full URL returned to frontend: {$ngrok_url}");
        
        // Test if URL is accessible
        $test_ch = curl_init($ngrok_url);
        curl_setopt($test_ch, CURLOPT_NOBODY, true);
        curl_setopt($test_ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($test_ch, CURLOPT_TIMEOUT, 5);
        curl_exec($test_ch);
        $test_http_code = curl_getinfo($test_ch, CURLINFO_HTTP_CODE);
        curl_close($test_ch);
        error_log("🧪 [MINIO DEBUG] URL accessibility test: HTTP {$test_http_code}");
        
        return ['success' => true, 'url' => $ngrok_url];
    } else {
        error_log("❌ [MINIO DEBUG] Upload failed with HTTP {$http_code}: {$response}");
        return ['error' => 'HTTP ' . $http_code . ': ' . $response];
    }
}

// Handle direct HTTP requests (when called directly)
if (basename($_SERVER['PHP_SELF']) === 'minio-upload.php' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['image'])) {
    error_log("🌐 [MINIO DEBUG] Direct HTTP request received");
    $file = $_FILES['image'];
    
    // Validate file
    if ($file['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['error' => 'Upload error: ' . $file['error']]);
        exit();
    }
    
    // Check file type
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $file_type = mime_content_type($file['tmp_name']);
    
    if (!in_array($file_type, $allowed_types)) {
        echo json_encode(['error' => 'Invalid file type. Only images are allowed.']);
        exit();
    }
    
    // Check file size (max 10MB)
    if ($file['size'] > 10 * 1024 * 1024) {
        echo json_encode(['error' => 'File too large. Maximum size is 10MB.']);
        exit();
    }
    
    // Generate unique filename
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = uniqid() . '_' . time() . '.' . $extension;
    
    // Upload to MinIO
    $result = upload_to_minio($file['tmp_name'], $filename);
    
    if (isset($result['success'])) {
        // Return in Support Board format: ['success', 'url']
        // This matches what uploadResponse() expects in main.js line 4050-4080
        echo json_encode(['success', $result['url']]);
    } else {
        echo json_encode(['error', $result['error']]);
    }
} else if (basename($_SERVER['PHP_SELF']) === 'minio-upload.php' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    echo json_encode(['error' => 'No file uploaded']);
}

// If this file is included by upload.php, don't output anything automatically