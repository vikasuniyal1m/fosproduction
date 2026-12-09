<?php
include 'admin-auth.php';
include 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$updateType = $_POST['updateType'] ?? '';
$stockValue = intval($_POST['stockValue'] ?? 0);
$applyTo = $_POST['applyTo'] ?? '';
$category = $_POST['category'] ?? '';

try {
    // Build WHERE clause based on filters
    $where = "WHERE 1=1";
    
    if ($applyTo === 'category' && !empty($category)) {
        $where .= " AND category_id = " . intval($category);
    } elseif ($applyTo === 'low_stock') {
        $where .= " AND stock_quantity BETWEEN 1 AND 10";
    } elseif ($applyTo === 'out_of_stock') {
        $where .= " AND stock_quantity = 0";
    }
    
    // Build update query based on type
    if ($updateType === 'set') {
        $sql = "UPDATE products SET stock_quantity = $stockValue, updated_at = NOW() $where";
    } elseif ($updateType === 'increase') {
        $sql = "UPDATE products SET stock_quantity = stock_quantity + $stockValue, updated_at = NOW() $where";
    } elseif ($updateType === 'decrease') {
        $sql = "UPDATE products SET stock_quantity = GREATEST(0, stock_quantity - $stockValue), updated_at = NOW() $where";
    } else {
        throw new Exception('Invalid update type');
    }
    
    $result = $conn->query($sql);
    
    if ($result) {
        $affected_rows = $conn->affected_rows;
        echo json_encode([
            'success' => true,
            'message' => "Successfully updated stock for $affected_rows products"
        ]);
    } else {
        throw new Exception('Database error: ' . $conn->error);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>