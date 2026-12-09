<?php
/**
 * Apply Coupon API
 * POST /api/checkout/apply-coupon.php
 * Validates and applies coupon code to checkout
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

// Only POST method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', null, 405);
}

try {
    // Verify authentication (optional)
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $userId = $user['id'];
    
    // Get request data
    $data = json_decode(file_get_contents('php://input'), true);
    $couponCode = $data['coupon_code'] ?? '';
    $subtotal = floatval($data['subtotal'] ?? 0);
    
    if (empty($couponCode)) {
        sendError('Coupon code is required', 400);
    }
    
    global $conn;
    
    // Get coupon
    $couponQuery = "SELECT * FROM coupons WHERE code = ? AND status = 'active'";
    $stmt = $conn->prepare($couponQuery);
    $stmt->bind_param("s", $couponCode);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        sendError('Invalid coupon code', 400);
    }
    
    $coupon = $result->fetch_assoc();
    
    // Check validity dates
    $now = date('Y-m-d H:i:s');
    if ($coupon['valid_from'] && $now < $coupon['valid_from']) {
        sendError('Coupon is not yet valid', 400);
    }
    if ($coupon['valid_until'] && $now > $coupon['valid_until']) {
        sendError('Coupon has expired', 400);
    }
    
    // Check minimum order amount
    if ($subtotal < $coupon['min_order_amount']) {
        sendError('Minimum order amount of $' . $coupon['min_order_amount'] . ' required', 400);
    }
    
    // Check usage limit
    if ($coupon['usage_limit'] && $coupon['used_count'] >= $coupon['usage_limit']) {
        sendError('Coupon usage limit reached', 400);
    }
    
    // Calculate discount
    $discount = 0;
    if ($coupon['discount_type'] === 'percentage') {
        $discount = $subtotal * ($coupon['discount_value'] / 100);
        // Apply max discount if set
        if ($coupon['max_discount_amount'] && $discount > $coupon['max_discount_amount']) {
            $discount = $coupon['max_discount_amount'];
        }
    } else {
        $discount = $coupon['discount_value'];
    }
    
    // Discount cannot exceed subtotal
    if ($discount > $subtotal) {
        $discount = $subtotal;
    }
    
    sendSuccess('Coupon applied successfully', [
        'coupon' => [
            'code' => $coupon['code'],
            'type' => $coupon['discount_type'],
            'value' => (float)$coupon['discount_value'],
            'discount' => (float)round($discount, 2), // Ensure it's always a float
        ],
    ]);
    
} catch (Exception $e) {
    sendError('Failed to apply coupon: ' . $e->getMessage());
}

