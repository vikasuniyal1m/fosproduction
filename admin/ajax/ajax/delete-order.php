<?php
include '../includes/admin-auth.php';
include '../includes/db.php';

header('Content-Type: application/json');

if($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

if(!isset($_GET['id']) || empty($_GET['id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Order ID required']);
    exit;
}

$order_id = (int)$_GET['id'];

try {
    // Start transaction
    $conn->begin_transaction();
    
    // Delete order items first
    $delete_items_sql = "DELETE FROM order_items WHERE order_id = ?";
    $stmt = $conn->prepare($delete_items_sql);
    $stmt->bind_param('i', $order_id);
    $stmt->execute();
    
    // Delete order
    $delete_order_sql = "DELETE FROM orders WHERE id = ?";
    $stmt = $conn->prepare($delete_order_sql);
    $stmt->bind_param('i', $order_id);
    $stmt->execute();
    
    // Commit transaction
    $conn->commit();
    
    echo json_encode(['success' => true, 'message' => 'Order deleted successfully']);
    
} catch(Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error deleting order: ' . $e->getMessage()]);
}
?>