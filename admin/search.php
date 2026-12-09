<?php
session_start();
require_once 'includes/db.php';

// Get search query
$query = isset($_GET['q']) ? trim($_GET['q']) : '';

if (empty($query)) {
    echo '<div class="p-3 text-muted">Enter a search term to find products, orders, or customers</div>';
    exit;
}

$searchTerm = "%$query%";
$results = [];

// Search Products
$productsQuery = "SELECT p.id, p.name, p.sku, p.price, p.sale_price, p.status,
                  c.name as category_name,
                  (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image
                  FROM products p
                  LEFT JOIN categories c ON p.category_id = c.id
                  WHERE (p.name LIKE ? OR p.sku LIKE ? OR p.description LIKE ?)
                  AND p.status = 'active'
                  LIMIT 5";
$stmt = $conn->prepare($productsQuery);
$stmt->bind_param("sss", $searchTerm, $searchTerm, $searchTerm);
$stmt->execute();
$productsResult = $stmt->get_result();

while ($product = $productsResult->fetch_assoc()) {
    $imageUrl = '';
    if (!empty($product['image'])) {
        $imagePath = "uploads/products/" . basename($product['image']);
        if (file_exists($imagePath)) {
            $imageUrl = $imagePath;
        }
    }
    
    $results[] = [
        'type' => 'product',
        'id' => $product['id'],
        'title' => $product['name'],
        'subtitle' => $product['category_name'] ?? 'Uncategorized',
        'image' => $imageUrl,
        'url' => 'view-product.php?id=' . $product['id'],
        'price' => $product['sale_price'] ?? $product['price'],
    ];
}

// Search Orders (if admin is logged in)
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    $ordersQuery = "SELECT o.id, o.order_number, o.status, o.total_amount, o.created_at,
                    u.name as customer_name, u.email as customer_email
                    FROM orders o
                    LEFT JOIN users u ON o.user_id = u.id
                    WHERE (o.order_number LIKE ? OR u.name LIKE ? OR u.email LIKE ?)
                    ORDER BY o.created_at DESC
                    LIMIT 5";
    $stmt = $conn->prepare($ordersQuery);
    $stmt->bind_param("sss", $searchTerm, $searchTerm, $searchTerm);
    $stmt->execute();
    $ordersResult = $stmt->get_result();
    
    while ($order = $ordersResult->fetch_assoc()) {
        $results[] = [
            'type' => 'order',
            'id' => $order['id'],
            'title' => 'Order #' . $order['order_number'],
            'subtitle' => $order['customer_name'] . ' - $' . number_format($order['total_amount'], 2),
            'image' => '',
            'url' => 'order-details.php?id=' . $order['id'], // CHANGED from view-order.php to order-details.php
            'status' => $order['status'],
        ];
    }
    
    // Search Customers (if admin is logged in)
    $customersQuery = "SELECT id, name, email, phone, created_at
                      FROM users
                      WHERE (name LIKE ? OR email LIKE ? OR phone LIKE ?)
                      ORDER BY created_at DESC
                      LIMIT 5";
    $stmt = $conn->prepare($customersQuery);
    $stmt->bind_param("sss", $searchTerm, $searchTerm, $searchTerm);
    $stmt->execute();
    $customersResult = $stmt->get_result();
    
    while ($customer = $customersResult->fetch_assoc()) {
        $initial = strtoupper(substr($customer['name'] ?? 'U', 0, 1));
        $results[] = [
            'type' => 'customer',
            'id' => $customer['id'],
            'title' => $customer['name'],
            'subtitle' => $customer['email'],
            'image' => '',
            'url' => 'customer-profile.php?id=' . $customer['id'], // CHANGED from view-customer.php to customer-profile.php
            'initial' => $initial,
        ];
    }
}

// Display results
if (empty($results)) {
    echo '<div class="p-3 text-muted text-center">
            <iconify-icon icon="mdi:magnify" class="fs-3 mb-2"></iconify-icon>
            <div>No results found for "' . htmlspecialchars($query) . '"</div>
          </div>';
} else {
    foreach ($results as $result) {
        $imageHtml = '';
        if (!empty($result['image'])) {
            $imageHtml = '<img src="' . htmlspecialchars($result['image']) . '" alt="' . htmlspecialchars($result['title']) . '" class="result-item-img">';
        } elseif (isset($result['initial'])) {
            $imageHtml = '<div class="avatar-initial-small">' . htmlspecialchars($result['initial']) . '</div>';
        } else {
            $icon = $result['type'] === 'product' ? 'mdi:package-variant' : ($result['type'] === 'order' ? 'mdi:receipt' : 'mdi:account');
            $imageHtml = '<div class="result-item-icon"><iconify-icon icon="' . $icon . '"></iconify-icon></div>';
        }
        
        $badge = '';
        if ($result['type'] === 'order' && isset($result['status'])) {
            $statusClass = $result['status'] === 'completed' ? 'success' : ($result['status'] === 'pending' ? 'warning' : 'secondary');
            $badge = '<span class="badge bg-' . $statusClass . ' ms-2">' . ucfirst($result['status']) . '</span>';
        }
        
        $priceHtml = '';
        if (isset($result['price'])) {
            $priceHtml = '<div class="text-primary fw-semibold">$' . number_format($result['price'], 2) . '</div>';
        }
        
        echo '<a href="' . htmlspecialchars($result['url']) . '" class="result-item">
                ' . $imageHtml . '
                <div class="result-text">
                    <div class="title">' . htmlspecialchars($result['title']) . $badge . '</div>
                    <div class="subtitle">' . htmlspecialchars($result['subtitle']) . '</div>
                    ' . $priceHtml . '
                </div>
                <iconify-icon icon="mdi:chevron-right" class="ms-auto text-muted"></iconify-icon>
              </a>';
    }
    
    // Show "View all results" link if there are results
    $totalResults = count($results);
    if ($totalResults >= 5) {
        echo '<div class="p-2 border-top">
                <a href="products-list.php?search=' . urlencode($query) . '" class="text-primary text-decoration-none d-block text-center">
                  View all results for "' . htmlspecialchars($query) . '"
                </a>
              </div>';
    }
}
?>

<style>
.result-item {
    display: flex;
    align-items: center;
    padding: 12px 16px;
    border-bottom: 1px solid var(--neutral-200);
    text-decoration: none;
    color: var(--text-primary);
    transition: background-color 0.2s;
}

.result-item:hover {
    background-color: var(--neutral-100);
}

.result-item-img {
    width: 40px;
    height: 40px;
    border-radius: 8px;
    object-fit: cover;
    margin-right: 12px;
}

.avatar-initial-small {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    font-size: 16px;
    margin-right: 12px;
}

.result-item-icon {
    width: 40px;
    height: 40px;
    border-radius: 8px;
    background: var(--neutral-100);
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--text-secondary-light);
    font-size: 20px;
    margin-right: 12px;
}

.result-text {
    flex: 1;
}

.result-text .title {
    font-weight: 600;
    font-size: 14px;
    margin-bottom: 2px;
    display: flex;
    align-items: center;
}

.result-text .subtitle {
    font-size: 13px;
    color: var(--text-secondary);
}

.badge {
    font-size: 11px;
    padding: 2px 6px;
    border-radius: 4px;
}
</style>