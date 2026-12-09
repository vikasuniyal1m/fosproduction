<?php
/**
 * Delete User Account API
 * DELETE /api/user/delete-account.php
 * 
 * Permanently deletes user account and all associated data.
 * This endpoint complies with App Store requirements for account deletion.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

// Only allow DELETE method
if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    // Also allow POST for compatibility
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Method not allowed', null, 405);
    }
}

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}

$userId = $user['id'];

try {
    // Start transaction for data integrity
    $conn->begin_transaction();
    
    // Delete user-related data in order (respecting foreign key constraints)
    // Note: Some tables have ON DELETE CASCADE, but we'll delete explicitly for clarity
    
    // 1. Delete cart items
    $tableCheck = $conn->query("SHOW TABLES LIKE 'cart'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        $stmt = $conn->prepare("DELETE FROM cart WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
    }
    
    // 2. Delete wishlist items
    $tableCheck = $conn->query("SHOW TABLES LIKE 'wishlist'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        $stmt = $conn->prepare("DELETE FROM wishlist WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
    }
    
    // 3. Delete payment methods
    $tableCheck = $conn->query("SHOW TABLES LIKE 'user_payment_methods'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        $stmt = $conn->prepare("DELETE FROM user_payment_methods WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
    }
    
    // 4. Delete addresses (check if table exists)
    $tableCheck = $conn->query("SHOW TABLES LIKE 'user_addresses'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        $stmt = $conn->prepare("DELETE FROM user_addresses WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
    }
    
    // 5. Delete order items (if orders table exists)
    $tableCheck = $conn->query("SHOW TABLES LIKE 'order_items'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        // First get all order IDs for this user
        $orderStmt = $conn->prepare("SELECT id FROM orders WHERE user_id = ?");
        $orderStmt->bind_param("i", $userId);
        $orderStmt->execute();
        $orderResult = $orderStmt->get_result();
        
        // Delete order items for each order
        while ($order = $orderResult->fetch_assoc()) {
            $orderId = $order['id'];
            $itemStmt = $conn->prepare("DELETE FROM order_items WHERE order_id = ?");
            $itemStmt->bind_param("i", $orderId);
            $itemStmt->execute();
            $itemStmt->close();
        }
        $orderStmt->close();
    }
    
    // 6. Delete orders
    $tableCheck = $conn->query("SHOW TABLES LIKE 'orders'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        $stmt = $conn->prepare("DELETE FROM orders WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
    }
    
    // 7. Delete reviews (if table exists - optional, you might want to keep reviews)
    $tableCheck = $conn->query("SHOW TABLES LIKE 'reviews'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        // Check if reviews table has user_id column
        $columnCheck = $conn->query("SHOW COLUMNS FROM reviews LIKE 'user_id'");
        if ($columnCheck && $columnCheck->num_rows > 0) {
            $stmt = $conn->prepare("DELETE FROM reviews WHERE user_id = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
        }
    }
    
    // 8. Delete notifications (if table exists)
    $tableCheck = $conn->query("SHOW TABLES LIKE 'notifications'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        $columnCheck = $conn->query("SHOW COLUMNS FROM notifications LIKE 'user_id'");
        if ($columnCheck && $columnCheck->num_rows > 0) {
            $stmt = $conn->prepare("DELETE FROM notifications WHERE user_id = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
        }
    }
    
    // 9. Delete Stripe payment records (if table exists)
    $tableCheck = $conn->query("SHOW TABLES LIKE 'stripe_payments'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        $columnCheck = $conn->query("SHOW COLUMNS FROM stripe_payments LIKE 'user_id'");
        if ($columnCheck && $columnCheck->num_rows > 0) {
            $stmt = $conn->prepare("DELETE FROM stripe_payments WHERE user_id = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
        }
    }
    
    // 10. Finally, delete the user account
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
    $stmt->bind_param("i", $userId);
    
    if (!$stmt->execute()) {
        throw new Exception('Failed to delete user account: ' . $conn->error);
    }
    
    $stmt->close();
    
    // Commit transaction
    $conn->commit();
    
    // Return success response
    sendSuccess('Account deleted successfully', [
        'deleted_at' => date('Y-m-d H:i:s')
    ]);
    
} catch (Exception $e) {
    // Rollback transaction on error
    if ($conn->in_transaction) {
        $conn->rollback();
    }
    
    // Log error (in production, log to file instead of exposing to user)
    error_log('Account deletion error for user ' . $userId . ': ' . $e->getMessage());
    
    sendError('Failed to delete account. Please try again or contact support.', null, 500);
}

?>

