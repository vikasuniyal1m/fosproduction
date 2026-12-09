<?php
include './includes/admin-auth.php';
include './includes/db.php';

// Set headers for CSV download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=orders_export_' . date('Y-m-d') . '.csv');

// Create output stream
$output = fopen('php://output', 'w');

// Add CSV headers
fputcsv($output, [
    'Order ID',
    'Order Number', 
    'Customer Name',
    'Customer Email',
    'Order Date',
    'Total Amount',
    'Status',
    'Payment Status',
    'Payment Method',
    'Shipping Cost',
    'Tax Amount',
    'Discount Amount',
    'Tracking Number'
]);

// Build query based on filters
$where_conditions = [];
$params = [];
$types = '';

if(isset($_GET['status']) && !empty($_GET['status'])) {
    $where_conditions[] = "o.status = ?";
    $params[] = $_GET['status'];
    $types .= 's';
}

if(isset($_GET['payment_status']) && !empty($_GET['payment_status'])) {
    $where_conditions[] = "o.payment_status = ?";
    $params[] = $_GET['payment_status'];
    $types .= 's';
}

if(isset($_GET['search']) && !empty($_GET['search'])) {
    $search = $_GET['search'];
    $where_conditions[] = "(o.order_number LIKE ? OR u.name LIKE ? OR u.email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $types .= 'sss';
}

$where_sql = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get orders data
$orders_sql = "
    SELECT o.*, u.name as customer_name, u.email as customer_email
    FROM orders o 
    JOIN users u ON o.user_id = u.id
    $where_sql
    ORDER BY o.order_date DESC
";

$stmt = $conn->prepare($orders_sql);
if(!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$orders = $stmt->get_result();

// Output data rows
while($order = $orders->fetch_assoc()) {
    fputcsv($output, [
        $order['id'],
        $order['order_number'],
        $order['customer_name'],
        $order['customer_email'],
        $order['order_date'],
        $order['total_amount'],
        $order['status'],
        $order['payment_status'],
        $order['payment_method'] ?? 'N/A',
        $order['shipping_cost'],
        $order['tax_amount'],
        $order['discount_amount'],
        $order['tracking_number'] ?? ''
    ]);
}

fclose($output);
exit;