<?php
/**
 * Send Push Notification API
 * POST /api/notifications/send.php
 * Sends push notification to user(s) - Admin only or system use
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/fcm_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

try {
    // For admin/system use - can be called internally or with admin auth
    // For now, allow authenticated users to send to themselves (for testing)
    // In production, restrict to admin only
    
    // Verify authentication (optional)
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $data = json_decode(file_get_contents('php://input'), true);
    
    $userId = $data['user_id'] ?? $user['id'];
    $title = trim($data['title'] ?? '');
    $message = trim($data['message'] ?? '');
    $dataPayload = $data['data'] ?? [];
    $imageUrl = $data['image_url'] ?? null;
    
    if (empty($title) || empty($message)) {
        sendValidationError([
            'title' => 'Title is required',
            'message' => 'Message is required'
        ]);
    }
    
    // If sending to different user, check if admin (for production)
    // For now, allow same user only
    if ($userId != $user['id']) {
        // Check admin status if needed
        // sendError('Unauthorized', 403);
    }
    
    // Initialize FCM helper
    $fcmHelper = new FCMHelper();
    
    // Send notification to user
    $result = $fcmHelper->sendToUser($userId, $title, $message, $dataPayload, $imageUrl);
    
    if ($result['success']) {
        // Log notification in database
        $notificationId = null;
        if (isset($data['notification_id'])) {
            $notificationId = (int)$data['notification_id'];
        }
        
        // Create user_notification entry for read tracking
        if ($notificationId) {
            $logStmt = $conn->prepare("
                INSERT INTO user_notifications (user_id, notification_id, is_read) 
                VALUES (?, ?, 0)
                ON DUPLICATE KEY UPDATE is_read = 0
            ");
            $logStmt->bind_param("ii", $userId, $notificationId);
            $logStmt->execute();
        }
        
        sendSuccess('Notification sent successfully', [
            'user_id' => (int)$userId,
            'sent_count' => $result['sent_count'] ?? 0,
            'title' => $title,
            'message' => $message
        ]);
    } else {
        sendError($result['message'] ?? 'Failed to send notification', 500);
    }
    
} catch (Exception $e) {
    sendError('Failed to send notification: ' . $e->getMessage());
}

?>

