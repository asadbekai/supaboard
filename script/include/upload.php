<?php

/*
 * ==========================================================
 * UPLOAD.PHP
 * ==========================================================
 *
 * Manage all uploads of front-end and admin. � 2017-2025 board.support. All rights reserved.
 *
 */

require_once('../include/functions.php');
if (sb_is_cloud()) {
    $cloud_data = isset($_POST['cloud']) ? $_POST['cloud'] : (isset($_COOKIE['sb-cloud']) ? $_COOKIE['sb-cloud'] : null);
    if ($cloud_data) {
        $data = json_decode(openssl_decrypt(base64_decode($cloud_data), 'AES-256-CBC', hash('sha256', SB_CLOUD_KEY), 0, substr(hash('sha256', 'supportboard_iv'), 0, 16)), true);
        if ($data && isset($data['token'])) {
            require_once(SB_CLOUD_PATH . '/script/config/config_' . $data['token'] . '.php');
        }
    }
}
if (defined('SB_CROSS_DOMAIN') && SB_CROSS_DOMAIN) {
    header('Access-Control-Allow-Origin: *');
}
if (isset($_FILES['file'])) {
    error_log("📁 [UPLOAD DEBUG] File upload request received: " . $_FILES['file']['name']);
    if (0 < $_FILES['file']['error']) {
        error_log("❌ [UPLOAD DEBUG] File upload error: " . $_FILES['file']['error']);
        die(json_encode(['error', 'Error into upload.php file.']));
    } else {
        $file_name = sb_sanatize_file_name($_FILES['file']['name']);
        $infos = pathinfo($file_name);
        $directory_date = date('d-m-y');
        $path = '../uploads/' . $directory_date;
        $url = SB_URL . '/uploads/' . $directory_date;
        $extension = sb_isset($infos, 'extension');
        if (sb_is_allowed_extension($extension)) {
            if (defined('SB_UPLOAD_PATH') && SB_UPLOAD_PATH && defined('SB_UPLOAD_URL') && SB_UPLOAD_URL) {
                $path = SB_UPLOAD_PATH . '/' . $directory_date;
                $url = SB_UPLOAD_URL . '/' . $directory_date;
            }
            if (!file_exists($path)) {
                mkdir($path, 0755, true);
            }
            $file_name = rand(1000, 99999) . '_' . sb_string_slug($file_name);
            $path = $path . '/' . $file_name;
            $url = $url . '/' . $file_name;
            $response = ['success', ''];
            move_uploaded_file($_FILES['file']['tmp_name'], $path);
            if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                error_log("🖼️ [UPLOAD DEBUG] Image detected: {$file_name}, extension: {$extension}");
                array_push($response, getimagesize($path));
                
                // Use MinIO for image uploads if available (as backup/mirror, not primary)
                $minio_upload_path = dirname(dirname(__DIR__)) . '/account/minio-upload.php';
                if (file_exists($minio_upload_path)) {
                    error_log("🔗 [UPLOAD DEBUG] MinIO upload file found at: {$minio_upload_path}");
                    
                    // Include MinIO upload function
                    include_once($minio_upload_path);
                    
                    // Try to upload to MinIO as a backup (keep local file)
                    error_log("📤 [UPLOAD DEBUG] Calling upload_to_minio with file: {$path}");
                    $minio_result = upload_to_minio($path, $file_name);
                    error_log("📋 [UPLOAD DEBUG] MinIO result: " . json_encode($minio_result));
                    
                    if (isset($minio_result['success']) && $minio_result['success']) {
                        error_log("✅ [UPLOAD DEBUG] MinIO upload successful (backup), URL: {$minio_result['url']}");
                        error_log("📍 [UPLOAD DEBUG] Keeping local file as primary: {$path}");
                        error_log("🌐 [UPLOAD DEBUG] Using local URL for display: {$url}");
                        // Keep local file and URL - MinIO is just a backup
                    } else {
                        error_log("❌ [UPLOAD DEBUG] MinIO upload failed, using local URL: {$url}");
                    }
                } else {
                    error_log("⚠️ [UPLOAD DEBUG] MinIO upload file not found at: {$minio_upload_path}");
                }
            }
            if (sb_get_multi_setting('amazon-s3', 'amazon-s3-active') || defined('SB_CLOUD_AWS_S3')) {
                $url_aws = sb_aws_s3($path);
                if (strpos($url_aws, 'http') === 0) {
                    $url = $url_aws;
                    unlink($path);
                }
            }
            $response[1] = $url;
            die(json_encode($response));
        } else {
            die(json_encode(['success', 'extension_error']));
        }
    }
} else {
    die(json_encode(['error', 'Support Board Error: Key file in $_FILES not found.']));
}
