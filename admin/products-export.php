<?php 
include './includes/admin-auth.php';
include './includes/db.php';

// Set headers for download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=products_' . date('Y-m-d') . '.csv');

// Create output stream
$output = fopen('php://output', 'w');

// Add CSV headers
fputcsv($output, [
    'ID',
    'SKU',
    'Name',
    'Description',
    'Short Description',
    'Price',
    'Sale Price',
    'Cost Price',
    'Stock Quantity',
    'Low Stock Threshold',
    'Category ID',
    'Status',
    'Featured',
    'Meta Title',
    'Meta Description'
]);

// Build query based on filters
$where = "WHERE 1=1";

if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = $conn->real_escape_string($_GET['search']);
    $where .= " AND (p.name LIKE '%$search%' OR p.sku LIKE '%$search%')";
}

if (isset($_GET['status']) && !empty($_GET['status'])) {
    $status = $conn->real_escape_string($_GET['status']);
    $where .= " AND p.status = '$status'";
}

if (isset($_GET['category']) && !empty($_GET['category'])) {
    $category = intval($_GET['category']);
    $where .= " AND p.category_id = $category";
}

// Stock filters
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

// Template download
if (isset($_GET['template']) && $_GET['template'] == 1) {
    header('Content-Disposition: attachment; filename=products_template.csv');
    fputcsv($output, [
        'sku',
        'name',
        'description',
        'short_description',
        'price',
        'sale_price',
        'cost_price',
        'stock_quantity',
        'low_stock_threshold',
        'category_id',
        'status',
        'featured',
        'meta_title',
        'meta_description'
    ]);
    
    // Add example row
    fputcsv($output, [
        'PROD-001',
        'Sample Product',
        'Full product description',
        'Short description',
        '99.99',
        '79.99',
        '50.00',
        '100',
        '10',
        '1',
        'active',
        '1',
        'Sample Meta Title',
        'Sample meta description'
    ]);
    exit;
}

// Get products data
$sql = "SELECT p.*, c.name as category_name 
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id 
        $where 
        ORDER BY p.id ASC";

$result = $conn->query($sql);

while ($row = $result->fetch_assoc()) {
    fputcsv($output, [
        $row['id'],
        $row['sku'],
        $row['name'],
        $row['description'],
        $row['short_description'],
        $row['price'],
        $row['sale_price'],
        $row['cost_price'],
        $row['stock_quantity'],
        $row['low_stock_threshold'],
        $row['category_id'],
        $row['status'],
        $row['featured'],
        $row['meta_title'],
        $row['meta_description']
    ]);
}

fclose($output);
exit;
?>