<?php
/**
 * Generate Secure Digital Product Download URL API
 * Lifetime download: once order is paid, user can get download link anytime (no expiry on access).
 *
 * GET /api/orders/download.php?order_item_id={order_item_id}
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../../helpers/jwt_helper.php'; // For signing URLs

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}
$userId = $user['id'];

// Get order_item_id from query parameters
$orderItemId = isset($_GET['order_item_id']) ? (int)$_GET['order_item_id'] : 0;

if ($orderItemId === 0) {
    sendError('Order item ID is required.', 400);
}

// 1. Verify user purchase and that order is PAID – download allowed only after payment (lifetime for paid orders)
$stmt = $conn->prepare("
    SELECT 
        oi.product_id,
        p.digital_file_path,
        p.is_digital,
        o.user_id,
        o.payment_status,
        sp.id AS sticker_pack_id
    FROM order_items oi
    INNER JOIN products p ON oi.product_id = p.id
    INNER JOIN orders o ON oi.order_id = o.id
    LEFT JOIN sticker_packs sp ON p.id = sp.product_id
    WHERE oi.id = ? AND o.user_id = ? AND p.is_digital = 1
");
$stmt->bind_param("ii", $orderItemId, $userId);
$stmt->execute();
$result = $stmt->get_result();
$orderItem = $result->fetch_assoc();

if (!$orderItem) {
    sendError('Digital product not found or unauthorized access.', 404);
}

if (strtolower($orderItem['payment_status'] ?? '') !== 'paid') {
    sendError('Download is allowed only after payment. Please complete payment for this order.', 403);
}
// Paid user: lifetime download – they can call this API anytime to get a fresh download URL

$digitalFilePath = $orderItem['digital_file_path'] ?? '';

// If digital_file_path is empty but it's a digital product, gather images from product_images table
if (empty($digitalFilePath)) {
    $imgStmt = $conn->prepare("SELECT image_url FROM product_images WHERE product_id = ?");
    $imgStmt->bind_param("i", $orderItem['product_id']);
    $imgStmt->execute();
    $imgResult = $imgStmt->get_result();
    $images = [];
    while ($imgRow = $imgResult->fetch_assoc()) {
        $imgUrl = trim($imgRow['image_url']);
        if ($imgUrl !== '') {
            $images[] = basename($imgUrl);
        }
    }
    if (!empty($images)) {
        $digitalFilePath = json_encode($images);
    }
}

if (empty($digitalFilePath)) {
    sendError('Digital file path not configured for this product. (OrderItem ID: ' . $orderItemId . ', Product ID: ' . ($orderItem['product_id'] ?? 'NULL') . ')', null, 500);
}

// Extremely robust parsing to extract clean file paths from heavily nested/escaped JSON
$parsedFiles = [];
$tempPath = trim($digitalFilePath);

// Try to decode/unwrap any nested levels
for ($i = 0; $i < 10; $i++) {
    $tempPath = trim($tempPath);
    if ($tempPath === '') {
        break;
    }
    
    // If it starts with [ (JSON array), decode it
    if (strpos($tempPath, '[') === 0) {
        $decoded = json_decode($tempPath, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            // Check if it's a clean array of strings
            $allStrings = true;
            foreach ($decoded as $item) {
                if (is_array($item) || (is_string($item) && strpos($item, '[') === 0)) {
                    $allStrings = false;
                    break;
                }
            }
            if ($allStrings) {
                $parsedFiles = $decoded;
                break;
            } else {
                // If it contains nested arrays/strings, unwrap the first one and keep going
                $tempPath = !empty($decoded) ? (is_array($decoded[0]) ? json_encode($decoded[0]) : $decoded[0]) : '';
                continue;
            }
        }
    }
    
    // If it is enclosed in quotes (due to nested JSON string encoding), decode it
    if (strpos($tempPath, '"') === 0 && substr($tempPath, -1) === '"') {
        $decoded = json_decode($tempPath);
        if (json_last_error() === JSON_ERROR_NONE && is_string($decoded)) {
            $tempPath = $decoded;
            continue;
        }
        // Fallback: strip outer quotes
        $tempPath = substr($tempPath, 1, -1);
        continue;
    }
    
    // If it is a plain file string, add it to array
    if ($tempPath !== '') {
        $parsedFiles[] = $tempPath;
    }
    break;
}

// Fallback: if no files parsed but it was not empty, use regex to extract all valid filenames
if (empty($parsedFiles) && trim($digitalFilePath) !== '') {
    if (preg_match_all('/[^"\\\[\]\s,]+\.[a-zA-Z0-9]{3,4}/', $digitalFilePath, $matches)) {
        foreach ($matches[0] as $match) {
            $cleanMatch = preg_replace('/["\\\[\]]/', '', $match);
            if ($cleanMatch !== '') {
                $parsedFiles[] = $cleanMatch;
            }
        }
    }
}

// Now handle the clean array of files
if (count($parsedFiles) > 1) {
    $validFiles = [];
    foreach ($parsedFiles as $f) {
        $cleanName = basename(trim($f));
        if ($cleanName !== '' && !preg_match('/[\/\\\\]/', $cleanName)) {
            $validFiles[] = $cleanName;
        }
    }
    if (empty($validFiles)) {
        sendError('No valid digital files found.', 400);
    }
    $digitalFilePath = json_encode($validFiles);
} elseif (count($parsedFiles) === 1) {
    $digitalFilePath = basename(trim($parsedFiles[0]));
    if ($digitalFilePath === '' || preg_match('/[\/\\\\]/', $digitalFilePath)) {
        sendError('Invalid digital file path.', 400);
    }
} else {
    sendError('Invalid digital file structure.', 400);
}

// 2. Generate a time-limited, signed URL for the digital_file_path
// The actual file serving will be handled by a separate script (e.g., serve-digital-file.php)
// This API only generates the signed URL.

// Payload for the signed URL
$payload = [
    'file' => $digitalFilePath,
    'user_id' => $userId,
    'exp' => time() + (60 * 60) // URL valid for 1 hour
];

$signedToken = generateJwt($payload, JWT_SECRET_KEY);

// Compute suggested filename based on whether it's an array or single file
$checkPath = trim($digitalFilePath);
if (strpos($checkPath, '[') === 0 && is_array(json_decode($checkPath, true))) {
    // Array of files - detect type from first file extension
    $files = json_decode($checkPath, true);
    $firstFile = isset($files[0]) ? basename($files[0]) : '';
    $ext = strtolower(pathinfo($firstFile, PATHINFO_EXTENSION));
    
    // Smart filename based on file type
    if (in_array($ext, ['mp3', 'wav', 'm4a', 'aac', 'ogg', 'flac'])) {
        // Audio file - use .zip for multiple audio files
        $suggestedFilename = 'digital_audio_pack.zip';
    } elseif (in_array($ext, ['mp4', 'mov', 'avi', 'mkv', 'webm'])) {
        // Video file - use .zip for multiple video files
        $suggestedFilename = 'digital_video_pack.zip';
    } elseif (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif'])) {
        // Image/sticker files
        $suggestedFilename = 'digital_stickers.zip';
    } else {
        // Unknown type
        $suggestedFilename = 'digital_download.zip';
    }
}
else {
    $suggestedFilename = basename($checkPath);
}

// Construct the full download URL
// Assuming serve-digital-file.php is in the same directory as this script
$downloadUrl = BASE_URL . '/api/orders/serve-digital-file.php?token=' . $signedToken;

sendSuccess('Secure download URL generated successfully.', [
    'download_url' => $downloadUrl,
    'suggested_filename' => $suggestedFilename
]);

?>