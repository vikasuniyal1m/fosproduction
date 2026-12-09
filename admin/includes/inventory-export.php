<?php
include './admin-auth.php';
include './db.php';

// Set headers for download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=inventory_' . date('Y-m-d') . '.csv');

// Create output stream
$output = fopen('php://output', 'w');

// Add CSV headers
fputcsv($output, [
    'Product ID',
    'SKU',
    'Product Name',
    'Category',
    'Current Stock',
    'Stock Status',
    'Low Stock Threshold',
    'Price',
    'Status'
]);

// Build query based on filters
$where = "WHERE 1=1";

if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = $conn->real_escape_string($_GET['search']);
    $where .= " AND (p.name LIKE '%$search%' OR p.sku LIKE '%$search%')";
}

if (isset($_GET['category']) && !empty($_GET['category'])) {
    $category = intval($_GET['category']);
    $where .= " AND p.category_id = $category";
}

if (isset($_GET['stock']) && !empty($_GET['stock'])) {
    $stock = $_GET['stock'];
    if ($stock === 'in_stock') {
        $where .= " AND p.stock_quantity > 10";
    } elseif ($stock === 'low_stock') {
        $where .= " AND p.stock_quantity BETWEEN 1 AND 10";
    } elseif ($stock === 'out_of_stock') {
        $where .= " AND p.stock_quantity = 0";
    }
}

// Get inventory data
$sql = "SELECT p.*, c.name as category_name
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id 
        $where 
        ORDER BY p.stock_quantity ASC";

$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        // Determine stock status
        if ($row['stock_quantity'] == 0) {
            $stock_status = 'Out of Stock';
        } elseif ($row['stock_quantity'] <= 10) {
            $stock_status = 'Low Stock';
        } else {
            $stock_status = 'In Stock';
        }
        
        fputcsv($output, [
            $row['id'],
            $row['sku'],
            $row['name'],
            $row['category_name'] ?: 'Uncategorized',
            $row['stock_quantity'],
            $stock_status,
            $row['low_stock_threshold'],
            number_format($row['price'], 2),
            ucfirst($row['status'])
        ]);
    }
} else {
    fputcsv($output, ['No data found']);
}

fclose($output);
exit;
?>