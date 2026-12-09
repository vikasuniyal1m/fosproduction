<?php
/**
 * Get User Wishlist API
 * GET /api/wishlist/list.php
 * Returns all items in user's wishlist
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/image_helper.php';

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}

$userId = $user['id'];

// Get pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit = isset($_GET['limit']) ? min(100, max(1, (int)$_GET['limit'])) : 20;
$offset = ($page - 1) * $limit;

// Get wishlist items with product details
$stmt = $conn->prepare("
    SELECT 
        w.id as wishlist_id,
        w.product_id,
        w.created_at as added_at,
        p.name as product_name,
        p.slug as product_slug,
        p.price as product_price,
        p.sale_price as product_sale_price,
        p.stock_quantity,
        p.short_description,
        p.featured as is_featured,
        p.is_digital,
        (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as product_image
    FROM wishlist w
    INNER JOIN products p ON w.product_id = p.id
    WHERE w.user_id = ?
    ORDER BY w.created_at DESC
    LIMIT ? OFFSET ?
");

$stmt->bind_param("iii", $userId, $limit, $offset);
$stmt->execute();
$result = $stmt->get_result();

$wishlistItems = [];
$totalItems = 0;

// Get total count
$countStmt = $conn->prepare("SELECT COUNT(*) as total FROM wishlist WHERE user_id = ?");
$countStmt->bind_param("i", $userId);
$countStmt->execute();
$countResult = $countStmt->get_result();
$totalItems = $countResult->fetch_assoc()['total'];

while ($row = $result->fetch_assoc()) {
    $productPrice = floatval($row['product_price'] ?? 0);
    $salePrice = !empty($row['product_sale_price']) ? floatval($row['product_sale_price']) : null;
    $displayPrice = $salePrice ?? $productPrice;
    $originalPrice = $salePrice ? $productPrice : null;
    
    // Get product image
    $imageUrl = '';
    if (!empty($row['product_image'])) {
        $imageUrl = getVerifiedImageUrl($row['product_image']);
    }
    if (empty($imageUrl)) {
        // Try to get any image for the product
        $imgStmt = $conn->prepare("SELECT image_url FROM product_images WHERE product_id = ? LIMIT 1");
        $imgStmt->bind_param("i", $row['product_id']);
        $imgStmt->execute();
        $imgResult = $imgStmt->get_result();
        if ($imgRow = $imgResult->fetch_assoc()) {
            $imageUrl = getVerifiedImageUrl($imgRow['image_url']);
        }
    }
    
        
    // Build full image URL if relative
    if (!empty($imageUrl) && !str_starts_with($imageUrl, 'http')) {
        if (str_starts_with($imageUrl, '/')) {
            $imageUrl = BASE_URL . $imageUrl;
        } else {
            $imageUrl = BASE_URL . '/uploads/products/' . $imageUrl;
        }
    }
    
    $stockQuantity = (int)($row['stock_quantity'] ?? 0);
    $inStock = $stockQuantity > 0;
    
    // Get average rating from reviews table
    $ratingStmt = $conn->prepare("SELECT AVG(rating) as avg_rating, COUNT(*) as review_count FROM reviews WHERE product_id = ? AND status = 'approved'");
    $ratingStmt->bind_param("i", $row['product_id']);
    $ratingStmt->execute();
    $ratingResult = $ratingStmt->get_result();
    $rating = $ratingResult->fetch_assoc();
    
    $wishlistItems[] = [
        'id' => (int)$row['product_id'],
        'wishlist_id' => (int)$row['wishlist_id'],
        'name' => $row['product_name'],
        'slug' => $row['product_slug'],
        'price' => $displayPrice,
        'originalPrice' => $originalPrice,
        'image' => $imageUrl,
        'rating' => $rating['avg_rating'] ? round((float)$rating['avg_rating'], 1) : 0,
        'review_count' => (int)$rating['review_count'],
        'reviews' => (int)$rating['review_count'],
        'inStock' => $inStock,
        'stock_quantity' => $stockQuantity,
        'short_description' => $row['short_description'],
        'is_featured' => (bool)($row['is_featured'] ?? false),
        'is_digital' => (bool)($row['is_digital'] ?? 0),
        'added_at' => $row['added_at'],
    ];
}

sendSuccess('Wishlist retrieved successfully', [
    'items' => $wishlistItems,
    'pagination' => [
        'current_page' => $page,
        'per_page' => $limit,
        'total' => (int)$totalItems,
        'total_pages' => (int)ceil($totalItems / $limit),
        'has_next' => ($page * $limit) < $totalItems,
        'has_prev' => $page > 1,
    ]
]);

?>

