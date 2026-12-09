<?php
/**
 * Validate Coupon Code API
 * POST /api/coupons/validate.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';

// Only allow POST method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', null, 405);
}

// Get input data
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

$code = strtoupper(trim($input['code'] ?? ''));
$total_amount = isset($input['total_amount']) ? (float)$input['total_amount'] : 0;

// Validation
if (empty($code)) {
    sendValidationError(['code' => 'Coupon code is required']);
}

if ($total_amount <= 0) {
    sendValidationError(['total_amount' => 'Total amount must be greater than 0']);
}

// Get coupon
$stmt = $conn->prepare("SELECT * FROM coupons WHERE code = ? AND status = 'active'");
$stmt->bind_param("s", $code);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    sendError('Invalid coupon code');
}

$coupon = $result->fetch_assoc();

// Check validity dates
$now = date('Y-m-d H:i:s');
if ($now < $coupon['valid_from'] || $now > $coupon['valid_until']) {
    sendError('Coupon has expired or is not yet valid');
}

// Check usage limit
if ($coupon['usage_limit'] && $coupon['used_count'] >= $coupon['usage_limit']) {
    sendError('Coupon usage limit reached');
}

// Check minimum order amount
if ($coupon['min_order_amount'] && $total_amount < $coupon['min_order_amount']) {
    sendError('Minimum order amount of $' . number_format($coupon['min_order_amount'], 2) . ' required');
}

// Calculate discount
$discount = 0;
if ($coupon['discount_type'] === 'percentage') {
    $discount = ($total_amount * $coupon['discount_value']) / 100;
    // Apply max discount if set
    if ($coupon['max_discount_amount'] && $discount > $coupon['max_discount_amount']) {
        $discount = $coupon['max_discount_amount'];
    }
} else {
    $discount = $coupon['discount_value'];
}

// Ensure discount doesn't exceed total
if ($discount > $total_amount) {
    $discount = $total_amount;
}

$final_amount = $total_amount - $discount;

sendSuccess('Coupon validated successfully', [
    'coupon' => [
        'id' => (int)$coupon['id'],
        'code' => $coupon['code'],
        'description' => $coupon['description'],
        'discount_type' => $coupon['discount_type'],
        'discount_value' => (float)$coupon['discount_value']
    ],
    'discount' => round($discount, 2),
    'original_amount' => $total_amount,
    'final_amount' => round($final_amount, 2)
]);

?>

