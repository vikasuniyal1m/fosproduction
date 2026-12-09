<?php
/**
 * Remove from Wishlist API
 * POST /api/wishlist/remove.php
 * Removes a product from user's wishlist
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}

$userId = $user['id'];

// Get request data
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

$productId = isset($input['product_id']) ? (int)$input['product_id'] : 0;

// Validation
if ($productId <= 0) {
    sendValidationError(['product_id' => 'Product ID is required']);
}

// Check if wishlist table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'wishlist'");
if ($tableCheck->num_rows === 0) {
    sendError('Wishlist feature is not available. Please contact support.', 503);
}

// Remove from wishlist
$stmt = $conn->prepare("DELETE FROM wishlist WHERE user_id = ? AND product_id = ?");
$stmt->bind_param("ii", $userId, $productId);
$stmt->execute();

if ($stmt->affected_rows > 0) {
    sendSuccess('Product removed from wishlist', [
        'product_id' => $productId,
    ]);
} else {
    sendNotFound('Product not found in wishlist');
}

?>

