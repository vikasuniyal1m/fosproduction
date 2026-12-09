<?php
/**
 * Clear Wishlist API
 * POST /api/wishlist/clear.php
 * Removes all items from user's wishlist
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

// Check if wishlist table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'wishlist'");
if ($tableCheck->num_rows === 0) {
    sendError('Wishlist feature is not available. Please contact support.', 503);
}

// Clear wishlist
$stmt = $conn->prepare("DELETE FROM wishlist WHERE user_id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();

$deletedCount = $stmt->affected_rows;

sendSuccess('Wishlist cleared successfully', [
    'deleted_count' => $deletedCount,
]);

?>

