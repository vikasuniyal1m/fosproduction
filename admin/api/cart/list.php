<?php
/**
 * Get User Cart API
 * GET /api/cart/list.php
 * Returns all items in user's cart
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/image_helper.php';
require_once __DIR__ . '/../../includes/stock-helper.php';

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendSuccess('Cart retrieved successfully', [
        'items' => [],
        'summary' => [
            'total_items' => 0,
            'subtotal' => 0,
            'estimated_total' => 0
        ]
    ]);
}

$userId = $user['id'];

// Get cart items
$stmt = $conn->prepare("
    SELECT 
        c.id,
        c.product_id,
        c.quantity,
        c.size,
        c.color,
        c.variant_id,
        c.price,
        c.created_at,
        c.updated_at,
        p.name as product_name,
        p.slug as product_slug,
        p.price as product_price,
        p.sale_price as product_sale_price,
        p.stock_quantity,
        COALESCE(p.is_digital, 0) as is_digital,
        (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as product_image
    FROM cart c
    INNER JOIN products p ON c.product_id = p.id
    WHERE c.user_id = ?
    ORDER BY c.created_at DESC
");

$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();

// Log for debugging
error_log("Cart list query executed for user ID: $userId, Found rows: " . $result->num_rows);

$cartItems = [];
$subtotal = 0;
$totalItems = 0;

while ($row = $result->fetch_assoc()) {
    $itemPrice = floatval($row['product_sale_price'] ?? $row['product_price'] ?? $row['price']);
    $quantity = intval($row['quantity']);
    $itemTotal = $itemPrice * $quantity;
    $subtotal += $itemTotal;
    $totalItems += $quantity;
    
    // Get product image
    $imageUrl = '';
    if (!empty($row['product_image'])) {
        $imageUrl = getVerifiedImageUrl($row['product_image']);
    }
    if (empty($imageUrl)) {
        // Try to get any image for the product
        $imgStmt = $conn->prepare("SELECT image_url FROM product_images WHERE product_id = ? LIMIT 1");
        $imgStmt->bind_param("i", $row['product_id']);
        $imgStmt->execute();
        $imgResult = $imgStmt->get_result();
        if ($imgRow = $imgResult->fetch_assoc()) {
            $imageUrl = getVerifiedImageUrl($imgRow['image_url']);
        }
    }
    
    $isDigital = !empty($row['is_digital']);
    $stockQuantity = $row['stock_quantity'];
    $inStock = productIsInStock($stockQuantity, $isDigital);
    
    $cartItems[] = [
        'id' => (int)$row['id'],
        'product_id' => (int)$row['product_id'],
        'product_name' => $row['product_name'],
        'product_slug' => $row['product_slug'],
        'quantity' => $quantity,
        'size' => $row['size'],
        'color' => $row['color'],
        'variant_id' => $row['variant_id'] ? (int)$row['variant_id'] : null,
        'price' => $itemPrice,
        'item_total' => $itemTotal,
        'image' => $imageUrl, // Use 'image' key for consistency with frontend
        'product_image' => $imageUrl, // Also include as 'product_image' for backward compatibility
        'stock_quantity' => $stockQuantity !== null ? (int)$stockQuantity : null,
        'in_stock' => $inStock,
        'is_digital' => $isDigital,
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    ];
}

sendSuccess('Cart retrieved successfully', [
    'items' => $cartItems,
    'summary' => [
        'total_items' => $totalItems,
        'subtotal' => round($subtotal, 2),
        'estimated_total' => round($subtotal, 2), // Before shipping and taxes
    ]
]);

?>

