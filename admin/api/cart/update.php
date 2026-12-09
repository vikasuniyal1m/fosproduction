<?php
/**
 * Update Cart Item API
 * PUT /api/cart/update.php
 * Updates quantity of a cart item
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../../includes/stock-helper.php';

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

$cartItemId = isset($input['cart_item_id']) ? (int)$input['cart_item_id'] : 0;
$quantity = isset($input['quantity']) ? (int)$input['quantity'] : 0;

// Validation
if ($cartItemId <= 0) {
    sendValidationError(['cart_item_id' => 'Cart item ID is required']);
}

if ($quantity <= 0) {
    sendValidationError(['quantity' => 'Quantity must be greater than 0']);
}

// Check if cart item exists and belongs to user
$stmt = $conn->prepare("
    SELECT c.id, c.product_id, p.stock_quantity, p.is_digital, p.digital_file_path,
           cat.slug AS category_slug,
           (SELECT COUNT(*) FROM sticker_packs sp WHERE sp.product_id = p.id) AS has_sticker_pack
    FROM cart c
    INNER JOIN products p ON c.product_id = p.id
    LEFT JOIN categories cat ON p.category_id = cat.id
    WHERE c.id = ? AND c.user_id = ?
");
$stmt->bind_param("ii", $cartItemId, $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    sendNotFound('Cart item not found');
}

$cartItem = $result->fetch_assoc();
$isDigital = isDigitalProductRow($cartItem);

// Check stock availability (digital products are always available)
if (!$isDigital) {
    $stockQuantity = $cartItem['stock_quantity'];
    if (!productIsInStock($stockQuantity, false)) {
        sendError('Product is out of stock');
    }
    if (!stockIsUnlimited($stockQuantity) && (int)$stockQuantity < $quantity) {
        sendError('Insufficient stock. Available: ' . $stockQuantity);
    }
}

// Update quantity
$updateStmt = $conn->prepare("UPDATE cart SET quantity = ?, updated_at = NOW() WHERE id = ?");
$updateStmt->bind_param("ii", $quantity, $cartItemId);
$updateStmt->execute();

sendSuccess('Cart item updated successfully', [
    'cart_item_id' => $cartItemId,
    'quantity' => $quantity,
]);

?>

