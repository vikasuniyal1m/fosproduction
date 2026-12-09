<?php
/**
 * Available Coupons API
 * GET /api/checkout/available-coupons.php
 * Returns all applicable coupons for the current cart subtotal
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

// Only GET method
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', null, 405);
}

try {
    // Verify authentication (optional)
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $userId = $user['id'];
    
    // Get subtotal from query parameter (optional, for filtering)
    $subtotal = floatval($_GET['subtotal'] ?? 0);
    
    global $conn;
    
    // Get all active coupons
    $couponQuery = "SELECT * FROM coupons WHERE status = 'active'";
    $result = $conn->query($couponQuery);
    
    $availableCoupons = [];
    $now = date('Y-m-d H:i:s');
    
    // Get coupons user has already used in previous orders
    // Note: This check is optional - if coupon_code column doesn't exist, we'll skip it
    $usedCouponCodes = [];
    try {
        // Check if coupon_code column exists in orders table
        $checkColumn = $conn->query("SHOW COLUMNS FROM orders LIKE 'coupon_code'");
        if ($checkColumn && $checkColumn->num_rows > 0) {
            $usedCouponsQuery = "SELECT DISTINCT coupon_code FROM orders WHERE user_id = ? AND coupon_code IS NOT NULL AND coupon_code != ''";
            $stmt = $conn->prepare($usedCouponsQuery);
            if ($stmt) {
                $stmt->bind_param("i", $userId);
                $stmt->execute();
                $usedCouponsResult = $stmt->get_result();
                while ($usedRow = $usedCouponsResult->fetch_assoc()) {
                    $usedCouponCodes[] = $usedRow['coupon_code'];
                }
                $stmt->close();
            }
        }
    } catch (Exception $e) {
        // If column doesn't exist or query fails, just continue with empty array
        // This means we won't filter out used coupons, which is acceptable
        $usedCouponCodes = [];
    }
    
    // Check if we should return all coupons or only available ones
    // If subtotal is 0 or not provided, return all coupons (for coupons screen)
    // Otherwise, return only applicable coupons (for checkout)
    $returnAll = !isset($_GET['subtotal']) || floatval($_GET['subtotal']) == 0;
    
    while ($row = $result->fetch_assoc()) {
        // Check validity dates
        if ($row['valid_from'] && $now < $row['valid_from']) {
            continue; // Not yet valid
        }
        if ($row['valid_until'] && $now > $row['valid_until']) {
            continue; // Expired
        }
        
        // Check usage limit
        if ($row['usage_limit'] && $row['used_count'] >= $row['usage_limit']) {
            continue; // Usage limit reached
        }
        
        // Check if user has already used this coupon
        $isUsed = in_array($row['code'], $usedCouponCodes);
        
        // If returning all coupons, include used ones but mark them
        // If returning only available, skip used ones
        if (!$returnAll && $isUsed) {
            continue; // Skip used coupons when filtering for checkout
        }
        
        // Check minimum order amount (only when filtering for checkout)
        if (!$returnAll && $subtotal > 0 && $subtotal < $row['min_order_amount']) {
            continue; // Minimum order amount not met
        }
        
        // Calculate potential discount
        $discount = 0;
        if ($subtotal > 0) {
            if ($row['discount_type'] === 'percentage') {
                $discount = $subtotal * ($row['discount_value'] / 100);
                // Apply max discount if set
                if ($row['max_discount_amount'] && $discount > $row['max_discount_amount']) {
                    $discount = $row['max_discount_amount'];
                }
            } else {
                $discount = $row['discount_value'];
            }
            
            // Discount cannot exceed subtotal
            if ($discount > $subtotal) {
                $discount = $subtotal;
            }
        }
        
        $availableCoupons[] = [
            'code' => $row['code'],
            'type' => $row['discount_type'],
            'value' => (float)$row['discount_value'],
            'min_order_amount' => (float)$row['min_order_amount'],
            'max_discount' => $row['max_discount_amount'] ? (float)$row['max_discount_amount'] : null,
            'discount' => (float)round($discount, 2), // Ensure it's always a float, not int
            'description' => getCouponDescription($row, $discount),
            'valid_until' => $row['valid_until'],
            'is_used' => $isUsed, // Mark if user has already used this coupon
        ];
    }
    
    sendSuccess('Available coupons retrieved successfully', [
        'coupons' => $availableCoupons,
        'count' => count($availableCoupons),
    ]);
    
} catch (Exception $e) {
    sendError('Failed to get available coupons: ' . $e->getMessage());
}

/**
 * Get coupon description
 */
function getCouponDescription($coupon, $discount) {
    $desc = '';
    
    if ($coupon['discount_type'] === 'percentage') {
        $desc = "Get {$coupon['discount_value']}% off";
        if ($coupon['max_discount_amount']) {
            $desc .= " (up to \${$coupon['max_discount_amount']})";
        }
    } else {
        $desc = "Get \${$coupon['discount_value']} off";
    }
    
    if ($coupon['min_order_amount'] > 0) {
        $desc .= " on orders above \${$coupon['min_order_amount']}";
    }
    
    if ($discount > 0) {
        $desc .= " - Save \${$discount}";
    }
    
    return $desc;
}

