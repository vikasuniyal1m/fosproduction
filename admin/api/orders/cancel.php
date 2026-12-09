<?php
/**
 * Cancel Order API
 * POST /api/orders/cancel.php
 * Cancels an order with reason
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
        sendValidationError(['reason' => 'Cancel reason is required']);
    }
    
    // Get order
    $orderCheck = $conn->prepare("SELECT id, status, payment_status, payment_method FROM orders WHERE id = ? AND user_id = ?");
    $orderCheck->bind_param("ii", $orderId, $userId);
    $orderCheck->execute();
    $order = $orderCheck->get_result()->fetch_assoc();
    
    if (!$order) {
        sendNotFound('Order not found');
    }
    
    // Check if order can be cancelled
    $currentStatus = strtolower(trim($order['status'] ?? ''));
    $cancellableStatuses = ['pending', 'confirmed', 'processing'];
    
    // Log for debugging
    error_log("Cancel Order - Order ID: $orderId, Current Status: $currentStatus, User ID: $userId");
    
    if (!in_array($currentStatus, $cancellableStatuses)) {
        error_log("Cancel Order - Status check failed. Status: $currentStatus, Allowed: " . implode(', ', $cancellableStatuses));
        sendError('Order cannot be cancelled. Only pending, confirmed, or processing orders can be cancelled. Current status: ' . $currentStatus, 400);
    }
    
    // Check if already cancelled
    if ($currentStatus === 'cancelled') {
        sendError('Order is already cancelled', 400);
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Build update query - try to include cancel_reason and cancelled_at if columns exist
        // Use a simpler approach: try to update with cancel_reason, catch error if column doesn't exist
        $updateQuery = "UPDATE orders SET status = 'cancelled', updated_at = NOW()";
        $params = [];
        $types = '';
        
        // Try to add cancel_reason if column exists (check first)
        $checkCancelReason = $conn->query("
            SELECT COUNT(*) as count 
            FROM INFORMATION_SCHEMA.COLUMNS 
            WHERE TABLE_SCHEMA = DATABASE() 
            AND TABLE_NAME = 'orders' 
            AND COLUMN_NAME = 'cancel_reason'
        ");
        $hasCancelReason = $checkCancelReason->fetch_assoc()['count'] > 0;
        
        if ($hasCancelReason) {
            $updateQuery .= ", cancel_reason = ?";
            $params[] = $reason;
            $types .= 's';
        }
        
        // Try to add cancelled_at if column exists
        $checkCancelledAt = $conn->query("
            SELECT COUNT(*) as count 
            FROM INFORMATION_SCHEMA.COLUMNS 
            WHERE TABLE_SCHEMA = DATABASE() 
            AND TABLE_NAME = 'orders' 
            AND COLUMN_NAME = 'cancelled_at'
        ");
        $hasCancelledAt = $checkCancelledAt->fetch_assoc()['count'] > 0;
        
        if ($hasCancelledAt) {
            $updateQuery .= ", cancelled_at = NOW()";
        }
        
        $updateQuery .= " WHERE id = ? AND user_id = ?";
        $params[] = $orderId;
        $params[] = $userId;
        $types .= 'ii';
        
        $updateOrder = $conn->prepare($updateQuery);
        if (!empty($params)) {
            $updateOrder->bind_param($types, ...$params);
        }
        
    $updateOrder->execute();
    
    $affectedRows = $updateOrder->affected_rows;
    error_log("Cancel Order - Update query executed. Affected rows: $affectedRows");
    
    if ($affectedRows === 0) {
        error_log("Cancel Order - No rows affected. Order ID: $orderId, User ID: $userId");
        throw new Exception('Failed to update order status. Order may not exist or already cancelled.');
    }
    
    error_log("Cancel Order - Order status updated successfully. Order ID: $orderId");
        
        // If payment was made, mark payment as refunded (or pending refund)
        if ($order['payment_status'] === 'paid') {
            $updatePayment = $conn->prepare("
                UPDATE orders 
                SET payment_status = 'refunded'
                WHERE id = ? AND user_id = ?
            ");
            $updatePayment->bind_param("ii", $orderId, $userId);
            $updatePayment->execute();
        }
        
        // Restore stock for order items
        $itemsQuery = "SELECT product_id, quantity FROM order_items WHERE order_id = ?";
        $itemsStmt = $conn->prepare($itemsQuery);
        $itemsStmt->bind_param("i", $orderId);
        $itemsStmt->execute();
        $itemsResult = $itemsStmt->get_result();
        
        while ($item = $itemsResult->fetch_assoc()) {
            $restoreStock = $conn->prepare("
                UPDATE products 
                SET stock_quantity = stock_quantity + ?
                WHERE id = ?
            ");
            $restoreStock->bind_param("ii", $item['quantity'], $item['product_id']);
            $restoreStock->execute();
        }
        
        // Commit transaction
        $conn->commit();
        
        // Send order cancellation notification (Push, Email, SMS)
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
                        'cancelled'
                    );
                }
            } catch (Exception $e) {
                // Log error but don't fail the cancellation
                error_log('Failed to send cancellation notifications: ' . $e->getMessage());
            }
        }
        
        // Send success response
        $responseData = [
            'order_id' => (int)$orderId,
            'status' => 'cancelled',
            'cancel_reason' => $reason,
            'cancelled_at' => date('Y-m-d H:i:s')
        ];
        
        // Clear any output before sending response
        if (ob_get_level() > 0) {
            ob_clean();
        }
        
        sendSuccess('Order cancelled successfully', $responseData);
        
    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    // Log the full error for debugging
    error_log('Cancel Order Error: ' . $e->getMessage());
    error_log('Cancel Order Stack Trace: ' . $e->getTraceAsString());
    
    // Send user-friendly error message
    $errorMessage = 'Failed to cancel order: ' . $e->getMessage();
    sendError($errorMessage, null, 500);
}

?>

