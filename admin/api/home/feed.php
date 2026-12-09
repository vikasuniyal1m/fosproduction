<?php
/**
 * Home Feed Aggregate API
 * GET /api/home/feed.php
 *
 * One round-trip for home screen: banners, categories, and product sections.
 * Query: limit (default 10), category_ids=13,12,15 (optional)
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/product_card_helper.php';

header('Cache-Control: public, max-age=15');

$limit = isset($_GET['limit']) ? min(MAX_LIMIT, max(1, (int)$_GET['limit'])) : 10;
$categoryIdsRaw = isset($_GET['category_ids']) ? trim((string)$_GET['category_ids']) : '13,12,15,1';
$categoryIds = [];
foreach (explode(',', $categoryIdsRaw) as $cid) {
    $cid = (int)trim($cid);
    if ($cid > 0) {
        $categoryIds[] = $cid;
    }
}
$categoryIds = array_values(array_unique($categoryIds));

// --- Banners ---
$now = date('Y-m-d H:i:s');
$banners = [];
$bannerStmt = $conn->prepare("SELECT id, title, description, image_url, link_url, link_text, position
                              FROM banners
                              WHERE status = 'active'
                              AND (start_date IS NULL OR start_date <= ?)
                              AND (end_date IS NULL OR end_date >= ?)
                              ORDER BY created_at DESC
                              LIMIT 20");
$bannerStmt->bind_param('ss', $now, $now);
$bannerStmt->execute();
$bannerResult = $bannerStmt->get_result();
while ($row = $bannerResult->fetch_assoc()) {
    $img = $row['image_url'] ?? '';
    if ($img && strpos($img, 'http') !== 0) {
        $img = rtrim(defined('IMAGE_BASE_URL') ? IMAGE_BASE_URL : BASE_URL, '/') . '/banners/' . ltrim(str_replace('uploads/banners/', '', $img), '/');
        if (strpos($img, '/banners/') === false && defined('BASE_URL')) {
            $img = rtrim(BASE_URL, '/') . '/uploads/banners/' . basename($row['image_url']);
        }
    }
    // Prefer absolute URL via BASE_URL uploads
    if ($img && strpos($img, 'http') !== 0) {
        $img = rtrim(BASE_URL, '/') . '/uploads/banners/' . basename($row['image_url']);
    }
    $banners[] = [
        'id' => (int)$row['id'],
        'title' => $row['title'] ?? '',
        'description' => $row['description'] ?? '',
        'image' => $img,
        'link_url' => $row['link_url'] ?? '',
        'link_text' => $row['link_text'] ?? 'Shop Now',
        'position' => $row['position'] ?? null,
    ];
}

// --- Categories (main only) ---
$categories = [];
$catStmt = $conn->prepare("SELECT id, name, description, slug, parent_id, status, created_at
                           FROM categories
                           WHERE status = 'active' AND (parent_id IS NULL OR parent_id = 0)
                           ORDER BY name ASC");
$catStmt->execute();
$catResult = $catStmt->get_result();
while ($row = $catResult->fetch_assoc()) {
    $countStmt = $conn->prepare("SELECT COUNT(*) as count FROM products WHERE category_id = ? AND status = 'active'");
    $countStmt->bind_param('i', $row['id']);
    $countStmt->execute();
    $productCount = (int)$countStmt->get_result()->fetch_assoc()['count'];
    $categories[] = [
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'description' => $row['description'],
        'slug' => $row['slug'],
        'parent_id' => $row['parent_id'] ? (int)$row['parent_id'] : null,
        'status' => $row['status'],
        'created_at' => $row['created_at'],
        'product_count' => $productCount,
    ];
}

// --- Product sections ---
$featured = fetchProductCards($conn, $limit, 'p.featured = 1', 'p.created_at DESC');
if (empty($featured)) {
    $featured = fetchProductCards($conn, $limit, '', 'p.created_at DESC');
}

$discounted = fetchProductCards(
    $conn,
    $limit,
    'p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.price > p.sale_price',
    '((p.price - p.sale_price) / NULLIF(p.price, 0)) DESC, p.created_at DESC'
);

$topRated = fetchProductCards(
    $conn,
    $limit,
    "(SELECT AVG(r.rating) FROM reviews r WHERE r.product_id = p.id AND r.status = 'approved') >= 4.0",
    "(SELECT AVG(r.rating) FROM reviews r WHERE r.product_id = p.id AND r.status = 'approved') DESC"
);
if (empty($topRated)) {
    $topRated = fetchProductCards($conn, $limit, '', 'p.created_at DESC');
}

$newArrivals = fetchProductCards($conn, $limit, '', 'p.created_at DESC');

$digital = fetchProductCards($conn, $limit, 'COALESCE(p.is_digital, 0) = 1', 'p.created_at DESC');

$products = fetchProductCards($conn, max($limit, 20), '', 'p.created_at DESC');

$byCategory = [];
foreach ($categoryIds as $cid) {
    $byCategory[(string)$cid] = fetchProductCards($conn, $limit, 'p.category_id = ' . (int)$cid, 'p.created_at DESC');
}

$budgetMax = isset($_GET['budget_max']) ? (float)$_GET['budget_max'] : 50.0;
$budget = fetchProductCards(
    $conn,
    $limit,
    'COALESCE(p.sale_price, p.price) > 0 AND COALESCE(p.sale_price, p.price) <= ' . (float)$budgetMax,
    'COALESCE(p.sale_price, p.price) ASC'
);

sendSuccess('Home feed retrieved successfully', [
    'banners' => $banners,
    'categories' => $categories,
    'featured' => $featured,
    'discounted' => $discounted,
    'top_rated' => $topRated,
    'new_arrivals' => $newArrivals,
    'digital' => $digital,
    'products' => $products,
    'budget' => $budget,
    'by_category' => $byCategory,
]);
