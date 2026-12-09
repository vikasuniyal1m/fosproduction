<?php
/**
 * Get Available Coupons API
 * GET /api/coupons/available.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';

$now = date('Y-m-d H:i:s');

$stmt = $conn->prepare("SELECT * FROM coupons 
                        WHERE status = 'active' 
                        AND valid_from <= ? 
                        AND valid_until >= ?
                        AND (usage_limit IS NULL OR used_count < usage_limit)
                        ORDER BY discount_value DESC, created_at DESC");
$stmt->bind_param("ss", $now, $now);
$stmt->execute();
$result = $stmt->get_result();

$coupons = [];
while ($row = $result->fetch_assoc()) {
    $coupons[] = [
        'id' => (int)$row['id'],
        'code' => $row['code'],
        'description' => $row['description'],
        'discount_type' => $row['discount_type'],
        'discount_value' => (float)$row['discount_value'],
        'min_order_amount' => (float)$row['min_order_amount'],
        'max_discount_amount' => (float)$row['max_discount_amount'],
        'usage_limit' => $row['usage_limit'] ? (int)$row['usage_limit'] : null,
        'used_count' => (int)$row['used_count'],
        'valid_from' => $row['valid_from'],
        'valid_until' => $row['valid_until']
    ];
}

sendSuccess('Available coupons retrieved successfully', [
    'coupons' => $coupons,
    'total' => count($coupons)
]);

?>

