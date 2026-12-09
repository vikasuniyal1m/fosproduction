<?php
include 'db.php';
header('Content-Type: application/json');

try {
    // Test basic connection
    if ($conn->connect_error) {
        throw new Exception('Connection failed: ' . $conn->connect_error);
    }
    
    // Test query
    $result = $conn->query("SELECT COUNT(*) as product_count FROM products");
    if (!$result) {
        throw new Exception('Query failed: ' . $conn->error);
    }
    
    $count = $result->fetch_assoc()['product_count'];
    
    echo json_encode([
        'success' => true,
        'message' => 'Database connection successful',
        'product_count' => $count,
        'server_info' => $conn->server_info
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>