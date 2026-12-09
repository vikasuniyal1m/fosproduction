<?php
/**
 * Get User Orders API
 * GET /api/orders/list.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/image_helper.php';

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}

$userId = $user['id'];

// Get pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit = isset($_GET['limit']) ? min(100, max(1, (int)$_GET['limit'])) : 20;
$offset = ($page - 1) * $limit;

// Get orders
$stmt = $conn->prepare("
    SELECT 
        id,
        order_number,
        status,
        total_amount,
        payment_status,
        order_notes,
        created_at,
        updated_at
    FROM orders
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT ? OFFSET ?
");

$stmt->bind_param("iii", $userId, $limit, $offset);
$stmt->execute();
$result = $stmt->get_result();

$orders = [];
while ($row = $result->fetch_assoc()) {
    $orderId = (int)$row['id'];
    
    // Check if this order has any digital product (for "Digital" badge on card)
    $digitalCheck = $conn->prepare("SELECT 1 FROM order_items oi INNER JOIN products p ON oi.product_id = p.id WHERE oi.order_id = ? AND p.is_digital = 1 LIMIT 1");
    $digitalCheck->bind_param("i", $orderId);
    $digitalCheck->execute();
    $hasDigital = $digitalCheck->get_result()->num_rows > 0;

    // Get order items
    $itemsStmt = $conn->prepare("
        SELECT 
            oi.*,
            p.name as product_name,
            COALESCE(p.is_digital, 0) as is_digital,
            (SELECT image_url FROM product_images WHERE product_id = p.id LIMIT 1) as product_image
        FROM order_items oi
        INNER JOIN products p ON oi.product_id = p.id
        WHERE oi.order_id = ?
        LIMIT 3
    ");
    $itemsStmt->bind_param("i", $orderId);
    $itemsStmt->execute();
    $itemsResult = $itemsStmt->get_result();
    
    $items = [];
    while ($item = $itemsResult->fetch_assoc()) {
        $imageUrl = '';
        if (!empty($item['product_image'])) {
            $imageUrl = getVerifiedImageUrl($item['product_image']);
        }
        
        $items[] = [
            'id' => (int)$item['id'],
            'product_id' => (int)$item['product_id'],
            'product_name' => $item['product_name'],
            'quantity' => (int)$item['quantity'],
            'price' => floatval($item['price']),
            'image' => $imageUrl,
            'is_digital' => (int)($item['is_digital'] ?? 0) === 1,
        ];
    }
    
    $orders[] = [
        'id' => $orderId,
        'order_number' => $row['order_number'] ?? 'ORD' . str_pad($orderId, 6, '0', STR_PAD_LEFT),
        'status' => $row['status'] ?? 'pending',
        'total_amount' => floatval($row['total_amount']),
        'payment_status' => $row['payment_status'] ?? 'pending',
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
        'order_notes' => $row['order_notes'] ?? null,
        'items' => $items,
        'has_digital' => $hasDigital,
    ];
}

// Get total count
$countStmt = $conn->prepare("SELECT COUNT(*) as total FROM orders WHERE user_id = ?");
$countStmt->bind_param("i", $userId);
$countStmt->execute();
$countResult = $countStmt->get_result();
$total = $countResult->fetch_assoc()['total'];

sendSuccess('Orders retrieved successfully', [
    'orders' => $orders,
    'pagination' => [
        'current_page' => $page,
        'per_page' => $limit,
        'total' => (int)$total,
        'total_pages' => (int)ceil($total / $limit),
    ]
]);

?>

