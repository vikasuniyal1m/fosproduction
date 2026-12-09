<?php
include './includes/db.php';
include './includes/admin-auth.php';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=customers_' . date('Y-m-d') . '.csv');

$output = fopen('php://output', 'w');

// Add CSV headers
fputcsv($output, [
    'ID', 
    'Name', 
    'Email', 
    'Phone', 
    'Status', 
    'Join Date', 
    'Total Orders', 
    'Total Spent', 
    'Last Order'
]);

// Get filter parameters
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$order_filter = $_GET['order_filter'] ?? '';

// Build query (same as customers-search.php)
$where = "WHERE 1=1";
$params = [];
$types = '';

if (!empty($search)) {
    $where .= " AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term]);
    $types .= 'sss';
}

if (!empty($status)) {
    $where .= " AND u.status = ?";
    $params[] = $status;
    $types .= 's';
}

$order_join = "LEFT JOIN (
    SELECT user_id, COUNT(*) as order_count, SUM(total_amount) as total_spent, MAX(order_date) as last_order
    FROM orders 
    GROUP BY user_id
) o ON u.id = o.user_id";

if ($order_filter === 'with_orders') {
    $where .= " AND o.order_count > 0";
} elseif ($order_filter === 'no_orders') {
    $where .= " AND (o.order_count = 0 OR o.order_count IS NULL)";
}

$sql = "SELECT u.*, 
               COALESCE(o.order_count, 0) as order_count,
               COALESCE(o.total_spent, 0) as total_spent,
               o.last_order
        FROM users u 
        $order_join 
        $where 
        ORDER BY u.created_at DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

while($row = $result->fetch_assoc()) {
    fputcsv($output, [
        $row['id'],
        $row['name'],
        $row['email'],
        $row['phone'] ?? 'N/A',
        ucfirst($row['status']),
        date('Y-m-d', strtotime($row['created_at'])),
        $row['order_count'],
        number_format($row['total_spent'], 2),
        $row['last_order'] ? date('Y-m-d', strtotime($row['last_order'])) : 'Never'
    ]);
}

fclose($output);
exit;