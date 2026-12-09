<?php
/**
 * Remove from Cart API
 * DELETE /api/cart/remove.php
 * Removes an item from user's cart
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

// Get cart item ID
$cartItemId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$cartItemId) {
    // Try from POST/PUT body
    $input = json_decode(file_get_contents('php://input'), true);
    if ($input && isset($input['cart_item_id'])) {
        $cartItemId = (int)$input['cart_item_id'];
    } elseif (isset($_POST['cart_item_id'])) {
        $cartItemId = (int)$_POST['cart_item_id'];
    }
}

// Validation
if ($cartItemId <= 0) {
    sendValidationError(['cart_item_id' => 'Cart item ID is required']);
}

// Check if cart item exists and belongs to user
$stmt = $conn->prepare("SELECT id FROM cart WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $cartItemId, $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    sendNotFound('Cart item not found');
}

// Delete cart item
$deleteStmt = $conn->prepare("DELETE FROM cart WHERE id = ? AND user_id = ?");
$deleteStmt->bind_param("ii", $cartItemId, $userId);
$deleteStmt->execute();

sendSuccess('Item removed from cart');

?>

