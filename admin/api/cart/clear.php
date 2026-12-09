<?php
/**
 * Clear Cart API
 * DELETE /api/cart/clear.php
 * Removes all items from user's cart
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

// Delete all cart items for user
$stmt = $conn->prepare("DELETE FROM cart WHERE user_id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();

$deletedCount = $stmt->affected_rows;

sendSuccess('Cart cleared successfully', [
    'deleted_items' => $deletedCount,
]);

?>

