<?php
/**
 * Get a preview URL for a digital product (e.g. first ~10 sec for video/audio).
 * GET /api/products/digital_preview.php?product_id={product_id}
 * No auth required – anyone can request preview.
 * Returns: { "preview_url": "...", "preview_duration_seconds": 15 }
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/sticker_helper.php';
require_once __DIR__ . '/../../helpers/jwt_helper.php';

$productId = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;
if ($productId <= 0) {
    sendValidationError(['product_id' => 'Product ID is required']);
}

$stmt = $conn->prepare("
    SELECT id, digital_file_path
    FROM products
    WHERE id = ? AND status = 'active' AND is_digital = 1 AND digital_file_path IS NOT NULL AND TRIM(digital_file_path) != ''
");
$stmt->bind_param("i", $productId);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    sendNotFound('Digital product not found or has no file');
}

$row = $result->fetch_assoc();
$filePath = pickPrimaryDigitalMediaFile($row['digital_file_path'] ?? null);

if ($filePath === null || $filePath === '') {
    sendError('No video or audio file found for preview. Upload an MP4/MP3 as the digital file.', 404);
}

if (preg_match('/[\/\\\\]/', $filePath)) {
    sendError('Invalid digital file path.', 500);
}

$digitalDir = defined('DIGITAL_PRODUCT_PATH') ? DIGITAL_PRODUCT_PATH : (UPLOAD_PATH . 'digital_products/');
$fullPath = $digitalDir . $filePath;
if (!file_exists($fullPath) || !is_readable($fullPath)) {
    sendError('Preview not available for this product.', 404);
}

$mediaType = detectDigitalMediaType($filePath);
if ($mediaType === 'none') {
    sendError('Preview is only available for video or audio files.', 404);
}

$payload = [
    'file' => $filePath,
    'preview' => true,
    'exp' => time() + (60 * 60), // 1 hour
];
$token = generateJwt($payload, JWT_SECRET_KEY, 3600);

$base = rtrim(BASE_URL, '/');
$path = 'api/orders/serve_digital_preview.php';
$previewUrl = $base . '/' . $path . '?token=' . $token;

sendSuccess('Preview URL generated.', [
    'preview_url' => $previewUrl,
    'preview_duration_seconds' => 15,
    'media_type' => $mediaType,
]);
