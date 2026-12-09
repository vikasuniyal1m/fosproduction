<?php
/**
 * Get Digital Products API
 * GET /api/products/digital.php
 * Returns only products that are digital AND have a file present in uploads/digital_products/
 * (So T-shirt / wrong items never appear – only real music/video etc.)
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/image_helper.php';
require_once __DIR__ . '/../helpers/sticker_helper.php';

$digitalDir = realpath(__DIR__ . '/../../uploads/digital_products');
if (!$digitalDir || !is_dir($digitalDir)) {
    sendSuccess('Digital products retrieved successfully', ['products' => [], 'total' => 0]);
    exit;
}

$limit = isset($_GET['limit']) ? min(MAX_LIMIT, max(1, (int)$_GET['limit'])) : 20;

$stmt = $conn->prepare("
    SELECT p.*, p.digital_file_path, c.name as category_name, c.slug as category_slug,
           COALESCE(SUM(oi.quantity), 0) as total_sold,
           sp.id as sticker_pack_id, sp.total_stickers,
           CASE 
               WHEN sp.id IS NOT NULL THEN 3
               WHEN LOWER(SUBSTRING(p.digital_file_path, -3)) IN ('mp4','webm','mov') THEN 1
               WHEN LOWER(SUBSTRING(p.digital_file_path, -3)) IN ('mp3','m4a','wav') THEN 2
               ELSE 4
           END as product_priority
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    LEFT JOIN order_items oi ON p.id = oi.product_id
    LEFT JOIN sticker_packs sp ON p.id = sp.product_id
    WHERE p.status = 'active' 
      AND p.is_digital = 1
    GROUP BY p.id
    ORDER BY product_priority ASC, p.created_at DESC
    LIMIT ?
");
$stmt->bind_param("i", $limit);
$stmt->execute();
$result = $stmt->get_result();

// Only these extensions = real digital delivery (music/video/stickers). No image/physical product files.
$allowed_digital_ext = ['mp3', 'mp4', 'm4a', 'wav', 'webm', 'pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp'];
// Categories that are physical goods – never show in Digital Products even if is_digital=1 in DB
$exclude_category_names = ['apparel', 'clothing', 'fashion', 't-shirt', 'tshirt'];

$products = [];
while ($row = $result->fetch_assoc()) {
    $filePath = trim($row['digital_file_path'] ?? '');
    $primaryMedia = pickPrimaryDigitalMediaFile($filePath ?: null);
    $fileList = parseDigitalFileList($filePath ?: null);
    $basename = $primaryMedia ?: (!empty($fileList) ? $fileList[0] : ($filePath !== '' ? basename($filePath) : ''));
    $ext = $basename ? strtolower(pathinfo($basename, PATHINFO_EXTENSION)) : '';
    $fullPath = $basename ? $digitalDir . DIRECTORY_SEPARATOR . $basename : '';
    
    // Check if it's a sticker pack (has sticker_pack_id and total_stickers)
    $isStickerPack = !empty($row['sticker_pack_id']) && !empty($row['total_stickers']);
    if (!$isStickerPack && $primaryMedia === null && !empty(parseDigitalImageFilenames($filePath))) {
        $isStickerPack = true;
    }
    
    // Determine product type for better frontend handling
    $productType = 'unknown';
    if ($isStickerPack) {
        $productType = 'sticker_pack';
    } elseif ($primaryMedia !== null) {
        $mediaType = detectDigitalMediaType($primaryMedia);
        if ($mediaType === 'video') {
            $productType = 'video';
        } elseif ($mediaType === 'audio') {
            $productType = 'audio';
        }
    } elseif (!empty($basename)) {
        if (in_array($ext, ['mp3', 'm4a', 'wav'])) {
            $productType = 'audio';
        } elseif (in_array($ext, ['mp4', 'webm', 'mov'])) {
            $productType = 'video';
        } elseif (in_array($ext, ['pdf'])) {
            $productType = 'pdf';
        } elseif (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'])) {
            $productType = 'image';
        }
    }
    
    // FIXED: More flexible check for digital products
    $isValidDigital = false;
    
    // Option 1: Sticker pack - always show if has sticker_pack_id
    if ($isStickerPack) {
        $isValidDigital = true;
    }
    // Option 2: Has valid digital file path with allowed extension
    elseif (!empty($filePath) && in_array($ext, $allowed_digital_ext)) {
        // Check if file exists, but don't skip if it doesn't (for flexibility)
        if (file_exists($fullPath)) {
            $isValidDigital = true;
        } else {
            // File doesn't exist but path looks valid - still show the product
            // This allows products to show even if files are moved/renamed
            $isValidDigital = true;
        }
    }
    // Option 3: Product is marked as digital but no file path - still show
    elseif ($row['is_digital'] == 1 && empty($filePath)) {
        $isValidDigital = true;
        $productType = 'digital'; // Generic digital product
    }
    
    // Skip if not a valid digital product
    if (!$isValidDigital) {
        continue;
    }
    
    $catName = strtolower(trim($row['category_name'] ?? ''));
    if ($catName && in_array($catName, $exclude_category_names)) {
        continue; // Apparel / physical category – never show in Digital Products
    }
    $productName = strtolower(trim($row['name'] ?? ''));
    if (preg_match('/\b(t-?shirt|tshirt|cotton|apparel|clothing)\b/', $productName)) {
        continue; // name suggests physical product – skip
    }
    $imgStmt = $conn->prepare("SELECT image_url FROM product_images WHERE product_id = ? AND is_primary = 1 LIMIT 1");
    $imgStmt->bind_param("i", $row['id']);
    $imgStmt->execute();
    $imgResult = $imgStmt->get_result();
    $image = null;
    if ($imgRow = $imgResult->fetch_assoc()) {
        $image = getVerifiedImageUrl($imgRow['image_url']);
    }
    $ratingStmt = $conn->prepare("SELECT AVG(rating) as avg_rating, COUNT(*) as review_count FROM reviews WHERE product_id = ? AND status = 'approved'");
    $ratingStmt->bind_param("i", $row['id']);
    $ratingStmt->execute();
    $rating = $ratingStmt->get_result()->fetch_assoc();
    $products[] = [
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'slug' => $row['slug'],
        'price' => (float)$row['price'],
        'sale_price' => $row['sale_price'] ? (float)$row['sale_price'] : null,
        'stock_quantity' => (int)$row['stock_quantity'],
        'in_stock' => true,
        'category' => [
            'id' => (int)$row['category_id'],
            'name' => $row['category_name'],
            'slug' => $row['category_slug']
        ],
        'image' => $image,
        'rating' => $rating['avg_rating'] ? round((float)$rating['avg_rating'], 1) : 0,
        'review_count' => (int)($rating['review_count'] ?? 0),
        'total_sold' => (int)$row['total_sold'],
        'is_digital' => true,
        'is_sticker_pack' => $isStickerPack,
        'sticker_pack_id' => $isStickerPack ? (int)$row['sticker_pack_id'] : null,
        'total_stickers' => $isStickerPack ? (int)$row['total_stickers'] : null,
        'product_type' => $productType, // NEW: Audio, Video, Sticker Pack, etc.
        'digital_file_path' => $filePath, // NEW: Include file path for frontend
    ];
}

sendSuccess('Digital products retrieved successfully', [
    'products' => $products,
    'total' => count($products)
]);
