<?php
include './db.php';

$search = $_POST['search'] ?? '';
$stock = $_POST['stock'] ?? '';
$category = $_POST['category'] ?? '';
$limit = intval($_POST['limit'] ?? 10);
$page = intval($_POST['page'] ?? 1);
$offset = ($page - 1) * $limit;

// Build query
$where = "WHERE 1=1";

if (!empty($search)) {
    $search_term = "%$search%";
    $where .= " AND (p.name LIKE '$search_term' OR p.sku LIKE '$search_term')";
}

if (!empty($category)) {
    $where .= " AND p.category_id = $category";
}

// Stock filters
if ($stock === 'in_stock') {
    $where .= " AND p.stock_quantity > 10";
} elseif ($stock === 'low_stock') {
    $where .= " AND p.stock_quantity BETWEEN 1 AND 10";
} elseif ($stock === 'out_of_stock') {
    $where .= " AND p.stock_quantity = 0";
}

// Count total records
$count_sql = "SELECT COUNT(*) as total FROM products p $where";
$count_result = $conn->query($count_sql);
$total_records = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_records / $limit);

// Get inventory data
$sql = "SELECT p.*, c.name as category_name
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id 
        $where 
        ORDER BY p.stock_quantity ASC, p.updated_at DESC 
        LIMIT $limit OFFSET $offset";

$result = $conn->query($sql);

$html = '';
$sl = $offset + 1;

if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        // Stock status
        if ($row['stock_quantity'] == 0) {
            $stock_class = 'stock-out';
            $stock_text = 'Out of Stock';
        } elseif ($row['stock_quantity'] <= 10) {
            $stock_class = 'stock-low';
            $stock_text = 'Low Stock';
        } else {
            $stock_class = 'stock-in';
            $stock_text = 'In Stock';
        }
        
        $last_updated = $row['updated_at'] ? date('M j, Y g:i A', strtotime($row['updated_at'])) : 'Never';
        
        $html .= '<tr>';
        $html .= '<td>';
        $html .= '<div class="d-flex align-items-center gap-3">';
        $html .= '<div class="bg-light rounded d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">';
        $html .= '<iconify-icon icon="fluent:box-24-regular" class="text-muted"></iconify-icon>';
        $html .= '</div>';
        $html .= '<div>';
        $html .= '<div class="fw-semibold">' . htmlspecialchars($row['name']) . '</div>';
        $html .= '<small class="text-muted">SKU: ' . $row['sku'] . '</small>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</td>';
        $html .= '<td>' . $row['sku'] . '</td>';
        $html .= '<td>';
        $html .= '<span class="text-muted">' . ($row['category_name'] ? htmlspecialchars($row['category_name']) : 'Uncategorized') . '</span>';
        $html .= '</td>';
        $html .= '<td class="text-center">';
        $html .= '<div class="fw-bold ' . ($row['stock_quantity'] == 0 ? 'text-danger' : ($row['stock_quantity'] <= 10 ? 'text-warning' : 'text-success')) . '">';
        $html .= $row['stock_quantity'];
        $html .= '</div>';
        $html .= '</td>';
        $html .= '<td class="text-center">';
        $html .= '<span class="stock-status ' . $stock_class . '">' . $stock_text . '</span>';
        $html .= '</td>';
        $html .= '<td class="text-center">';
        $html .= $row['low_stock_threshold'];
        $html .= '</td>';
        $html .= '<td class="text-center">';
        $html .= '<small class="text-muted">' . $last_updated . '</small>';
        $html .= '</td>';
        $html .= '<td class="text-center">';
        $html .= '<div class="d-flex justify-content-center gap-1">';
        $html .= '<button class="btn btn-sm btn-outline-primary update-stock" data-id="' . $row['id'] . '" data-name="' . htmlspecialchars($row['name']) . '" data-stock="' . $row['stock_quantity'] . '" title="Update Stock">';
        $html .= '<iconify-icon icon="mdi:package-variant"></iconify-icon>';
        $html .= '</button>';
        $html .= '<a href="edit-product.php?id=' . $row['id'] . '" class="btn btn-sm btn-outline-info" title="Edit Product">';
        $html .= '<iconify-icon icon="mdi:pencil"></iconify-icon>';
        $html .= '</a>';
        $html .= '</div>';
        $html .= '</td>';
        $html .= '</tr>';
        $sl++;
    }
} else {
    $html .= '<tr>';
    $html .= '<td colspan="8" class="text-center py-4 text-muted">No products found</td>';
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

$conn->close();
?>