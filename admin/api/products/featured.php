<?php
/**
 * Get Featured Products API
 * GET /api/products/featured.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/product_card_helper.php';

$limit = isset($_GET['limit']) ? min(MAX_LIMIT, max(1, (int)$_GET['limit'])) : 10;

$products = fetchProductCards($conn, $limit, 'p.featured = 1', 'p.created_at DESC');
if (empty($products)) {
    // Fallback so home never gets an empty featured strip
    $products = fetchProductCards($conn, $limit, '', 'p.created_at DESC');
}

sendSuccess('Featured products retrieved successfully', [
    'products' => $products,
    'total' => count($products)
]);
