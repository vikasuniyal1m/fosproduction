<?php
/**
 * Add to Wishlist API
 * POST /api/wishlist/add.php
 * Adds a product to user's wishlist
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

// Check if product exists
$stmt = $conn->prepare("SELECT id, name FROM products WHERE id = ?");
$stmt->bind_param("i", $productId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    sendNotFound('Product not found');
}

$product = $result->fetch_assoc();

// Check if wishlist table exists FIRST
$tableCheck = $conn->query("SHOW TABLES LIKE 'wishlist'");
if ($tableCheck->num_rows === 0) {
    sendError('Wishlist feature is not available. Please contact support.', 503);
}

// Check if already in wishlist
$checkStmt = $conn->prepare("SELECT id FROM wishlist WHERE user_id = ? AND product_id = ?");
$checkStmt->bind_param("ii", $userId, $productId);
$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows > 0) {
    sendSuccess('Product is already in wishlist', [
        'product_id' => $productId,
        'message' => 'Product already in wishlist'
    ]);
}

// Add to wishlist
$insertStmt = $conn->prepare("
    INSERT INTO wishlist (user_id, product_id)
    VALUES (?, ?)
");

if (!$insertStmt) {
    sendError('Database error: ' . $conn->error, 500);
}

$insertStmt->bind_param("ii", $userId, $productId);

if ($insertStmt->execute()) {
    $wishlistId = $conn->insert_id;
    
    sendSuccess('Product added to wishlist', [
        'wishlist_id' => $wishlistId,
        'product_id' => $productId,
        'product_name' => $product['name'],
    ], 201);
} else {
    // Check if it's a duplicate entry error
    if ($conn->errno === 1062) {
        sendSuccess('Product is already in wishlist', [
            'product_id' => $productId,
        ]);
    } else {
        sendError('Failed to add product to wishlist: ' . $conn->error, 500);
    }
}

?>

