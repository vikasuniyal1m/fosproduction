<?php
/**
 * Get Bestseller Products API
 * GET /api/products/bestsellers.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';

$limit = isset($_GET['limit']) ? min(MAX_LIMIT, max(1, (int)$_GET['limit'])) : 10;
$category_id = isset($_GET['category_id']) ? (int)$_GET['category_id'] : null;

$where = "p.status = 'active' AND (p.stock_quantity > 0 OR p.is_digital = 1)";
$params = [];
$types = "";

if ($category_id) {
    $where .= " AND p.category_id = ?";
    $params[] = $category_id;
    $types = "i";
}

$sql = "SELECT p.*, c.name as category_name, c.slug as category_slug,
        COALESCE(SUM(oi.quantity), 0) as total_sold
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN order_items oi ON p.id = oi.product_id
        WHERE $where
        GROUP BY p.id
        ORDER BY RAND()
        LIMIT ?";

$params[] = $limit;
$types .= "i";

$stmt = $conn->prepare($sql);
if ($types) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$products = [];
while ($row = $result->fetch_assoc()) {
    // Get primary image
    $imgStmt = $conn->prepare("SELECT image_url FROM product_images WHERE product_id = ? AND is_primary = 1 LIMIT 1");
    $imgStmt->bind_param("i", $row['id']);
    $imgStmt->execute();
    $imgResult = $imgStmt->get_result();
    $image = null;
    if ($imgRow = $imgResult->fetch_assoc()) {
        $image = IMAGE_BASE_URL . 'products/' . basename($imgRow['image_url']);
    }
    
    // Get rating
    $ratingStmt = $conn->prepare("SELECT AVG(rating) as avg_rating, COUNT(*) as review_count FROM reviews WHERE product_id = ? AND status = 'approved'");
    $ratingStmt->bind_param("i", $row['id']);
    $ratingStmt->execute();
    $ratingResult = $ratingStmt->get_result();
    $rating = $ratingResult->fetch_assoc();
    
    $products[] = [
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'slug' => $row['slug'],
        'price' => (float)$row['price'],
        'sale_price' => $row['sale_price'] ? (float)$row['sale_price'] : null,
        'stock_quantity' => (int)$row['stock_quantity'],
        'in_stock' => $row['stock_quantity'] > 0,
        'category' => [
            'id' => (int)$row['category_id'],
            'name' => $row['category_name'],
            'slug' => $row['category_slug']
        ],
        'image' => $image,
        'rating' => $rating['avg_rating'] ? round((float)$rating['avg_rating'], 1) : 0,
        'review_count' => (int)$rating['review_count'],
        'total_sold' => (int)$row['total_sold'],
        'is_digital' => (bool)($row['is_digital'] ?? 0)

    ];
}

sendSuccess('Bestseller products retrieved successfully', [
    'products' => $products,
    'total' => count($products)
]);

?>

