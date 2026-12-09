<?php
/**
 * Get Unread Notification Count API
 * GET /api/notifications/unread-count.php
 * Returns the count of unread notifications for the authenticated user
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

try {
    // Check if user_notifications table exists
    $tableCheck = $conn->query("SHOW TABLES LIKE 'user_notifications'");
    
    if ($tableCheck->num_rows > 0) {
        // Count unread notifications
        $stmt = $conn->prepare("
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
        $stmt->bind_param("ii", $userId, $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $unreadCount = (int)$row['unread_count'];
    } else {
        // Fallback: count all notifications as unread if table doesn't exist
        $stmt = $conn->prepare("
            SELECT COUNT(*) as unread_count
            FROM notifications n
            WHERE n.status = 'sent' 
            AND (n.target_audience IN ('all', 'active_customers') OR n.user_id = ? OR n.user_id IS NULL)
        ");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $unreadCount = (int)$row['unread_count'];
    }
    
    sendSuccess('Unread count retrieved successfully', [
        'unread_count' => $unreadCount
    ]);
    
} catch (Exception $e) {
    sendError('Failed to get unread count: ' . $e->getMessage());
}

?>

