<?php
/**
 * Get Products List API
 * GET /api/products/list.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/image_helper.php';
require_once __DIR__ . '/../helpers/sticker_helper.php';
require_once __DIR__ . '/../../includes/stock-helper.php';

// Get query parameters
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : DEFAULT_PAGE;
$limit = isset($_GET['limit']) ? min(MAX_LIMIT, max(1, (int)$_GET['limit'])) : DEFAULT_LIMIT;
$category_id = isset($_GET['category_id']) ? (int)$_GET['category_id'] : null;
$status = isset($_GET['status']) ? $_GET['status'] : 'active';
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'newest'; // newest, price_low, price_high, popular
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$min_price = isset($_GET['min_price']) ? (float)$_GET['min_price'] : null;
$max_price = isset($_GET['max_price']) ? (float)$_GET['max_price'] : null;
$featured = isset($_GET['featured']) && $_GET['featured'] === 'true';

$offset = ($page - 1) * $limit;

// Build WHERE clause
$where = ["p.status = ?"];
$params = [$status];
$types = "s";

if ($category_id === -100) {
    // Virtual Stickers category – return all digital products
    $where[] = "(p.is_digital = 1 OR p.id IN (SELECT product_id FROM sticker_packs))";
} elseif ($category_id) {
    $where[] = "p.category_id = ?";
    $params[] = $category_id;
    $types .= "i";
}

if ($search) {
    $where[] = "(p.name LIKE ? OR p.description LIKE ? OR p.sku LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= "sss";
}

if ($min_price !== null) {
    $where[] = "p.price >= ?";
    $params[] = $min_price;
    $types .= "d";
}

if ($max_price !== null) {
    $where[] = "p.price <= ?";
    $params[] = $max_price;
    $types .= "d";
}

if ($featured) {
    $where[] = "p.featured = 1";
}

$whereClause = implode(" AND ", $where);

// Build ORDER BY clause
$orderBy = "p.created_at DESC";
switch ($sort) {
    case 'price_low':
        $orderBy = "p.price ASC";
        break;
    case 'price_high':
        $orderBy = "p.price DESC";
        break;
    case 'popular':
        $orderBy = "p.total_sold DESC";
        break;
    case 'random':
        $orderBy = "RAND()";
        break;
    case 'newest':
    default:
        $orderBy = "p.created_at DESC";
        break;
}

// Get total count
$countSql = "SELECT COUNT(DISTINCT p.id) as total 
             FROM products p 
             WHERE $whereClause";
$countStmt = $conn->prepare($countSql);
if ($types !== "s") {
    $countStmt->bind_param($types, ...$params);
} else {
    $countStmt->bind_param($types, $params[0]);
}
$countStmt->execute();
$totalResult = $countStmt->get_result();
$total = $totalResult->fetch_assoc()['total'];

// Get products
$sql = "SELECT p.*, c.name as category_name, c.slug as category_slug
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE $whereClause
        ORDER BY $orderBy
        LIMIT ? OFFSET ?";

$params[] = $limit;
$params[] = $offset;
$types .= "ii";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$productRows = [];
$productIds = [];
while ($row = $result->fetch_assoc()) {
    $productRows[] = $row;
    $productIds[] = (int)$row['id'];
}

$imagesByProduct = [];
$ratingsByProduct = [];
if ($productIds !== []) {
    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $idTypes = str_repeat('i', count($productIds));

    $imagesStmt = $conn->prepare(
        "SELECT product_id, image_url, is_primary
         FROM product_images
         WHERE product_id IN ($placeholders)
         ORDER BY product_id, is_primary DESC, id ASC"
    );
    $imagesStmt->bind_param($idTypes, ...$productIds);
    $imagesStmt->execute();
    $imagesResult = $imagesStmt->get_result();
    while ($img = $imagesResult->fetch_assoc()) {
        $imagesByProduct[(int)$img['product_id']][] = $img;
    }
    $imagesStmt->close();

    $ratingStmt = $conn->prepare(
        "SELECT product_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count
         FROM reviews
         WHERE status = 'approved' AND product_id IN ($placeholders)
         GROUP BY product_id"
    );
    $ratingStmt->bind_param($idTypes, ...$productIds);
    $ratingStmt->execute();
    $ratingResult = $ratingStmt->get_result();
    while ($rating = $ratingResult->fetch_assoc()) {
        $ratingsByProduct[(int)$rating['product_id']] = $rating;
    }
    $ratingStmt->close();
}

$products = [];
foreach ($productRows as $row) {
    $productId = (int)$row['id'];
    $images = [];
    $primaryImage = null;
    foreach ($imagesByProduct[$productId] ?? [] as $img) {
        $imageUrlValue = $img['image_url'];
        // Use helper function to get verified image URL (checks file existence and tries alternative extensions)
        $imageUrl = getVerifiedImageUrl($imageUrlValue);
        if ($imageUrl) {
            $images[] = $imageUrl;
            if ($img['is_primary'] && !$primaryImage) {
                $primaryImage = $imageUrl;
            }
        }
    }
    if (!$primaryImage && !empty($images)) {
        $primaryImage = $images[0];
    }
    
    // Merge sticker/digital images so all uploaded stickers appear in the list
    $isDigital = (bool)($row['is_digital'] ?? 0);
    $stickerData = buildProductStickerData(
        $conn,
        (int)$row['id'],
        $row['digital_file_path'] ?? null,
        array_map(static fn($url) => ['url' => $url, 'is_primary' => false], $images),
        $isDigital,
        $row['category_slug'] ?? null
    );
    foreach ($stickerData['images'] as $img) {
        $url = $img['url'] ?? '';
        if ($url !== '' && !in_array($url, $images, true)) {
            $images[] = $url;
        }
    }
    if (!$primaryImage && !empty($images)) {
        $primaryImage = $images[0];
    }
    
    // Get average rating
    $rating = $ratingsByProduct[$productId] ?? ['avg_rating' => null, 'review_count' => 0];
    
    $product = [
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'slug' => $row['slug'],
        'sku' => $row['sku'],
        'short_description' => $row['short_description'],
        'price' => (float)$row['price'],
        'sale_price' => $row['sale_price'] ? (float)$row['sale_price'] : null,
        'stock_quantity' => $row['stock_quantity'] !== null ? (int)$row['stock_quantity'] : null,
        'in_stock' => productIsInStock($row['stock_quantity'], $isDigital),
        'category' => [
            'id' => (int)$row['category_id'],
            'name' => $row['category_name'],
            'slug' => $row['category_slug']
        ],
        'image' => $primaryImage,
        'images' => $images,
        'rating' => $rating['avg_rating'] ? round((float)$rating['avg_rating'], 1) : 0,
        'review_count' => (int)$rating['review_count'],
        'is_featured' => (bool)($row['featured'] ?? 0),
        'is_digital' => (bool)($row['is_digital'] ?? 0),
        'total_sold' => 0, // Calculate from order_items if needed
        'created_at' => $row['created_at']
    ];
    
    $products[] = $product;
}

sendSuccess('Products retrieved successfully', [
    'products' => $products,
    'pagination' => getPaginationData($page, $limit, $total)
]);

?>
