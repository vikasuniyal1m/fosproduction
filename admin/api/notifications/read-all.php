<?php
/**
 * Mark All Notifications as Read API
 * PUT /api/notifications/read-all.php
 * Marks all notifications as read for the authenticated user
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    sendError('Method not allowed', 405);
}

try {
    // Verify authentication (optional)
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $userId = $user['id'];
    
    // Get all unread notifications for user
    $getUnreadStmt = $conn->prepare("
        SELECT DISTINCT n.id 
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
    $getUnreadStmt->bind_param("ii", $userId, $userId);
    $getUnreadStmt->execute();
    $result = $getUnreadStmt->get_result();
    
    $markedCount = 0;
    $conn->begin_transaction();
    
    try {
        while ($row = $result->fetch_assoc()) {
            $notificationId = $row['id'];
            
            // Insert or update user_notifications
            $stmt = $conn->prepare("
                INSERT INTO user_notifications (user_id, notification_id, is_read, read_at) 
                VALUES (?, ?, 1, NOW())
                ON DUPLICATE KEY UPDATE is_read = 1, read_at = NOW()
            ");
            $stmt->bind_param("ii", $userId, $notificationId);
            $stmt->execute();
            $markedCount++;
        }
        
        $conn->commit();
        
        sendSuccess('All notifications marked as read', [
            'marked_count' => $markedCount
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    sendError('Failed to mark all notifications as read: ' . $e->getMessage());
}

?>

