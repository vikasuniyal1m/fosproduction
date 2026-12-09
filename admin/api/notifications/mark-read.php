<?php
/**
 * Mark Notification as Read API
 * PUT /api/notifications/mark-read.php
 * Marks a notification as read for the authenticated user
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
    
    $data = json_decode(file_get_contents('php://input'), true);
    $notificationId = intval($data['notification_id'] ?? 0);
    
    if (!$notificationId) {
        sendValidationError(['notification_id' => 'Notification ID is required']);
    }
    
    // Check if notification exists
    $checkStmt = $conn->prepare("SELECT id FROM notifications WHERE id = ?");
    $checkStmt->bind_param("i", $notificationId);
    $checkStmt->execute();
    $notification = $checkStmt->get_result()->fetch_assoc();
    
    if (!$notification) {
        sendNotFound('Notification not found');
    }
    
    // Insert or update user_notifications
    $stmt = $conn->prepare("
        INSERT INTO user_notifications (user_id, notification_id, is_read, read_at) 
        VALUES (?, ?, 1, NOW())
        ON DUPLICATE KEY UPDATE is_read = 1, read_at = NOW()
    ");
    $stmt->bind_param("ii", $userId, $notificationId);
    $stmt->execute();
    
    sendSuccess('Notification marked as read', [
        'notification_id' => $notificationId,
        'is_read' => true,
        'read_at' => date('Y-m-d H:i:s')
    ]);
    
} catch (Exception $e) {
    sendError('Failed to mark notification as read: ' . $e->getMessage());
}

?>

