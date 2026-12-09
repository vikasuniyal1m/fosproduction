<?php
/**
 * Shared lean product card formatter for list/feed endpoints.
 */

require_once __DIR__ . '/image_helper.php';

$__productCardHasStickerHelper = false;
if (is_file(__DIR__ . '/sticker_helper.php')) {
    require_once __DIR__ . '/sticker_helper.php';
    $__productCardHasStickerHelper = true;
}

/**
 * Format a product DB row into a consistent API card.
 */
function formatProductCard(array $row, $image = null) {
    global $__productCardHasStickerHelper, $conn;

    $rawStock = $row['stock_quantity'] ?? null;
    $isDigital = !empty($row['is_digital']);
    // Admin treats NULL/0 as Unlimited for physical merch
    $unlimited = ($rawStock === null || $rawStock === '' || (int)$rawStock === 0);
    $stock = $rawStock === null || $rawStock === '' ? 0 : (int)$rawStock;
    $categorySlug = $row['category_slug'] ?? null;

    if ($image === null) {
        $raw = $row['primary_image'] ?? ($row['any_image'] ?? null);
        $image = $raw ? getVerifiedImageUrl($raw) : null;
    }
    // If getVerifiedImageUrl nulls a valid path, still build absolute URL
    if (!$image) {
        $raw = $row['primary_image'] ?? ($row['any_image'] ?? null);
        if (!empty($raw)) {
            if (strpos($raw, 'http://') === 0 || strpos($raw, 'https://') === 0) {
                $image = $raw;
            } else {
                $image = rtrim(defined('IMAGE_BASE_URL') ? IMAGE_BASE_URL : BASE_URL, '/') . '/products/' . ltrim(str_replace('uploads/products/', '', $raw), '/');
            }
        }
    }

    $mediaType = '';
    $isStickerPack = false;
    $totalStickers = 0;

    if ($__productCardHasStickerHelper && function_exists('buildProductStickerData') && isset($conn)) {
        $existingImages = [];
        if (!empty($row['primary_image'])) {
            $u = getVerifiedImageUrl($row['primary_image']);
            if ($u) $existingImages[] = ['url' => $u, 'is_primary' => true];
        }
        if (!empty($row['any_image'])) {
            $u = getVerifiedImageUrl($row['any_image']);
            if ($u) $existingImages[] = ['url' => $u, 'is_primary' => false];
        }

        $stickerData = buildProductStickerData(
            $conn,
            (int)$row['id'],
            $row['digital_file_path'] ?? null,
            $existingImages,
            $isDigital,
            $categorySlug
        );

        if (!$image) {
            foreach ($stickerData['images'] as $img) {
                $url = is_array($img) ? ($img['url'] ?? '') : (string)$img;
                if ($url !== '') { $image = $url; break; }
            }
        }
        if (!$image && !empty($stickerData['stickers_preview'][0]['image_url'])) {
            $image = $stickerData['stickers_preview'][0]['image_url'];
        }

        $mediaType = (string)($stickerData['media_type'] ?? '');
        $isStickerPack = !empty($stickerData['is_sticker_pack']);
        $totalStickers = (int)($stickerData['total_stickers'] ?? 0);
    }

    if ($mediaType === '' || $mediaType === 'none') {
        if ($isStickerPack || (is_string($categorySlug) && stripos($categorySlug, 'sticker') !== false)) {
            $mediaType = 'sticker';
        } elseif ($isDigital) {
            $cat = strtolower((string)($row['category_name'] ?? ''));
            if (strpos($cat, 'video') !== false) $mediaType = 'video';
            elseif (strpos($cat, 'audio') !== false || strpos($cat, 'music') !== false) $mediaType = 'audio';
            else {
                $df = strtolower((string)($row['digital_file_path'] ?? ''));
                if (preg_match('/\.(mp4|webm|mov)/', $df)) $mediaType = 'video';
                elseif (preg_match('/\.(mp3|m4a|wav)/', $df)) $mediaType = 'audio';
            }
        }
    }

    $banner = null;
    if ($image) {
        $path = parse_url($image, PHP_URL_PATH) ?: $image;
        if (strpos(basename($path), 'banner_') === 0 || $isDigital) {
            $banner = $image;
        }
    }

    // List/feed: lightweight thumbs (detail API still returns full images)
    $imageFull = $image;
    if ($image) {
        $image = rtrim(API_BASE_URL, '/') . '/media/thumb.php?w=420&src=' . rawurlencode($imageFull);
    }
    if ($banner) {
        $banner = ($banner === $imageFull) ? $image : rtrim(API_BASE_URL, '/') . '/media/thumb.php?w=420&src=' . rawurlencode($banner);
    }

    $card = [
        'id' => (int)$row['id'],
        'name' => $row['name'] ?? '',
        'slug' => $row['slug'] ?? '',
        'price' => isset($row['price']) ? (float)$row['price'] : 0,
        'sale_price' => !empty($row['sale_price']) ? (float)$row['sale_price'] : null,
        'stock_quantity' => $stock,
        'in_stock' => $isDigital ? true : ($unlimited || $stock > 0),
        'category' => [
            'id' => isset($row['category_id']) ? (int)$row['category_id'] : 0,
            'name' => $row['category_name'] ?? '',
            'slug' => $categorySlug ?? '',
        ],
        'image' => $image,
        'image_full' => $imageFull,
        'banner' => $banner,
        'media_type' => $mediaType,
        'rating' => isset($row['avg_rating']) && $row['avg_rating'] !== null
            ? round((float)$row['avg_rating'], 1)
            : (isset($row['rating']) ? round((float)$row['rating'], 1) : 0),
        'review_count' => isset($row['review_count']) ? (int)$row['review_count'] : 0,
        'total_sold' => isset($row['total_sold']) ? (int)$row['total_sold'] : 0,
        'is_digital' => (bool)$isDigital,
        'is_sticker_pack' => $isStickerPack,
        'total_stickers' => $totalStickers,
    ];

    if (isset($row['discount_percent'])) {
        $card['discount_percent'] = (int)$row['discount_percent'];
    }
    if (isset($row['created_at'])) {
        $card['created_at'] = $row['created_at'];
    }

    return $card;
}

function fetchProductCards($conn, $limit = 10, $extraWhere = '', $orderBy = 'p.created_at DESC', $bindTypes = '', $bindValues = []) {
    $limit = max(1, min((int)$limit, defined('MAX_LIMIT') ? MAX_LIMIT : 50));
    // Active products always listed (stock 0 / NULL = admin Unlimited for Apparel etc.)
    $where = "p.status = 'active'";
    if ($extraWhere) {
        $where .= " AND ($extraWhere)";
    }

    $sql = "SELECT p.id, p.name, p.slug, p.price, p.sale_price, p.stock_quantity, p.category_id,
                   p.is_digital, p.created_at, p.featured, p.digital_file_path,
                   c.name as category_name, c.slug as category_slug,
                   (SELECT image_url FROM product_images pi WHERE pi.product_id = p.id AND pi.is_primary = 1 LIMIT 1) as primary_image,
                   (SELECT image_url FROM product_images pi2 WHERE pi2.product_id = p.id ORDER BY pi2.is_primary DESC, pi2.id ASC LIMIT 1) as any_image,
                   (SELECT AVG(r.rating) FROM reviews r WHERE r.product_id = p.id AND r.status = 'approved') as avg_rating,
                   (SELECT COUNT(*) FROM reviews r2 WHERE r2.product_id = p.id AND r2.status = 'approved') as review_count
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE $where
            ORDER BY $orderBy
            LIMIT ?";

    $types = $bindTypes . 'i';
    $values = array_merge($bindValues, [$limit]);

    $stmt = $conn->prepare($sql);
    if ($types !== 'i') {
        $stmt->bind_param($types, ...$values);
    } else {
        $stmt->bind_param('i', $limit);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    $products = [];
    while ($row = $result->fetch_assoc()) {
        $products[] = formatProductCard($row);
    }
    return $products;
}
