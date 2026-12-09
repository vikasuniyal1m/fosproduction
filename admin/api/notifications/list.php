<?php
/**
 * Get User Notifications API
 * GET /api/notifications/list.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';

$user = verifyAuth(true);

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : DEFAULT_PAGE;
$limit = isset($_GET['limit']) ? min(MAX_LIMIT, max(1, (int)$_GET['limit'])) : DEFAULT_LIMIT;
$unread_only = isset($_GET['unread_only']) && $_GET['unread_only'] === 'true';
$type = isset($_GET['type']) ? sanitizeInput($_GET['type']) : null;

$offset = ($page - 1) * $limit;

$hasUserNotifications = false;
$tableCheck = $conn->query("SHOW TABLES LIKE 'user_notifications'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    $hasUserNotifications = true;
}

$where = "(n.target_audience IN ('all', 'active_customers') OR n.user_id = ? OR n.user_id IS NULL)";
$params = [$user['id']];
$types = "i";

if ($type && in_array($type, ['orders', 'offers', 'payments', 'general'], true)) {
    $where .= " AND n.type = ?";
    $params[] = $type;
    $types .= "s";
}

if ($unread_only && $hasUserNotifications) {
    $where .= " AND (SELECT COUNT(*) FROM user_notifications WHERE notification_id = n.id AND user_id = ? AND is_read = 1) = 0";
    $params[] = $user['id'];
    $types .= "i";
}

$countSql = "SELECT COUNT(*) as total FROM notifications n WHERE status = 'sent' AND ($where)";
$countStmt = $conn->prepare($countSql);
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$total = (int)$countStmt->get_result()->fetch_assoc()['total'];

$sql = "SELECT n.* FROM notifications n 
        WHERE n.status = 'sent' AND ($where)
        ORDER BY n.created_at DESC
        LIMIT ? OFFSET ?";

$params[] = $limit;
$params[] = $offset;
$types .= "ii";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$readMap = [];
if ($hasUserNotifications) {
    $readStmt = $conn->prepare("SELECT notification_id, is_read FROM user_notifications WHERE user_id = ?");
    $readStmt->bind_param("i", $user['id']);
    $readStmt->execute();
    $readResult = $readStmt->get_result();
    while ($r = $readResult->fetch_assoc()) {
        $readMap[(int)$r['notification_id']] = (bool)$r['is_read'];
    }
}

function parseNotificationMetaData($message) {
    $data = [];
    if (!is_string($message) || !preg_match('/\{\{([^}]+)\}\}/', $message, $matches)) {
        return $data;
    }
    foreach (explode(',', $matches[1]) as $part) {
        $kv = explode(':', trim($part), 2);
        if (count($kv) !== 2) continue;
        $key = trim($kv[0]);
        $val = trim($kv[1]);
        if ($key === 'product_id' || $key === 'order_id') {
            $data[$key] = (int)$val;
        }
    }
    return $data;
}

$notifications = [];
while ($row = $result->fetch_assoc()) {
    $nid = (int)$row['id'];
    $notifications[] = [
        'id' => $nid,
        'title' => $row['title'],
        'message' => preg_replace('/\s*\{\{[^}]+\}\}\s*$/', '', $row['message']),
        'type' => $row['type'],
        'is_read' => $readMap[$nid] ?? false,
        'created_at' => $row['created_at'],
        'data' => parseNotificationMetaData($row['message']),
    ];
}

$unreadCount = 0;
if ($hasUserNotifications) {
    $unreadStmt = $conn->prepare("
        SELECT COUNT(DISTINCT n.id) as unread_count
        FROM notifications n
        WHERE n.status = 'sent'
        AND (n.target_audience IN ('all', 'active_customers') OR n.user_id = ? OR n.user_id IS NULL)
        AND NOT EXISTS (
            SELECT 1 FROM user_notifications un
            WHERE un.notification_id = n.id
            AND un.user_id = ?
            AND un.is_read = 1
        )
    ");
    $unreadStmt->bind_param("ii", $user['id'], $user['id']);
    $unreadStmt->execute();
    $unreadCount = (int)($unreadStmt->get_result()->fetch_assoc()['unread_count'] ?? 0);
} else {
    $unreadCount = $total;
}

sendSuccess('Notifications retrieved successfully', [
    'notifications' => $notifications,
    'unread_count' => $unreadCount,
    'pagination' => getPaginationData($page, $limit, $total)
]);
