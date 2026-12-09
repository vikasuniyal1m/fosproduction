<?php
/**
 * Get Product Details API
 * GET /api/products/details.php?id={product_id} OR ?slug={product_slug}
 * Updated: Fixed variants and flash sale queries
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/image_helper.php';
require_once __DIR__ . '/../helpers/auth.php';
$stickerHelperPath = __DIR__ . '/../helpers/sticker_helper.php';
if (file_exists($stickerHelperPath)) {
    require_once $stickerHelperPath;
}
require_once __DIR__ . '/../../includes/stock-helper.php';

if (!function_exists('normalizeDigitalFileList')) {
    function normalizeDigitalFileList(?string $digitalFilePath): array
    {
        if ($digitalFilePath === null || trim($digitalFilePath) === '') {
            return [];
        }
        $decoded = json_decode($digitalFilePath, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return array_values(array_filter(array_map(static function ($item) {
                return is_string($item) ? trim($item) : '';
            }, $decoded)));
        }
        return [trim($digitalFilePath)];
    }
}

if (!function_exists('buildProductStickerData')) {
    function buildProductStickerData(
        mysqli $conn,
        int $productId,
        ?string $digitalFilePath,
        array $existingImages,
        bool $isDigital,
        ?string $categorySlug = null
    ): array {
        $digitalFiles = normalizeDigitalFileList($digitalFilePath);
        $stickersPreview = [];
        $previewId = 1;

        foreach ($existingImages as $img) {
            $url = is_array($img) ? trim((string)($img['url'] ?? '')) : trim((string)$img);
            if ($url === '') {
                continue;
            }
            $stickersPreview[] = [
                'id' => $previewId++,
                'image_url' => $url,
                'is_preview' => count($stickersPreview) < 3,
            ];
        }

        foreach ($digitalFiles as $fileName) {
            $url = defined('IMAGE_BASE_URL')
                ? IMAGE_BASE_URL . 'digital_products/' . ltrim($fileName, '/')
                : $fileName;
            $stickersPreview[] = [
                'id' => $previewId++,
                'image_url' => $url,
                'is_preview' => count($stickersPreview) < 3,
            ];
        }

        return [
            'images' => $existingImages,
            'stickers_preview' => $stickersPreview,
            'is_sticker_pack' => count($stickersPreview) > 0,
            'total_stickers' => count($stickersPreview),
            'sticker_pack_id' => null,
            'media_type' => 'none',
            'primary_digital_file' => $digitalFiles[0] ?? null,
            'digital_files' => $digitalFiles,
        ];
    }
}

// Get product ID or slug
$product_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$product_slug = isset($_GET['slug']) ? trim($_GET['slug']) : '';
$knownUpdatedAt = isset($_GET['known_updated_at']) ? trim((string)$_GET['known_updated_at']) : '';

if ($product_id <= 0 && empty($product_slug)) {
    sendValidationError(['id' => 'Product ID or slug is required']);
}

// Get product details
if ($product_id > 0) {
    // $stmt = $conn->prepare("SELECT p.*, c.name as category_name, c.slug as category_slug 
        $stmt = $conn->prepare("SELECT p.*, p.is_digital, p.digital_file_path, c.name as category_name, c.slug as category_slug 
                            FROM products p 
                            LEFT JOIN categories c ON p.category_id = c.id 
                            WHERE p.id = ?");
    $stmt->bind_param("i", $product_id);
} else {
    $stmt = $conn->prepare("SELECT p.*, c.name as category_name, c.slug as category_slug 
                            FROM products p 
                            LEFT JOIN categories c ON p.category_id = c.id 
                            WHERE p.slug = ?");
    $stmt->bind_param("s", $product_slug);
}

$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    sendNotFound('Product not found');
}

$row = $result->fetch_assoc();

if ($knownUpdatedAt !== '' && !empty($row['updated_at']) && $knownUpdatedAt === (string)$row['updated_at']) {
    sendSuccess('Product unchanged', [
        'id' => (int)$row['id'],
        'unchanged' => true,
        'updated_at' => $row['updated_at'],
        'sync_token' => sha1((string)$row['id'] . '|' . (string)$row['updated_at']),
    ]);
}
$currentUser = verifyAuth(false);
$hasPurchased = false;

if ($currentUser && !empty($currentUser['id'])) {
    $purchaseStmt = $conn->prepare("
        SELECT oi.id
        FROM order_items oi
        INNER JOIN orders o ON oi.order_id = o.id
        WHERE oi.product_id = ?
          AND o.user_id = ?
          AND LOWER(COALESCE(o.payment_status, '')) = 'paid'
        LIMIT 1
    ");
    if ($purchaseStmt) {
        $userId = (int)$currentUser['id'];
        $productIdForPurchase = (int)$row['id'];
        $purchaseStmt->bind_param("ii", $productIdForPurchase, $userId);
        $purchaseStmt->execute();
        $purchaseResult = $purchaseStmt->get_result();
        $hasPurchased = $purchaseResult && $purchaseResult->num_rows > 0;
        $purchaseStmt->close();
    }
}

// Get product images
$imagesStmt = $conn->prepare("SELECT image_url, is_primary FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, id ASC");
$imagesStmt->bind_param("i", $row['id']);
$imagesStmt->execute();
$imagesResult = $imagesStmt->get_result();
$images = [];
$primaryImage = null;
while ($img = $imagesResult->fetch_assoc()) {
    $imageUrlValue = $img['image_url'];
    // Use helper function to get verified image URL (checks file existence and tries alternative extensions)
    $imageUrl = getVerifiedImageUrl($imageUrlValue);
    if ($imageUrl) {
        $images[] = [
            'url' => $imageUrl,
            'is_primary' => (bool)$img['is_primary']
        ];
        if ($img['is_primary'] && !$primaryImage) {
            $primaryImage = $imageUrl;
        }
    }
}
if (!$primaryImage && !empty($images)) {
    $primaryImage = $images[0]['url'];
}

$row['category_slug'] = $row['category_slug'] ?? null;
$packCheck = $conn->prepare('SELECT COUNT(*) AS cnt FROM sticker_packs WHERE product_id = ?');
$packCheck->bind_param('i', $row['id']);
$packCheck->execute();
$packRow = $packCheck->get_result()->fetch_assoc();
$row['has_sticker_pack'] = !empty($packRow['cnt']) ? 1 : 0;
$packCheck->close();

$isDigital = isDigitalProductRow($row);
$stickerData = buildProductStickerData(
    $conn,
    (int)$row['id'],
    $row['digital_file_path'] ?? null,
    $images,
    $isDigital,
    $row['category_slug'] ?? null
);
$normalizedDigitalFiles = $stickerData['digital_files'] ?? normalizeDigitalFileList($row['digital_file_path'] ?? null);
$images = $stickerData['images'];
if (!$primaryImage && !empty($images)) {
    $primaryImage = $images[0]['url'] ?? null;
}
$allStickersPreview = $stickerData['stickers_preview'] ?? [];

if (empty($allStickersPreview)) {
    $fallbackPreview = [];
    $fallbackId = 1;
    foreach ($images as $img) {
        $url = is_array($img) ? trim((string)($img['url'] ?? '')) : trim((string)$img);
        if ($url === '') {
            continue;
        }
        $fallbackPreview[] = [
            'id' => $fallbackId++,
            'image_url' => $url,
            'is_preview' => count($fallbackPreview) < 3,
        ];
    }
    $allStickersPreview = $fallbackPreview;
}

$freePreviewLimit = 3;
$stickersPreview = [];
foreach ($allStickersPreview as $index => $sticker) {
    $stickerUrl = trim((string)($sticker['image_url'] ?? ''));
    if ($stickerUrl === '') {
        continue;
    }

    $isUnlocked = $hasPurchased || $index < $freePreviewLimit;
    $stickersPreview[] = [
        'id' => isset($sticker['id']) ? (int)$sticker['id'] : ($index + 1),
        'image_url' => $stickerUrl,
        'is_preview' => $index < $freePreviewLimit,
        'is_locked' => !$isUnlocked,
        'display_tint' => $isUnlocked ? 'normal' : 'gray',
    ];
}

// Get product variants (size, color, etc.)
// Check if product_variants table exists and has the expected columns
$variants = [];
$variantTypes = [];

// Check if product_variants table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'product_variants'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    // Check column structure
    $columnCheck = $conn->query("SHOW COLUMNS FROM product_variants");
    $columns = [];
    if ($columnCheck) {
        while ($col = $columnCheck->fetch_assoc()) {
            $columns[] = $col['Field'];
        }
    }
    
    // Build query based on available columns
    if (in_array('variant_type', $columns) && in_array('variant_value', $columns)) {
        // New structure with variant_type and variant_value
        $variantsStmt = $conn->prepare("SELECT * FROM product_variants WHERE product_id = ? ORDER BY variant_type, variant_value");
        $variantsStmt->bind_param("i", $row['id']);
        $variantsStmt->execute();
        $variantsResult = $variantsStmt->get_result();
        
        while ($variant = $variantsResult->fetch_assoc()) {
            $variantType = $variant['variant_type'];
            if (!isset($variantTypes[$variantType])) {
                $variantTypes[$variantType] = [];
            }
            $variantTypes[$variantType][] = [
                'id' => (int)$variant['id'],
                'value' => $variant['variant_value'],
                'price_modifier' => isset($variant['price_modifier']) ? (float)$variant['price_modifier'] : 0.0,
                'stock' => isset($variant['stock']) ? (int)$variant['stock'] : (isset($variant['stock_quantity']) ? (int)$variant['stock_quantity'] : 0)
            ];
        }
        $variantsStmt->close();
    } else if (in_array('size', $columns) || in_array('color', $columns)) {
        // Old structure with size and color columns
        $variantsStmt = $conn->prepare("SELECT * FROM product_variants WHERE product_id = ? ORDER BY id ASC");
        $variantsStmt->bind_param("i", $row['id']);
        $variantsStmt->execute();
        $variantsResult = $variantsStmt->get_result();
        
        while ($variant = $variantsResult->fetch_assoc()) {
            // Group by size
            if (!empty($variant['size'])) {
                if (!isset($variantTypes['size'])) {
                    $variantTypes['size'] = [];
                }
                $variantTypes['size'][] = [
                    'id' => (int)$variant['id'],
                    'value' => $variant['size'],
                    'price_modifier' => isset($variant['price']) ? (float)$variant['price'] : 0.0,
                    'stock' => isset($variant['stock_quantity']) ? (int)$variant['stock_quantity'] : (isset($variant['stock']) ? (int)$variant['stock'] : 0)
                ];
            }
            
            // Group by color
            if (!empty($variant['color'])) {
                if (!isset($variantTypes['color'])) {
                    $variantTypes['color'] = [];
                }
                $variantTypes['color'][] = [
                    'id' => (int)$variant['id'],
                    'value' => $variant['color'],
                    'price_modifier' => isset($variant['price']) ? (float)$variant['price'] : 0.0,
                    'stock' => isset($variant['stock_quantity']) ? (int)$variant['stock_quantity'] : (isset($variant['stock']) ? (int)$variant['stock'] : 0)
                ];
            }
        }
        $variantsStmt->close();
    }
}

// Get reviews
$reviewsStmt = $conn->prepare("SELECT r.*, u.name as user_name 
                                FROM reviews r 
                                LEFT JOIN users u ON r.user_id = u.id 
                                WHERE r.product_id = ? AND r.status = 'approved' 
                                ORDER BY r.created_at DESC 
                                LIMIT 10");
$reviewsStmt->bind_param("i", $row['id']);
$reviewsStmt->execute();
$reviewsResult = $reviewsStmt->get_result();
$reviews = [];
while ($review = $reviewsResult->fetch_assoc()) {
    $reviews[] = [
        'id' => (int)$review['id'],
        'user_name' => $review['user_name'],
        'rating' => (int)$review['rating'],
        'title' => $review['title'],
        'comment' => $review['comment'],
        'created_at' => $review['created_at']
    ];
}

// Get average rating
$ratingStmt = $conn->prepare("SELECT AVG(rating) as avg_rating, COUNT(*) as review_count FROM reviews WHERE product_id = ? AND status = 'approved'");
$ratingStmt->bind_param("i", $row['id']);
$ratingStmt->execute();
$ratingResult = $ratingStmt->get_result();
$rating = $ratingResult->fetch_assoc();

// Check if product is in flash sale
$flashSale = null;

// Check if flash_sales table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'flash_sales'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    // Get all active flash sales
    $flashSaleStmt = $conn->prepare("SELECT * FROM flash_sales 
                                     WHERE status = 'active' 
                                     AND start_date <= NOW() 
                                     AND end_date >= NOW()");
    $flashSaleStmt->execute();
    $flashSaleResult = $flashSaleStmt->get_result();
    
    // Check each flash sale to see if product is included
    while ($fs = $flashSaleResult->fetch_assoc()) {
        $products = json_decode($fs['products'], true);
        if (is_array($products) && in_array($row['id'], $products)) {
            // Product is in this flash sale
            $discount = (float)$fs['discount_value'];
            if ($fs['discount_type'] === 'percentage') {
                $discountAmount = ($row['price'] * $discount) / 100;
            } else {
                $discountAmount = $discount;
            }
            $flashSale = [
                'id' => (int)$fs['id'],
                'title' => $fs['title'],
                'discount_type' => $fs['discount_type'],
                'discount_value' => $discount,
                'discount_amount' => $discountAmount,
                'end_date' => $fs['end_date']
            ];
            break; // Found a flash sale, no need to check others
        }
    }
    $flashSaleStmt->close();
}

$product = [
    'id' => (int)$row['id'],
    'name' => $row['name'],
    'slug' => $row['slug'],
    'sku' => $row['sku'],
    'short_description' => $row['short_description'],
    'description' => $row['description'],
    'price' => (float)$row['price'],
    'sale_price' => $row['sale_price'] ? (float)$row['sale_price'] : null,
    'stock_quantity' => $row['stock_quantity'] !== null ? (int)$row['stock_quantity'] : null,
    'in_stock' => productIsInStock($row['stock_quantity'], $isDigital),
    'low_stock_threshold' => (int)$row['low_stock_threshold'],
    'category' => [
        'id' => (int)$row['category_id'],
        'name' => $row['category_name'],
        'slug' => $row['category_slug']
    ],
    'image' => $primaryImage,
    'images' => $images,
    'variants' => $variantTypes,
    'rating' => $rating['avg_rating'] ? round((float)$rating['avg_rating'], 1) : 0,
    'review_count' => (int)$rating['review_count'],
    'reviews' => $reviews,
    'is_featured' => (bool)($row['featured'] ?? 0),
    'total_sold' => 0, // Calculate from order_items if needed
    'flash_sale' => $flashSale,
    'meta_title' => $row['meta_title'],
    'meta_description' => $row['meta_description'],
    'is_digital' => $isDigital,
    'has_purchased' => $hasPurchased,
    'preview_free_limit' => $freePreviewLimit,
    'is_sticker_pack' => $stickerData['is_sticker_pack'],
    'sticker_pack_id' => $stickerData['sticker_pack_id'],
    'total_stickers' => $stickerData['total_stickers'],
    'stickers_preview' => $stickersPreview,
    'media_type' => $stickerData['media_type'],
    'primary_digital_file' => $stickerData['primary_digital_file'],
    'digital_file_path' => !empty($normalizedDigitalFiles)
        ? json_encode($normalizedDigitalFiles)
        : null,
    'digital_files' => $normalizedDigitalFiles,
    'unchanged' => false,
    'sync_token' => sha1((string)$row['id'] . '|' . (string)$row['updated_at']),
    'created_at' => $row['created_at'],
    'updated_at' => $row['updated_at']
];

sendSuccess('Product details retrieved successfully', $product);

?>

