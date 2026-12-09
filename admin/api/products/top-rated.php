<?php
/**
 * Get Top Rated Products API
 * GET /api/products/top-rated.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/product_card_helper.php';

$limit = isset($_GET['limit']) ? min(MAX_LIMIT, max(1, (int)$_GET['limit'])) : 10;
$min_rating = isset($_GET['min_rating']) ? (float)$_GET['min_rating'] : 4.0;

$products = fetchProductCards(
    $conn,
    $limit,
    "(SELECT AVG(r.rating) FROM reviews r WHERE r.product_id = p.id AND r.status = 'approved') >= " . (float)$min_rating,
    "(SELECT AVG(r.rating) FROM reviews r WHERE r.product_id = p.id AND r.status = 'approved') DESC, p.created_at DESC"
);

if (empty($products)) {
    $products = fetchProductCards($conn, $limit, '', 'p.created_at DESC');
}

sendSuccess('Top rated products retrieved successfully', [
    'products' => $products,
    'total' => count($products)
]);
