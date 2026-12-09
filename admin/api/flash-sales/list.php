<?php
/**
 * Get Flash Sales List API
 * GET /api/flash-sales/list.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';

$now = date('Y-m-d H:i:s');
$status = isset($_GET['status']) ? $_GET['status'] : 'active'; // active, upcoming, all

$where = "1=1";
if ($status === 'active') {
    $where = "start_date <= ? AND end_date >= ? AND status = 'active'";
} elseif ($status === 'upcoming') {
    $where = "start_date > ? AND status IN ('active', 'upcoming')";
}

if ($status === 'active' || $status === 'upcoming') {
    $stmt = $conn->prepare("SELECT * FROM flash_sales WHERE $where ORDER BY start_date ASC");
    $stmt->bind_param("ss", $now, $now);
} else {
    $stmt = $conn->prepare("SELECT * FROM flash_sales ORDER BY start_date DESC");
}

$stmt->execute();
$result = $stmt->get_result();

$flashSales = [];
while ($row = $result->fetch_assoc()) {
    $products = json_decode($row['products'], true) ?? [];
    
    // Get product details
    $productDetails = [];
    if (!empty($products)) {
        $productIds = implode(',', array_map('intval', $products));
        $productsStmt = $conn->query("SELECT id, name, slug, price, sale_price 
                                      FROM products 
                                      WHERE id IN ($productIds) AND status = 'active'");
        while ($product = $productsStmt->fetch_assoc()) {
            // Get primary image
            $imgStmt = $conn->prepare("SELECT image_url FROM product_images WHERE product_id = ? AND is_primary = 1 LIMIT 1");
            $imgStmt->bind_param("i", $product['id']);
            $imgStmt->execute();
            $imgResult = $imgStmt->get_result();
            $image = null;
            if ($imgRow = $imgResult->fetch_assoc()) {
                $image = IMAGE_BASE_URL . 'products/' . basename($imgRow['image_url']);
            }
            
            $productDetails[] = [
                'id' => (int)$product['id'],
                'name' => $product['name'],
                'slug' => $product['slug'],
                'price' => (float)$product['price'],
                'sale_price' => $product['sale_price'] ? (float)$product['sale_price'] : null,
                'image' => $image
            ];
        }
    }
    
    $flashSales[] = [
        'id' => (int)$row['id'],
        'title' => $row['title'],
        'description' => $row['description'],
        'discount_type' => $row['discount_type'],
        'discount_value' => (float)$row['discount_value'],
        'start_date' => $row['start_date'],
        'end_date' => $row['end_date'],
        'status' => $row['status'],
        'products' => $productDetails,
        'product_count' => count($productDetails),
        'time_remaining' => strtotime($row['end_date']) - time()
    ];
}

sendSuccess('Flash sales retrieved successfully', [
    'flash_sales' => $flashSales,
    'total' => count($flashSales)
]);

?>

