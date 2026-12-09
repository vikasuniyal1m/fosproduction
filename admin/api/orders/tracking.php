<?php
/**
 * Get Order Tracking API
 * GET /api/orders/tracking.php?order_id={id}
 * Uses existing orders table for tracking
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

try {
    // Verify authentication (optional)
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $userId = $user['id'];
    
    $orderId = isset($_GET['order_id']) ? intval($_GET['order_id']) : 0;
    
    if (!$orderId) {
        sendValidationError(['order_id' => 'Order ID is required']);
    }
    
    // Get order with tracking info
    $orderQuery = "SELECT 
        id, order_number, status, tracking_number, 
        order_date, delivered_date, updated_at,
        payment_status, payment_method
    FROM orders 
    WHERE id = ? AND user_id = ?";
    $stmt = $conn->prepare($orderQuery);
    $stmt->bind_param("ii", $orderId, $userId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    
    if (!$order) {
        sendNotFound('Order not found');
    }
    
    // Build tracking history from order status changes
    $trackingHistory = [];
    $currentStatus = strtolower($order['status'] ?? 'pending');
    
    // Handle cancelled orders separately
    if ($currentStatus === 'cancelled') {
        $trackingHistory[] = [
            'status' => 'pending',
            'is_completed' => false,
            'is_current' => false,
            'date' => $order['order_date'] ?? $order['created_at'] ?? null
        ];
        $trackingHistory[] = [
            'status' => 'cancelled',
            'is_completed' => false,
            'is_current' => true,
            'date' => $order['updated_at'] ?? null
        ];
    } else {
        // Normal status flow
        $statusOrder = ['pending', 'confirmed', 'processing', 'shipped', 'delivered'];
        $currentIndex = array_search($currentStatus, $statusOrder);
        
        // If status not found in order, default to pending
        if ($currentIndex === false) {
            $currentIndex = 0;
            $currentStatus = 'pending';
        }
        
        // Add all statuses up to current
        foreach ($statusOrder as $index => $status) {
            if ($index <= $currentIndex) {
                $trackingHistory[] = [
                    'status' => $status,
                    'is_completed' => $index < $currentIndex,
                    'is_current' => $index == $currentIndex,
                    'date' => $index == 0 ? ($order['order_date'] ?? $order['created_at'] ?? null) : ($index == $currentIndex ? $order['updated_at'] : null)
                ];
            }
        }
    }
    
    sendSuccess('Tracking information retrieved successfully', [
        'order_id' => $orderId,
        'order_number' => $order['order_number'],
        'current_status' => $currentStatus,
        'tracking_number' => $order['tracking_number'],
        'tracking_history' => $trackingHistory,
        'is_delivered' => $currentStatus === 'delivered',
        'is_shipped' => in_array($currentStatus, ['shipped', 'delivered']),
        'delivered_date' => $order['delivered_date'],
        'order_date' => $order['order_date']
    ]);
    
} catch (Exception $e) {
    sendError('Failed to get tracking information: ' . $e->getMessage());
}

