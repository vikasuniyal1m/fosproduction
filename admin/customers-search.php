<?php
include './includes/db.php';

$search = $_POST['search'] ?? '';
$status = $_POST['status'] ?? '';
$order_filter = $_POST['order_filter'] ?? '';
$limit = intval($_POST['limit'] ?? 10);
$page = intval($_POST['page'] ?? 1);
$offset = ($page - 1) * $limit;

// Build query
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

// Subquery for order filters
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

// Count total records
$count_sql = "SELECT COUNT(*) as total FROM users u $order_join $where";
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_records = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_records / $limit);

// Get customers data
$sql = "SELECT u.*, 
               COALESCE(o.order_count, 0) as order_count,
               COALESCE(o.total_spent, 0) as total_spent,
               o.last_order
        FROM users u 
        $order_join 
        $where 
        ORDER BY u.created_at DESC 
        LIMIT ? OFFSET ?";

$params[] = $limit;
$params[] = $offset;
$types .= 'ii';

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$html = '';
$sl = $offset + 1;

if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $avatar_text = strtoupper(substr($row['name'], 0, 1));
        $join_date = date('M j, Y', strtotime($row['created_at']));
        $last_order = $row['last_order'] ? date('M j, Y', strtotime($row['last_order'])) : 'Never';
        
        $status_class = 'status-' . $row['status'];
        $status_text = ucfirst($row['status']);
        
        $html .= '<tr>';
        $html .= '<td>' . $sl . '</td>';
        $html .= '<td>' . $join_date . '</td>';
        $html .= '<td>';
        $html .= '<div class="d-flex align-items-center gap-3">';
        $html .= '<div class="customer-avatar">' . $avatar_text . '</div>';
        $html .= '<div>';
        $html .= '<div class="fw-semibold customer-name-link" data-id="' . $row['id'] . '" title="Click to view profile">' . htmlspecialchars($row['name']) . '</div>';
        $html .= '<small class="text-muted">ID: ' . $row['id'] . '</small>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</td>';
        $html .= '<td>';
        $html .= '<div class="text-sm">' . htmlspecialchars($row['email']) . '</div>';
        $html .= '<small class="text-muted">' . ($row['phone'] ? htmlspecialchars($row['phone']) : 'No phone') . '</small>';
        $html .= '</td>';
        $html .= '<td class="text-center">';
        $html .= '<span class="fw-bold">' . $row['order_count'] . '</span>';
        $html .= '</td>';
        $html .= '<td class="text-center">';
        $html .= '<span class="fw-bold text-success">$' . number_format($row['total_spent'], 2) . '</span>';
        $html .= '</td>';
        $html .= '<td class="text-center">';
        $html .= '<small class="text-muted">' . $last_order . '</small>';
        $html .= '</td>';
        $html .= '<td class="text-center">';
        $html .= '<span class="status-badge ' . $status_class . '">' . $status_text . '</span>';
        $html .= '</td>';
        $html .= '<td class="text-center">';
        $html .= '<div class="d-flex justify-content-center gap-2">';
        
        if ($row['status'] === 'active') {
            // Active users: Show Deactivate button only
            $html .= '<button class="btn btn-sm btn-deactivate deactivate-customer" data-id="' . $row['id'] . '" data-name="' . htmlspecialchars($row['name']) . '" title="Deactivate Customer">';
            $html .= '<iconify-icon icon="mdi:account-cancel"></iconify-icon>';
            $html .= '</button>';
        } elseif ($row['status'] === 'inactive') {
            // Inactive users: Show Activate button only
            $html .= '<button class="btn btn-sm btn-activate activate-customer" data-id="' . $row['id'] . '" data-name="' . htmlspecialchars($row['name']) . '" title="Activate Customer">';
            $html .= '<iconify-icon icon="mdi:account-check"></iconify-icon>';
            $html .= '</button>';
        }
        
        $html .= '</div>';
        $html .= '</td>';
        $html .= '</tr>';
        $sl++;
    }
} else {
    $html .= '<tr>';
    $html .= '<td colspan="9" class="text-center py-4 text-muted">No customers found</td>';
    $html .= '</tr>';
}

// Pagination info
$start = $offset + 1;
$end = min($offset + $limit, $total_records);
$pagination_info = "Showing $start to $end of $total_records entries";

// Pagination links
$pagination = '';
if ($total_pages > 1) {
    $pagination .= '<li class="page-item ' . ($page == 1 ? 'disabled' : '') . '">';
    $pagination .= '<a class="page-link" href="#" data-page="' . ($page - 1) . '">Previous</a>';
    $pagination .= '</li>';
    
    for ($i = 1; $i <= $total_pages; $i++) {
        if ($i == 1 || $i == $total_pages || ($i >= $page - 2 && $i <= $page + 2)) {
            $pagination .= '<li class="page-item ' . ($i == $page ? 'active' : '') . '">';
            $pagination .= '<a class="page-link" href="#" data-page="' . $i . '">' . $i . '</a>';
            $pagination .= '</li>';
        } elseif ($i == $page - 3 || $i == $page + 3) {
            $pagination .= '<li class="page-item disabled"><span class="page-link">...</span></li>';
        }
    }
    
    $pagination .= '<li class="page-item ' . ($page == $total_pages ? 'disabled' : '') . '">';
    $pagination .= '<a class="page-link" href="#" data-page="' . ($page + 1) . '">Next</a>';
    $pagination .= '</li>';
}

echo json_encode([
    'html' => $html,
    'pagination_info' => $pagination_info,
    'pagination' => $pagination
]);
?>