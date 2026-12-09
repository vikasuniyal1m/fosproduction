<?php
// includes/export-reports.php
session_start();
require_once 'db.php';

if (!isset($_SESSION['admin_logged_in'])) {
    header('Location: ../products-list.php');
    exit;
}

$start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$end_date = $_GET['end_date'] ?? date('Y-m-d');

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=reports_export_' . date('Y-m-d') . '.csv');

$output = fopen('php://output', 'w');

// Add CSV headers
fputcsv($output, [
    'Report Type',
    'Metric',
    'Value',
    'Date Range',
    'Generated On'
]);

// Sales Data
$sales_data = $conn->query("
    SELECT 
        SUM(total_amount) as total_revenue,
        COUNT(*) as total_orders,
        AVG(total_amount) as avg_order_value
    FROM orders 
    WHERE status = 'delivered' 
    AND order_date BETWEEN '$start_date' AND '$end_date 23:59:59'
")->fetch_assoc();

fputcsv($output, ['Sales', 'Total Revenue', '$' . number_format($sales_data['total_revenue'] ?? 0, 2), "$start_date to $end_date", date('Y-m-d H:i:s')]);
fputcsv($output, ['Sales', 'Total Orders', $sales_data['total_orders'] ?? 0, "$start_date to $end_date", date('Y-m-d H:i:s')]);
fputcsv($output, ['Sales', 'Average Order Value', '$' . number_format($sales_data['avg_order_value'] ?? 0, 2), "$start_date to $end_date", date('Y-m-d H:i:s')]);

// Inventory Data
$inventory_data = $conn->query("
    SELECT 
        COUNT(*) as total_products,
        SUM(CASE WHEN stock_quantity = 0 THEN 1 ELSE 0 END) as out_of_stock,
        SUM(CASE WHEN stock_quantity > 0 AND stock_quantity <= low_stock_threshold THEN 1 ELSE 0 END) as low_stock
    FROM products
    WHERE status = 'active'
")->fetch_assoc();

fputcsv($output, ['Inventory', 'Total Products', $inventory_data['total_products'] ?? 0, 'Current', date('Y-m-d H:i:s')]);
fputcsv($output, ['Inventory', 'Out of Stock', $inventory_data['out_of_stock'] ?? 0, 'Current', date('Y-m-d H:i:s')]);
fputcsv($output, ['Inventory', 'Low Stock', $inventory_data['low_stock'] ?? 0, 'Current', date('Y-m-d H:i:s')]);

fclose($output);
exit;
?>