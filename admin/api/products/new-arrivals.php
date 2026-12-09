<?php
/**
 * Get New Arrivals Products API
 * GET /api/products/new-arrivals.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/product_card_helper.php';

$limit = isset($_GET['limit']) ? min(MAX_LIMIT, max(1, (int)$_GET['limit'])) : 10;
$days = isset($_GET['days']) ? max(1, (int)$_GET['days']) : 30;

$products = fetchProductCards(
    $conn,
    $limit,
    "p.created_at >= DATE_SUB(NOW(), INTERVAL " . (int)$days . " DAY)",
    'p.created_at DESC'
);

if (empty($products)) {
    $products = fetchProductCards($conn, $limit, '', 'p.created_at DESC');
}

sendSuccess('New arrivals retrieved successfully', [
    'products' => $products,
    'total' => count($products),
    'days' => $days
]);
