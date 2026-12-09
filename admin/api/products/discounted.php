<?php
/**
 * Get Discounted Products API
 * GET /api/products/discounted.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/product_card_helper.php';

$limit = isset($_GET['limit']) ? min(MAX_LIMIT, max(1, (int)$_GET['limit'])) : 10;
$min_discount = isset($_GET['min_discount']) ? (float)$_GET['min_discount'] : 0;

$products = fetchProductCards(
    $conn,
    max($limit * 2, 20),
    'p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.price > p.sale_price',
    '((p.price - p.sale_price) / NULLIF(p.price, 0)) DESC, p.created_at DESC'
);

$filtered = [];
foreach ($products as $p) {
    $price = (float)$p['price'];
    $sale = $p['sale_price'] !== null ? (float)$p['sale_price'] : 0;
    $pct = $price > 0 ? round((($price - $sale) / $price) * 100) : 0;
    if ($pct < $min_discount) {
        continue;
    }
    $p['discount_percent'] = (int)$pct;
    $filtered[] = $p;
    if (count($filtered) >= $limit) {
        break;
    }
}

sendSuccess('Discounted products retrieved successfully', [
    'products' => $filtered,
    'total' => count($filtered)
]);
