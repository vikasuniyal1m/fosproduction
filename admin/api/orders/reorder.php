<?php
/**
 * Re-order API
 * POST /api/orders/reorder.php
 * Adds items from previous order to cart (uses existing order_items table)
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

try {
    // Verify authentication (optional)
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $userId = $user['id'];
    
    $data = json_decode(file_get_contents('php://input'), true);
    $orderId = intval($data['order_id'] ?? 0);
    
    if (!$orderId) {
        sendValidationError(['order_id' => 'Order ID is required']);
    }
    
    // Verify order belongs to user
    $orderCheck = $conn->prepare("SELECT id, status FROM orders WHERE id = ? AND user_id = ?");
    $orderCheck->bind_param("ii", $orderId, $userId);
    $orderCheck->execute();
    $order = $orderCheck->get_result()->fetch_assoc();
    
    if (!$order) {
        sendNotFound('Order not found');
    }
    
    // Check which columns exist in order_items table
    $columnCheck = $conn->query("SHOW COLUMNS FROM order_items LIKE 'size'");
    $hasSize = $columnCheck && $columnCheck->num_rows > 0;
    
    $columnCheck = $conn->query("SHOW COLUMNS FROM order_items LIKE 'color'");
    $hasColor = $columnCheck && $columnCheck->num_rows > 0;
    
    $columnCheck = $conn->query("SHOW COLUMNS FROM order_items LIKE 'variant_id'");
    $hasVariantId = $columnCheck && $columnCheck->num_rows > 0;
    
    // Build query based on available columns
    $selectFields = "product_id, quantity";
    if ($hasSize) $selectFields .= ", size";
    if ($hasColor) $selectFields .= ", color";
    if ($hasVariantId) $selectFields .= ", variant_id";
    
    // Get order items
    $itemsQuery = "SELECT $selectFields FROM order_items WHERE order_id = ?";
    $stmt = $conn->prepare($itemsQuery);
    $stmt->bind_param("i", $orderId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $addedItems = [];
    $failedItems = [];
    
    while ($item = $result->fetch_assoc()) {
        // Check if product exists and is available
        $productCheck = $conn->prepare("SELECT id, name, stock_quantity, status FROM products WHERE id = ? AND status = 'active'");
        $productCheck->bind_param("i", $item['product_id']);
        $productCheck->execute();
        $product = $productCheck->get_result()->fetch_assoc();
        
        if (!$product) {
            $failedItems[] = [
                'product_id' => $item['product_id'],
                'reason' => 'Product not available'
            ];
            continue;
        }
        
        // Check stock
        if ($product['stock_quantity'] < $item['quantity']) {
            $failedItems[] = [
                'product_id' => $item['product_id'],
                'product_name' => $product['name'],
                'reason' => 'Insufficient stock'
            ];
            continue;
        }
        
        // Get product price
        $priceQuery = $conn->prepare("SELECT price, sale_price FROM products WHERE id = ?");
        $priceQuery->bind_param("i", $item['product_id']);
        $priceQuery->execute();
        $priceResult = $priceQuery->get_result()->fetch_assoc();
        $price = $priceResult['sale_price'] ?? $priceResult['price'] ?? 0;
        
        // Get size, color, variant_id safely
        $size = ($hasSize && isset($item['size'])) ? $item['size'] : null;
        $color = ($hasColor && isset($item['color'])) ? $item['color'] : null;
        $variantId = ($hasVariantId && isset($item['variant_id'])) ? $item['variant_id'] : null;
        
        // Check if item already in cart
        // Build cart check query based on available columns
        if ($hasSize && $hasColor) {
            $cartCheck = $conn->prepare("
                SELECT id, quantity FROM cart 
                WHERE user_id = ? AND product_id = ? 
                AND (size = ? OR (size IS NULL AND ? IS NULL))
                AND (color = ? OR (color IS NULL AND ? IS NULL))
            ");
            $cartCheck->bind_param("iiss", $userId, $item['product_id'], $size, $size, $color, $color);
        } elseif ($hasSize) {
            $cartCheck = $conn->prepare("
                SELECT id, quantity FROM cart 
                WHERE user_id = ? AND product_id = ? 
                AND (size = ? OR (size IS NULL AND ? IS NULL))
            ");
            $cartCheck->bind_param("iiss", $userId, $item['product_id'], $size, $size);
        } elseif ($hasColor) {
            $cartCheck = $conn->prepare("
                SELECT id, quantity FROM cart 
                WHERE user_id = ? AND product_id = ? 
                AND (color = ? OR (color IS NULL AND ? IS NULL))
            ");
            $cartCheck->bind_param("iiss", $userId, $item['product_id'], $color, $color);
        } else {
            $cartCheck = $conn->prepare("
                SELECT id, quantity FROM cart 
                WHERE user_id = ? AND product_id = ?
            ");
            $cartCheck->bind_param("ii", $userId, $item['product_id']);
        }
        $cartCheck->execute();
        $cartItem = $cartCheck->get_result()->fetch_assoc();
        
        if ($cartItem) {
            // Update quantity
            $newQuantity = min($cartItem['quantity'] + $item['quantity'], $product['stock_quantity']);
            $updateCart = $conn->prepare("UPDATE cart SET quantity = ? WHERE id = ?");
            $updateCart->bind_param("ii", $newQuantity, $cartItem['id']);
            $updateCart->execute();
        } else {
            // Add to cart - check which columns exist in cart table
            $cartColumnCheck = $conn->query("SHOW COLUMNS FROM cart LIKE 'size'");
            $cartHasSize = $cartColumnCheck && $cartColumnCheck->num_rows > 0;
            
            $cartColumnCheck = $conn->query("SHOW COLUMNS FROM cart LIKE 'color'");
            $cartHasColor = $cartColumnCheck && $cartColumnCheck->num_rows > 0;
            
            $cartColumnCheck = $conn->query("SHOW COLUMNS FROM cart LIKE 'variant_id'");
            $cartHasVariantId = $cartColumnCheck && $cartColumnCheck->num_rows > 0;
            
            // Build insert query based on available cart columns
            if ($cartHasSize && $cartHasColor && $cartHasVariantId) {
                $addCart = $conn->prepare("
                    INSERT INTO cart (user_id, product_id, quantity, size, color, variant_id, price)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $addCart->bind_param("iiissid", $userId, $item['product_id'], $item['quantity'], $size, $color, $variantId, $price);
            } elseif ($cartHasSize && $cartHasColor) {
                $addCart = $conn->prepare("
                    INSERT INTO cart (user_id, product_id, quantity, size, color, price)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $addCart->bind_param("iiissd", $userId, $item['product_id'], $item['quantity'], $size, $color, $price);
            } elseif ($cartHasSize) {
                $addCart = $conn->prepare("
                    INSERT INTO cart (user_id, product_id, quantity, size, price)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $addCart->bind_param("iiisd", $userId, $item['product_id'], $item['quantity'], $size, $price);
            } elseif ($cartHasColor) {
                $addCart = $conn->prepare("
                    INSERT INTO cart (user_id, product_id, quantity, color, price)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $addCart->bind_param("iiisd", $userId, $item['product_id'], $item['quantity'], $color, $price);
            } else {
                $addCart = $conn->prepare("
                    INSERT INTO cart (user_id, product_id, quantity, price)
                    VALUES (?, ?, ?, ?)
                ");
                $addCart->bind_param("iiid", $userId, $item['product_id'], $item['quantity'], $price);
            }
            $addCart->execute();
        }
        
        $addedItems[] = [
            'product_id' => $item['product_id'],
            'product_name' => $product['name'],
            'quantity' => $item['quantity']
        ];
    }
    
    sendSuccess('Items added to cart successfully', [
        'added_items' => $addedItems,
        'failed_items' => $failedItems,
        'total_added' => count($addedItems),
        'total_failed' => count($failedItems)
    ]);
    
} catch (Exception $e) {
    sendError('Failed to re-order: ' . $e->getMessage());
}

