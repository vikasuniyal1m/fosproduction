<?php
session_start();
require_once 'db.php';
require_once 'stock-helper.php';

// Check authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Get search parameters
$search = $_POST['search'] ?? '';
$status = $_POST['status'] ?? '';
$category = $_POST['category'] ?? '';
$stock = $_POST['stock'] ?? '';
$product_type = $_POST['product_type'] ?? ''; // Added product type filter
$limit = intval($_POST['limit'] ?? 10);
$page = intval($_POST['page'] ?? 1);
$offset = ($page - 1) * $limit;

// Build WHERE conditions
$where_conditions = [];
$params = [];
$types = '';

if (!empty($search)) {
    $where_conditions[] = "(p.name LIKE ? OR p.sku LIKE ? OR p.short_description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $types .= 'sss';
}

if (!empty($status)) {
    $where_conditions[] = "p.status = ?";
    $params[] = $status;
    $types .= 's';
}

if (!empty($category)) {
    $where_conditions[] = "p.category_id = ?";
    $params[] = $category;
    $types .= 'i';
}

// Add product type filter (digital/physical)
if (!empty($product_type)) {
    if ($product_type === 'physical') {
        $where_conditions[] = "p.is_digital = 0";
    } elseif ($product_type === 'digital') {
        $where_conditions[] = "p.is_digital = 1";
    }
}

if (!empty($stock)) {
    if ($stock === 'in_stock') {
        $where_conditions[] = '(p.stock_quantity IS NULL OR p.stock_quantity > 10 OR p.is_digital = 1)';
    } elseif ($stock === 'low_stock') {
        $where_conditions[] = sqlStockLowStock();
    } elseif ($stock === 'out_of_stock') {
        $where_conditions[] = sqlStockOutOfStock();
    }
}

$where_sql = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count
$count_sql = "SELECT COUNT(*) FROM products p $where_sql";
$stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total_products = $stmt->get_result()->fetch_row()[0];
$total_pages = ceil($total_products / $limit);

// Get products with images
$products_sql = "
    SELECT p.*, c.name as category_name,
           COALESCE(
               (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1),
               (SELECT image_url FROM product_images WHERE product_id = p.id ORDER BY id ASC LIMIT 1)
           ) as product_image
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
    $where_sql
    ORDER BY p.created_at DESC 
    LIMIT ? OFFSET ?
";

$params[] = $limit;
$params[] = $offset;
$types .= 'ii';

$stmt = $conn->prepare($products_sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$products = $stmt->get_result();

// Generate HTML
$html = '';
$counter = $offset + 1;

if ($products->num_rows > 0) {
    while($product = $products->fetch_assoc()) {
        $stock_info = getStockStatus($product['stock_quantity']);
        $stock_badge = '<span class="badge stock-badge ' . $stock_info['class'] . '">' . $stock_info['label'] . '</span>';
        
        // Status badge
        $status_badge = '<span class="badge status-badge status-'.$product['status'].'">'.ucfirst($product['status']).'</span>';
        
        // Featured badge
        $featured_badge = $product['featured'] ? 
            '<span class="badge featured-badge"><iconify-icon icon="mdi:star" class="me-1"></iconify-icon>Featured</span>' : 
            '<span class="text-muted">No</span>';
        
        // Product type badge
        $type_badge = '';
        if ($product['is_digital'] == 1) {
            $type_badge = '<span class="badge type-badge type-digital"><iconify-icon icon="mdi:file-download" class="me-1"></iconify-icon>Digital</span>';
        } else {
            $type_badge = '<span class="badge type-badge type-physical"><iconify-icon icon="mdi:package-variant" class="me-1"></iconify-icon>Physical</span>';
        }
        
        // Product image handling
        $product_image = '';
        if (!empty($product['product_image'])) {
            $image_path = "../uploads/products/" . $product['product_image'];
            // Check if file actually exists
            if (file_exists($image_path)) {
                $product_image = '<img src="'.$image_path.'" class="product-image me-2" alt="'.htmlspecialchars($product['name']).'" style="width: 50px; height: 50px; object-fit: cover; border-radius: 8px;">';
            } else {
                // If file doesn't exist, show placeholder based on product type
                $product_image = '<div class="product-image me-2 bg-light d-flex align-items-center justify-content-center text-muted" style="width: 50px; height: 50px; border-radius: 8px;">';
                if ($product['is_digital'] == 1) {
                    $product_image .= '<iconify-icon icon="mdi:file-download" class="fs-4 text-info"></iconify-icon>';
                } else {
                    $product_image .= '<iconify-icon icon="mdi:package-variant" class="fs-4 text-primary"></iconify-icon>';
                }
                $product_image .= '</div>';
            }
        } else {
            // No image available - show placeholder based on product type
            $product_image = '<div class="product-image me-2 bg-light d-flex align-items-center justify-content-center text-muted" style="width: 50px; height: 50px; border-radius: 8px;">';
            if ($product['is_digital'] == 1) {
                $product_image .= '<iconify-icon icon="mdi:file-download" class="fs-4 text-info"></iconify-icon>';
            } else {
                $product_image .= '<iconify-icon icon="mdi:package-variant" class="fs-4 text-primary"></iconify-icon>';
            }
            $product_image .= '</div>';
        }
        
        $html .= '
         <tr>
            <td>' . $counter . '</td>
            <td>
                <div class="d-flex align-items-center">
                    ' . $product_image . '
                    <div>
                        <a href="view-product.php?id=' . $product['id'] . '" class="fw-semibold text-primary text-decoration-none hover-text-primary">
                            ' . htmlspecialchars($product['name']) . '
                        </a>
                        <div class="text-muted small">SKU: ' . $product['sku'] . '</div>
                    </div>
                </div>
            </td>
            <td>' . htmlspecialchars($product['category_name'] ?? 'Uncategorized') . '</td>
            <td class="text-center">
                <div class="fw-semibold">$' . number_format($product['price'], 2) . '</div>
                ' . ($product['sale_price'] ? '<div class="text-success small"><s class="text-muted">$' . number_format($product['price'], 2) . '</s> $' . number_format($product['sale_price'], 2) . '</div>' : '') . '
            </td>
            <td class="text-center">
                <div class="mb-1">' . $stock_badge . '</div>
                <div class="text-muted small">' . $stock_info['units'] . '</div>
            </td>
            <td class="text-center">' . $type_badge . '</td>
            <td class="text-center">' . $status_badge . '</td>
            <td class="text-center">' . $featured_badge . '</td>
            <td class="text-center">
                <div class="btn-group">
                    <a href="view-product.php?id=' . $product['id'] . '" class="btn btn-sm btn-outline-info" title="View Product">
                        <iconify-icon icon="mdi:eye"></iconify-icon>
                    </a>
                    <a href="edit-product.php?id=' . $product['id'] . '" class="btn btn-sm btn-outline-primary" title="Edit Product">
                        <iconify-icon icon="mdi:pencil"></iconify-icon>
                    </a>
                    <button class="btn btn-sm btn-outline-' . ($product['status'] == 'active' ? 'warning' : 'success') . ' toggle-status" 
                            data-id="' . $product['id'] . '" 
                            data-status="' . $product['status'] . '"
                            title="' . ($product['status'] == 'active' ? 'Deactivate' : 'Activate') . '">
                        <iconify-icon icon="' . ($product['status'] == 'active' ? 'mdi:pause' : 'mdi:play') . '"></iconify-icon>
                    </button>
                    <button class="btn btn-sm btn-outline-' . ($product['featured'] ? 'secondary' : 'warning') . ' toggle-featured" 
                            data-id="' . $product['id'] . '" 
                            data-featured="' . $product['featured'] . '"
                            title="' . ($product['featured'] ? 'Remove Featured' : 'Set Featured') . '">
                        <iconify-icon icon="' . ($product['featured'] ? 'mdi:star-off' : 'mdi:star') . '"></iconify-icon>
                    </button>
                    <button class="btn btn-sm btn-outline-danger delete-product" 
                            data-id="' . $product['id'] . '"
                            title="Delete Product">
                        <iconify-icon icon="mdi:delete"></iconify-icon>
                    </button>
                </div>
            </td>
         </tr>';
        $counter++;
    }
} else {
    $html = '
    <tr>
        <td colspan="9" class="text-center py-5">
            <iconify-icon icon="mdi:package-variant" class="display-4 text-muted mb-3"></iconify-icon>
            <h5 class="text-muted">No products found</h5>
            <p class="text-muted">Try adjusting your search or filters</p>
        </td>
    </tr>';
}

// Generate pagination
$pagination = '';
if ($total_pages > 1) {
    $pagination .= '<li class="page-item ' . ($page <= 1 ? 'disabled' : '') . '">
        <a class="page-link" href="#" data-page="' . ($page - 1) . '">Previous</a>
    </li>';
    
    // Show limited pagination
    $start_page = max(1, $page - 2);
    $end_page = min($total_pages, $page + 2);
    
    if ($start_page > 1) {
        $pagination .= '<li class="page-item"><a class="page-link" href="#" data-page="1">1</a></li>';
        if ($start_page > 2) {
            $pagination .= '<li class="page-item disabled"><span class="page-link">...</span></li>';
        }
    }
    
    for ($i = $start_page; $i <= $end_page; $i++) {
        $pagination .= '<li class="page-item ' . ($i == $page ? 'active' : '') . '">
            <a class="page-link" href="#" data-page="' . $i . '">' . $i . '</a>
        </li>';
    }
    
    if ($end_page < $total_pages) {
        if ($end_page < $total_pages - 1) {
            $pagination .= '<li class="page-item disabled"><span class="page-link">...</span></li>';
        }
        $pagination .= '<li class="page-item"><a class="page-link" href="#" data-page="' . $total_pages . '">' . $total_pages . '</a></li>';
    }
    
    $pagination .= '<li class="page-item ' . ($page >= $total_pages ? 'disabled' : '') . '">
        <a class="page-link" href="#" data-page="' . ($page + 1) . '">Next</a>
    </li>';
}

// Pagination info
$start = $offset + 1;
$end = min($offset + $limit, $total_products);
$pagination_info = "Showing $start to $end of $total_products entries";

echo json_encode([
    'html' => $html,
    'pagination' => $pagination,
    'pagination_info' => $pagination_info
]);
?>