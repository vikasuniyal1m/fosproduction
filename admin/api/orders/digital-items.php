<?php
/**
 * List current user's digital product order items
 * GET /api/orders/digital-items.php
 * Use this to get valid order_item_id for download.php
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

$stmt = $conn->prepare("
    SELECT 
        oi.id as order_item_id,
        oi.order_id,
        oi.product_id,
        oi.quantity,
        p.name as product_name,
        o.order_number
    FROM order_items oi
    INNER JOIN products p ON oi.product_id = p.id
    INNER JOIN orders o ON oi.order_id = o.id
    WHERE o.user_id = ? AND p.is_digital = 1
    ORDER BY oi.id DESC
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();

$items = [];
while ($row = $result->fetch_assoc()) {
    $items[] = [
        'order_item_id' => (int) $row['order_item_id'],
        'order_id' => (int) $row['order_id'],
        'order_number' => $row['order_number'] ?? ('ORD' . str_pad($row['order_id'], 6, '0', STR_PAD_LEFT)),
        'product_id' => (int) $row['product_id'],
        'product_name' => $row['product_name'],
        'quantity' => (int) $row['quantity'],
    ];
}

sendSuccess('Digital order items.', [
    'items' => $items,
]);
