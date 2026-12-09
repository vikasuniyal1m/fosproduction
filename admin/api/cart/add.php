<?php
/**
 * Add to Cart API
 * POST /api/cart/add.php
 * Adds a product to user's cart
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/image_helper.php';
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

$productId = isset($input['product_id']) ? (int)$input['product_id'] : 0;
$quantity = isset($input['quantity']) ? (int)$input['quantity'] : 1;
$size = isset($input['size']) ? trim($input['size']) : null;
$color = isset($input['color']) ? trim($input['color']) : null;
$variantId = isset($input['variant_id']) ? (int)$input['variant_id'] : null;

// Validation
if ($productId <= 0) {
    sendValidationError(['product_id' => 'Product ID is required']);
}

if ($quantity <= 0) {
    sendValidationError(['quantity' => 'Quantity must be greater than 0']);
}

// Check if product exists
$stmt = $conn->prepare("
    SELECT p.id, p.name, p.price, p.sale_price, p.stock_quantity, p.is_digital, p.digital_file_path,
           c.slug AS category_slug,
           (SELECT COUNT(*) FROM sticker_packs sp WHERE sp.product_id = p.id) AS has_sticker_pack
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.id = ?
");
$stmt->bind_param("i", $productId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    sendNotFound('Product not found');
}

$product = $result->fetch_assoc();
$isDigital = isDigitalProductRow($product);

// Physical products only — digital / stickers never use stock quantity
if (!$isDigital) {
    $stockQuantity = $product['stock_quantity'];
    if (!productIsInStock($stockQuantity, false)) {
        sendError('Product is out of stock or insufficient quantity available');
    }
    if (!stockIsUnlimited($stockQuantity) && (int)$stockQuantity < $quantity) {
        sendError('Product is out of stock or insufficient quantity available');
    }
}

// Get product price
$price = floatval($product['sale_price'] ?? $product['price']);

// Check if item already exists in cart
$checkStmt = $conn->prepare("
    SELECT id, quantity FROM cart 
    WHERE user_id = ? AND product_id = ? 
    AND (size = ? OR (size IS NULL AND ? IS NULL))
    AND (color = ? OR (color IS NULL AND ? IS NULL))
");
$checkStmt->bind_param("iissss", $userId, $productId, $size, $size, $color, $color);
$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows > 0) {
    // Update existing cart item
    $existingItem = $checkResult->fetch_assoc();
    $newQuantity = $existingItem['quantity'] + $quantity;
    
    // Check stock again with new quantity
    if (!$isDigital && !stockIsUnlimited($product['stock_quantity']) && (int)$product['stock_quantity'] < $newQuantity) {
        sendError('Insufficient stock. Available: ' . $product['stock_quantity']);
    }
    
    $updateStmt = $conn->prepare("UPDATE cart SET quantity = ?, updated_at = NOW() WHERE id = ?");
    $updateStmt->bind_param("ii", $newQuantity, $existingItem['id']);
    
    if (!$updateStmt->execute()) {
        error_log("Cart update error: " . $updateStmt->error);
        sendError('Failed to update cart item: ' . $updateStmt->error);
        exit;
    }
    
    // Verify the update
    $verifyStmt = $conn->prepare("SELECT quantity FROM cart WHERE id = ?");
    $verifyStmt->bind_param("i", $existingItem['id']);
    $verifyStmt->execute();
    $verifyResult = $verifyStmt->get_result();
    $verifyRow = $verifyResult->fetch_assoc();
    
    if ($verifyRow && (int)$verifyRow['quantity'] === $newQuantity) {
        sendSuccess('Product quantity updated in cart', [
            'cart_item_id' => (int)$existingItem['id'],
            'quantity' => $newQuantity,
            'message' => 'Cart item successfully updated in database',
        ]);
    } else {
        error_log("Cart update verification failed: Expected quantity $newQuantity but got " . ($verifyRow['quantity'] ?? 'null'));
        sendError('Cart item update verification failed');
        exit;
    }
} else {
    // Insert new cart item
    $insertStmt = $conn->prepare("
        INSERT INTO cart (user_id, product_id, quantity, size, color, variant_id, price)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $insertStmt->bind_param("iiiissd", $userId, $productId, $quantity, $size, $color, $variantId, $price);
    
    if (!$insertStmt->execute()) {
        error_log("Cart insert error: " . $insertStmt->error);
        sendError('Failed to add product to cart: ' . $insertStmt->error);
        exit;
    }
    
    $cartItemId = $conn->insert_id;
    
    // Verify the item was actually inserted
    $verifyStmt = $conn->prepare("SELECT id, quantity FROM cart WHERE id = ?");
    $verifyStmt->bind_param("i", $cartItemId);
    $verifyStmt->execute();
    $verifyResult = $verifyStmt->get_result();
    
    if ($verifyResult->num_rows === 0) {
        error_log("Cart item verification failed: Item ID $cartItemId not found after insert");
        sendError('Cart item was not saved properly');
        exit;
    }
    
    sendSuccess('Product added to cart', [
        'cart_item_id' => $cartItemId,
        'quantity' => $quantity,
        'message' => 'Item successfully saved to database',
    ], 201);
}

?>

