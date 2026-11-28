<?php
// Server capabilities, for building the gallery and alerts. Needs the leaders' PIN (POST pin=...).
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');
header('Content-Type: application/json');
$cfg = is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : null;
if (!is_array($cfg) || !password_verify((string) ($_POST['pin'] ?? ''), (string) ($cfg['pin_hash'] ?? ''))) {
    http_response_code(403);
    echo '{"error":"PIN needed"}';
    exit;
}
echo json_encode([
    'php' => PHP_VERSION,
    'gd' => function_exists('imagecreatefromjpeg') ? (gd_info()['GD Version'] ?? 'yes') : false,
    'gd_webp' => function_exists('imagewebp'),
    'exif' => function_exists('exif_read_data'),
    'finfo' => class_exists('finfo'),
    'openssl' => defined('OPENSSL_VERSION_TEXT') ? OPENSSL_VERSION_TEXT : false,
    'curl' => function_exists('curl_init'),
    'upload_max_filesize' => ini_get('upload_max_filesize'),
    'post_max_size' => ini_get('post_max_size'),
    'max_file_uploads' => ini_get('max_file_uploads'),
    'memory_limit' => ini_get('memory_limit'),
    'max_execution_time' => ini_get('max_execution_time'),
    'disk_free_gb' => round((float) @disk_free_space(__DIR__) / 1e9, 1),
], JSON_PRETTY_PRINT);
