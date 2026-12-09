<?php
/**
 * In-app notifications (DB only — no Firebase).
 * Used by polling on the mobile app.
 */

/**
 * Broadcast to all app users (shows in notifications list + polling alert).
 *
 * @return int|null Notification id
 */
function createBroadcastNotification(
    mysqli $conn,
    string $title,
    string $message,
    string $type = 'general'
) {
    $tableCheck = $conn->query("SHOW TABLES LIKE 'notifications'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        return null;
    }

    $status = 'sent';
    $audience = 'all';

    $stmt = $conn->prepare(
        "INSERT INTO notifications (title, message, type, status, target_audience, user_id, created_at)
         VALUES (?, ?, ?, ?, ?, NULL, NOW())"
    );
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('sssss', $title, $message, $type, $status, $audience);
    if (!$stmt->execute()) {
        $stmt->close();
        return null;
    }

    $notificationId = (int) $conn->insert_id;
    $stmt->close();

    return $notificationId > 0 ? $notificationId : null;
}

/**
 * Create a user-specific in-app notification.
 *
 * @return int|null Notification id
 */
function createInAppNotification(
    mysqli $conn,
    int $userId,
    string $title,
    string $message,
    string $type = 'orders'
) {
    $tableCheck = $conn->query("SHOW TABLES LIKE 'notifications'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        return null;
    }

    $status = 'sent';
    $audience = 'user';

    $stmt = $conn->prepare(
        "INSERT INTO notifications (title, message, type, status, target_audience, user_id, created_at)
         VALUES (?, ?, ?, ?, ?, ?, NOW())"
    );
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('sssssi', $title, $message, $type, $status, $audience, $userId);
    if (!$stmt->execute()) {
        $stmt->close();
        return null;
    }

    $notificationId = (int) $conn->insert_id;
    $stmt->close();

    $userTable = $conn->query("SHOW TABLES LIKE 'user_notifications'");
    if ($userTable && $userTable->num_rows > 0 && $notificationId > 0) {
        $userStmt = $conn->prepare(
            "INSERT INTO user_notifications (user_id, notification_id, is_read)
             VALUES (?, ?, 0)
             ON DUPLICATE KEY UPDATE is_read = 0"
        );
        if ($userStmt) {
            $userStmt->bind_param('ii', $userId, $notificationId);
            $userStmt->execute();
            $userStmt->close();
        }
    }

    return $notificationId > 0 ? $notificationId : null;
}

/**
 * Append machine-readable metadata for the mobile app (stripped in list API).
 */
function appendNotificationMeta(string $message, array $meta): string
{
    $parts = [];
    foreach ($meta as $key => $value) {
        if ($value === null || $value === '') {
            continue;
        }
        $parts[] = $key . ':' . $value;
    }
    if (empty($parts)) {
        return $message;
    }
    return rtrim($message) . ' {{' . implode(',', $parts) . '}}';
}

/**
 * Order placed — in-app notification for polling clients.
 */
function notifyOrderPlaced(mysqli $conn, int $userId, array $order): void
{
    $orderNumber = $order['order_number'] ?? ('ORD' . ($order['id'] ?? ''));
    $total = number_format((float) ($order['total_amount'] ?? 0), 2);
    $title = 'Order Confirmed!';
    $message = "Your order #{$orderNumber} for \${$total} has been placed successfully.";
    $orderId = (int) ($order['id'] ?? 0);
    if ($orderId > 0) {
        $message = appendNotificationMeta($message, ['order_id' => $orderId]);
    }

    createInAppNotification($conn, $userId, $title, $message, 'orders');
}

/**
 * New product published — notify all users.
 */
function notifyNewProduct(
    mysqli $conn,
    int $productId,
    string $productName,
    bool $isDigital = false,
    bool $isFeatured = false
): void {
    if ($productId <= 0 || trim($productName) === '') {
        return;
    }

    $title = $isFeatured ? '⭐ Featured product just dropped!' : '🛍️ New product available!';
    $kind = $isDigital ? 'digital product' : 'product';
    $message = "Just added: {$productName}. Tap to view this new {$kind} in the store.";
    $message = appendNotificationMeta($message, ['product_id' => $productId]);

    createBroadcastNotification($conn, $title, $message, 'offers');
}

/**
 * Generic store event — flash sale, offer, announcement, etc.
 */
function notifyStoreEvent(
    mysqli $conn,
    string $title,
    string $message,
    string $type = 'general'
): void {
    createBroadcastNotification($conn, $title, $message, $type);
}
