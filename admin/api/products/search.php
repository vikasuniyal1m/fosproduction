<?php
/**
 * Product Search API with Advanced Filters
 * GET /api/products/search.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';

// Get query parameters
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : DEFAULT_PAGE;
$limit = isset($_GET['limit']) ? min(MAX_LIMIT, max(1, (int)$_GET['limit'])) : DEFAULT_LIMIT;
$search = isset($_GET['q']) ? trim($_GET['q']) : '';
$category_id = isset($_GET['category_id']) ? (int)$_GET['category_id'] : null;
$min_price = isset($_GET['min_price']) ? (float)$_GET['min_price'] : null;
$max_price = isset($_GET['max_price']) ? (float)$_GET['max_price'] : null;
$rating = isset($_GET['rating']) ? (int)$_GET['rating'] : null;
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'relevance'; // relevance, price_low, price_high, newest, popular
$in_stock = isset($_GET['in_stock']) && $_GET['in_stock'] === 'true';

$offset = ($page - 1) * $limit;

// Build WHERE clause
$where = ["p.status = 'active'"];
$params = [];
$types = "";

if ($search) {
    $where[] = "(p.name LIKE ? OR p.description LIKE ? OR p.short_description LIKE ? OR p.sku LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= "ssss";
}

if ($category_id) {
    $where[] = "p.category_id = ?";
    $params[] = $category_id;
    $types .= "i";
}

if ($min_price !== null) {
    $where[] = "COALESCE(p.sale_price, p.price) >= ?";
    $params[] = $min_price;
    $types .= "d";
}

if ($max_price !== null) {
    $where[] = "COALESCE(p.sale_price, p.price) <= ?";
    $params[] = $max_price;
    $types .= "d";
}

if ($in_stock) {
    $where[] = "p.stock_quantity > 0";
}

$whereClause = implode(" AND ", $where);

// Build ORDER BY clause
$orderBy = "p.created_at DESC";
switch ($sort) {
    case 'price_low':
        $orderBy = "COALESCE(p.sale_price, p.price) ASC";
        break;
    case 'price_high':
        $orderBy = "COALESCE(p.sale_price, p.price) DESC";
        break;
    case 'popular':
        // Use review count and rating for popularity since total_sold doesn't exist
        $orderBy = "review_count DESC, avg_rating DESC";
        break;
    case 'newest':
        $orderBy = "p.created_at DESC";
        break;
    case 'relevance':
    default:
        if ($search) {
            // Use a simpler relevance ordering without placeholders
            // Products with search term in name come first, then by creation date
            $searchEscaped = $conn->real_escape_string($search);
            $orderBy = "(CASE 
                WHEN p.name LIKE '%{$searchEscaped}%' THEN 1 
                WHEN p.description LIKE '%{$searchEscaped}%' THEN 2 
                ELSE 3 
            END), p.created_at DESC";
        } else {
            $orderBy = "p.created_at DESC";
        }
        break;
}

// Get total count
$countSql = "SELECT COUNT(DISTINCT p.id) as total 
             FROM products p 
             LEFT JOIN reviews r ON p.id = r.product_id AND r.status = 'approved'
             WHERE $whereClause";
             
if ($rating !== null) {
    $countSql .= " GROUP BY p.id HAVING AVG(r.rating) >= ?";
}

$countStmt = $conn->prepare($countSql);
if (!empty($params)) {
    $countParams = $params;
    if ($rating !== null) {
        $countParams[] = $rating;
        $countTypes = $types . "i";
    } else {
        $countTypes = $types;
    }
    if ($countTypes) {
        $countStmt->bind_param($countTypes, ...$countParams);
    }
} else {
    if ($rating !== null) {
        $countStmt->bind_param("i", $rating);
    }
}
$countStmt->execute();
$totalResult = $countStmt->get_result();
$total = $totalResult->fetch_assoc()['total'] ?? 0;

// Get products
$sql = "SELECT p.*, c.name as category_name, c.slug as category_slug,
        AVG(r.rating) as avg_rating, COUNT(r.id) as review_count
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN reviews r ON p.id = r.product_id AND r.status = 'approved'
        WHERE $whereClause
        GROUP BY p.id";
        
if ($rating !== null) {
    $sql .= " HAVING avg_rating >= ?";
}

$sql .= " ORDER BY $orderBy LIMIT ? OFFSET ?";

$params[] = $limit;
$params[] = $offset;
$types .= "ii";

if ($rating !== null) {
    // Insert rating before limit/offset
    array_splice($params, -2, 0, $rating);
    $types = substr_replace($types, "i", -2, 0);
}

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
    
    $product = [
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
        'rating' => $row['avg_rating'] ? round((float)$row['avg_rating'], 1) : 0,
        'review_count' => (int)$row['review_count'],
        'is_featured' => (bool)($row['featured'] ?? 0)
    ];
    
    $products[] = $product;
}

sendSuccess('Search results retrieved successfully', [
    'products' => $products,
    'pagination' => getPaginationData($page, $limit, $total),
    'filters_applied' => [
        'search' => $search,
        'category_id' => $category_id,
        'min_price' => $min_price,
        'max_price' => $max_price,
        'rating' => $rating,
        'in_stock' => $in_stock
    ]
]);

?>

