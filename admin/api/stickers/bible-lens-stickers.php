<?php
/**
 * Bible Lens Stickers API
 * GET /api/stickers/bible-lens-stickers.php
 * 
 * Fetches ALL individual stickers without pack grouping for Bible Lens feature
 * These stickers are marked as non-shareable and can be used in photo editing
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/image_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Pagination parameters
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
if ($page < 1) $page = 1;
if ($limit < 1 || $limit > 200) $limit = 50;
$offset = ($page - 1) * $limit;

// Optional category filter
$category_id = isset($_GET['category_id']) ? intval($_GET['category_id']) : 0;

// Get all individual stickers from product_images table
// These are not grouped by packs - just flat list of all sticker images
// Filter for products that have 'Sticker' category
if ($category_id > 0) {
    $stmt = $conn->prepare("
        SELECT 
            pi.id as sticker_id,
            pi.product_id,
            pi.image_url,
            pi.is_primary,
            p.name as product_name,
            c.name as category,
            p.description,
            p.is_digital
        FROM product_images pi
        INNER JOIN products p ON pi.product_id = p.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.status = 'active'
            AND p.category_id = ?
            AND c.name = 'Sticker'
        ORDER BY pi.id ASC
        LIMIT ? OFFSET ?
    ");
    $stmt->bind_param("iii", $category_id, $limit, $offset);
} else {
    $stmt = $conn->prepare("
        SELECT 
            pi.id as sticker_id,
            pi.product_id,
            pi.image_url,
            pi.is_primary,
            p.name as product_name,
            c.name as category,
            p.description,
            p.is_digital
        FROM product_images pi
        INNER JOIN products p ON pi.product_id = p.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.status = 'active'
            AND c.name = 'Sticker'
        ORDER BY pi.id ASC
        LIMIT ? OFFSET ?
    ");
    $stmt->bind_param("ii", $limit, $offset);
}

// Execute first query for product images
$stmt->execute();
$result = $stmt->get_result();

$stickers = [];
while ($row = $result->fetch_assoc()) {
    // Use helper to get verified image URL
    $imageUrl = getVerifiedImageUrl($row['image_url']);
    
    if ($imageUrl === null) {
        continue; // Skip stickers with missing images
    }
    
    $stickers[] = [
        'id' => (int)$row['sticker_id'],
        'product_id' => (int)$row['product_id'],
        'name' => $row['product_name'],
        'image_url' => $imageUrl,
        'category' => $row['category'],
        'description' => $row['description'],
        'is_primary' => (bool)$row['is_primary'],
        'is_digital' => (bool)$row['is_digital'],
        'emoji_code' => ':sticker_' . $row['sticker_id'] . ':',
        'is_shareable' => false, // Mark as non-shareable for Bible Lens
        'feature' => 'bible_lens', // Mark for Bible Lens feature
        'source' => 'product_images' // Mark source
    ];
}

// Get total count for pagination
if ($category_id > 0) {
    $countStmt = $conn->prepare("
        SELECT COUNT(*) as total
        FROM product_images pi
        INNER JOIN products p ON pi.product_id = p.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.status = 'active'
            AND p.category_id = ?
            AND c.name = 'Sticker'
    ");
    $countStmt->bind_param("i", $category_id);
} else {
    $countStmt = $conn->prepare("
        SELECT COUNT(*) as total
        FROM product_images pi
        INNER JOIN products p ON pi.product_id = p.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.status = 'active'
            AND c.name = 'Sticker'
    ");
}

$countStmt->execute();
$totalResult = $countStmt->get_result()->fetch_assoc();
$totalStickers = $totalResult['total'];
$totalPages = ceil($totalStickers / $limit);

sendSuccess('Bible Lens stickers retrieved successfully', [
    'stickers' => $stickers,
    'total_stickers' => $totalStickers,
    'feature' => 'bible_lens',
    'is_shareable' => false,
    'pagination' => [
        'current_page' => $page,
        'per_page' => $limit,
        'total_pages' => $totalPages,
        'total_items' => $totalStickers,
        'has_next' => $page < $totalPages,
        'has_prev' => $page > 1
    ]
]);
?>
