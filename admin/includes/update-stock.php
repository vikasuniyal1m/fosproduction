<?php
include 'admin-auth.php';
include 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$product_id = intval($_POST['product_id'] ?? 0);
$new_stock = intval($_POST['new_stock'] ?? 0);
$reason = $_POST['reason'] ?? '';

if ($product_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid product ID']);
    exit;
}

if ($new_stock < 0) {
    echo json_encode(['success' => false, 'message' => 'Stock quantity cannot be negative']);
    exit;
}

try {
    // Get current stock for logging
    $current_sql = "SELECT stock_quantity, name FROM products WHERE id = ?";
    $stmt = $conn->prepare($current_sql);
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    
    if (!$product) {
        throw new Exception('Product not found');
    }
    
    $old_stock = $product['stock_quantity'];
    $product_name = $product['name'];
    
    // Update stock
    $update_sql = "UPDATE products SET stock_quantity = ?, updated_at = NOW() WHERE id = ?";
    $stmt = $conn->prepare($update_sql);
    $stmt->bind_param("ii", $new_stock, $product_id);
    
    if ($stmt->execute()) {
        // Log the inventory change
        $log_sql = "INSERT INTO inventory_logs (product_id, old_stock, new_stock, change_type, reason, created_by, created_at) 
                   VALUES (?, ?, ?, 'adjustment', ?, ?, NOW())";
        $log_stmt = $conn->prepare($log_sql);
        $change_type = $new_stock > $old_stock ? 'in' : ($new_stock < $old_stock ? 'out' : 'adjustment');
        $admin_id = $_SESSION['admin_id'] ?? 1;
        $log_stmt->bind_param("iiisi", $product_id, $old_stock, $new_stock, $reason, $admin_id);
        $log_stmt->execute();
        
        echo json_encode([
            'success' => true,
            'message' => "Stock updated successfully for '$product_name' (from $old_stock to $new_stock)"
        ]);
    } else {
        throw new Exception('Failed to update stock: ' . $stmt->error);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>