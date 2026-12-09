<?php
/**
 * Return Order API
 * POST /api/orders/return.php
 * Returns a delivered order with reason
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
    $reason = securityCleanText($data['reason'] ?? '', 500) ?? '';
    
    if (!$orderId) {
        sendValidationError(['order_id' => 'Order ID is required']);
    }
    
    if (empty($reason)) {
        sendValidationError(['reason' => 'Return reason is required']);
    }
    
    // Get order
    $orderCheck = $conn->prepare("SELECT id, status, payment_status, payment_method FROM orders WHERE id = ? AND user_id = ?");
    $orderCheck->bind_param("ii", $orderId, $userId);
    $orderCheck->execute();
    $order = $orderCheck->get_result()->fetch_assoc();
    
    if (!$order) {
        sendNotFound('Order not found');
    }
    
    // Check if order can be returned (only delivered orders)
    $currentStatus = $order['status'];
    
    if ($currentStatus !== 'delivered') {
        sendError('Order cannot be returned. Only delivered orders can be returned.', 400);
    }
    
    // Check if already returned
    // Note: We'll use 'refunded' status for returned orders, or you can add 'returned' to ENUM
    // For now, we'll check if return_reason is already set
    $checkReturn = $conn->prepare("SELECT return_reason FROM orders WHERE id = ? AND return_reason IS NOT NULL");
    $checkReturn->bind_param("i", $orderId);
    $checkReturn->execute();
    if ($checkReturn->get_result()->num_rows > 0) {
        sendError('Return request already submitted for this order', 400);
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Update order with return reason
        // Note: Status remains 'delivered' but we track return request
        // You can change status to 'returned' if you add it to ENUM
        $updateOrder = $conn->prepare("
            UPDATE orders 
            SET return_reason = ?,
                returned_at = NOW(),
                updated_at = NOW()
            WHERE id = ? AND user_id = ?
        ");
        $updateOrder->bind_param("sii", $reason, $orderId, $userId);
        $updateOrder->execute();
        
        // If payment was made, mark payment as refunded (pending refund processing)
        if ($order['payment_status'] === 'paid') {
            $updatePayment = $conn->prepare("
                UPDATE orders 
                SET payment_status = 'refunded'
                WHERE id = ? AND user_id = ?
            ");
            $updatePayment->bind_param("ii", $orderId, $userId);
            $updatePayment->execute();
        }
        
        // Commit transaction
        $conn->commit();
        
        // Send return request notification (Push, Email, SMS)
        if (defined('NOTIFICATIONS_ENABLED') && NOTIFICATIONS_ENABLED) {
            try {
                require_once __DIR__ . '/../helpers/notification_service.php';
                
                // Get order and user details
                $orderQuery = "SELECT o.*, u.email, u.phone, u.name 
                              FROM orders o 
                              JOIN users u ON o.user_id = u.id 
                              WHERE o.id = ?";
                $orderStmt = $conn->prepare($orderQuery);
                $orderStmt->bind_param("i", $orderId);
                $orderStmt->execute();
                $orderResult = $orderStmt->get_result();
                $orderData = $orderResult->fetch_assoc();
                
                if ($orderData) {
                    $notificationService = new NotificationService();
                    $notificationService->sendOrderStatusUpdate(
                        $userId,
                        $orderData['email'] ?? '',
                        $orderData['phone'] ?? '',
                        $orderData['name'] ?? 'Customer',
                        $orderData,
                        'return_requested'
                    );
                }
            } catch (Exception $e) {
                // Log error but don't fail the return request
                error_log('Failed to send return request notifications: ' . $e->getMessage());
            }
        }
        
        sendSuccess('Return request submitted successfully', [
            'order_id' => $orderId,
            'return_reason' => $reason,
            'returned_at' => date('Y-m-d H:i:s'),
            'message' => 'Your return request has been submitted. We will process it shortly.'
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    sendError('Failed to submit return request: ' . $e->getMessage());
}

?>

