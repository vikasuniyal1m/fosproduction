<?php
/**
 * Serve digital file for preview (full file so MP4/audio is playable).
 * GET /api/orders/serve_digital_preview.php?token={jwt}
 * Sends the full file – app stops playback after 10 sec. Supports Range.
 */
define('SERVE_PREVIEW_DEBUG', true); // set false in production
// Prevent config from sending Content-Type: application/json so we can send binary media.
define('API_SERVE_BINARY', true);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../../helpers/jwt_helper.php';

$token = $_GET['token'] ?? '';
if (SERVE_PREVIEW_DEBUG) {
    error_log('[serve_digital_preview] token present=' . (empty($token) ? 'no' : 'yes (len ' . strlen($token) . ')'));
}
if (empty($token)) {
    if (SERVE_PREVIEW_DEBUG) error_log('[serve_digital_preview] ERROR: token missing');
    sendError('Access token is missing.', 400);
}

$payload = verifyJwt($token, JWT_SECRET_KEY);
if (!$payload || empty($payload['preview']) || empty($payload['file'])) {
    if (SERVE_PREVIEW_DEBUG) error_log('[serve_digital_preview] ERROR: invalid or expired token');
    sendError('Invalid or expired preview token.', 401);
}

$fileName = basename(trim($payload['file']));
if (SERVE_PREVIEW_DEBUG) error_log('[serve_digital_preview] file from token: ' . $fileName);
if ($fileName === '' || preg_match('/[\/\\\\]/', $fileName)) {
    if (SERVE_PREVIEW_DEBUG) error_log('[serve_digital_preview] ERROR: invalid filename');
    sendError('Invalid file.', 400);
}

$digitalProductsDir = defined('DIGITAL_PRODUCT_PATH') ? DIGITAL_PRODUCT_PATH : (UPLOAD_PATH . 'digital_products/');
$fullFilePath = $digitalProductsDir . $fileName;

$realFull = realpath($fullFilePath);
$realBase = realpath($digitalProductsDir);
if (SERVE_PREVIEW_DEBUG) {
    error_log('[serve_digital_preview] realFull=' . ($realFull ?: 'false') . ' realBase=' . ($realBase ?: 'false'));
}
if ($realFull === false || $realBase === false || strpos($realFull, $realBase) !== 0) {
    if (SERVE_PREVIEW_DEBUG) error_log('[serve_digital_preview] ERROR: file not found or path invalid');
    sendError('File not found or inaccessible.', 404);
}
if (!is_readable($realFull)) {
    if (SERVE_PREVIEW_DEBUG) error_log('[serve_digital_preview] ERROR: file not readable');
    sendError('File not found or inaccessible.', 404);
}

$fileSize = filesize($realFull);
if (SERVE_PREVIEW_DEBUG) error_log('[serve_digital_preview] OK serving file size=' . $fileSize . ' mime will be set');

// Parse Range header (e.g. "bytes=0-")
$rangeStart = 0;
$rangeEnd = $fileSize - 1;
$useRange = false;
if (!empty($_SERVER['HTTP_RANGE'])) {
    if (preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
        $rangeStart = isset($m[1]) && $m[1] !== '' ? (int)$m[1] : 0;
        $rangeEnd = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : $fileSize - 1;
        $rangeEnd = min($rangeEnd, $fileSize - 1);
        $rangeStart = min($rangeStart, $rangeEnd);
        $useRange = true;
    }
}

$contentLength = $rangeEnd - $rangeStart + 1;

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $realFull);
finfo_close($finfo);
if ($mimeType === false) {
    $mimeType = 'application/octet-stream';
}

if (ob_get_level()) {
    ob_end_clean();
}

header('Content-Type: ' . $mimeType);
header('Content-Disposition: inline; filename="' . basename($realFull) . '"');
header('Accept-Ranges: bytes');
header('Content-Length: ' . $contentLength);
header('Cache-Control: no-store');
header('Access-Control-Allow-Origin: *');

if ($useRange) {
    header('HTTP/1.1 206 Partial Content');
    header('Content-Range: bytes ' . $rangeStart . '-' . $rangeEnd . '/' . $fileSize);
}

$handle = fopen($realFull, 'rb');
if ($handle === false) {
    if (SERVE_PREVIEW_DEBUG) error_log('[serve_digital_preview] ERROR: fopen failed');
    sendError('Could not read file.', 500);
}
fseek($handle, $rangeStart, SEEK_SET);
echo fread($handle, $contentLength);
fclose($handle);
if (SERVE_PREVIEW_DEBUG) error_log('[serve_digital_preview] sent ' . $contentLength . ' bytes');
exit;
