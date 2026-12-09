<?php
/**
 * Check if the current user has purchased a digital product (paid order).
 *
 * Digital products:
 *   GET /api/orders/has_purchased.php?product_id={product_id}
 *
 * Watch faces (one face per purchase — order_notes stores watch_face_id):
 *   GET /api/orders/has_purchased.php?watch_face_id={face_id}&product_id={product_id}
 *
 * Returns: { "has_purchased": true|false, "order_item_id": int|null }
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

$user = verifyAuth(true); // require login — do not leak purchase state

$userId = $user['id'];

$productId = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;
$watchFaceId = isset($_GET['watch_face_id']) ? trim((string)$_GET['watch_face_id']) : '';

if ($watchFaceId !== '') {
    $needle = 'watch_face_id:' . $watchFaceId;

    if ($productId > 0) {
        $stmt = $conn->prepare("
            SELECT oi.id as order_item_id
            FROM order_items oi
            INNER JOIN orders o ON oi.order_id = o.id
            WHERE o.user_id = ?
              AND oi.product_id = ?
              AND LOWER(COALESCE(o.payment_status, '')) = 'paid'
              AND COALESCE(o.order_notes, '') LIKE ?
            LIMIT 1
        ");
        $like = '%' . $needle . '%';
        $stmt->bind_param("iis", $userId, $productId, $like);
    } else {
        $stmt = $conn->prepare("
            SELECT oi.id as order_item_id
            FROM order_items oi
            INNER JOIN orders o ON oi.order_id = o.id
            WHERE o.user_id = ?
              AND LOWER(COALESCE(o.payment_status, '')) = 'paid'
              AND COALESCE(o.order_notes, '') LIKE ?
            LIMIT 1
        ");
        $like = '%' . $needle . '%';
        $stmt->bind_param("is", $userId, $like);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        sendSuccess('OK', [
            'has_purchased' => true,
            'order_item_id' => (int)$row['order_item_id']
        ]);
    } else {
        sendSuccess('OK', [
            'has_purchased' => false,
            'order_item_id' => null
        ]);
    }
}

if ($productId <= 0) {
    sendError('Product ID or watch_face_id is required.', 400);
}

$stmt = $conn->prepare("
    SELECT oi.id as order_item_id
    FROM order_items oi
    INNER JOIN orders o ON oi.order_id = o.id
    WHERE oi.product_id = ? AND o.user_id = ? AND LOWER(COALESCE(o.payment_status, '')) = 'paid'
    LIMIT 1
");
$stmt->bind_param("ii", $productId, $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    sendSuccess('OK', [
        'has_purchased' => true,
        'order_item_id' => (int)$row['order_item_id']
    ]);
} else {
    sendSuccess('OK', [
        'has_purchased' => false,
        'order_item_id' => null
    ]);
}
