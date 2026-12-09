<?php
/**
 * Server-side pricing.
 * Every amount that is charged or stored must come from here, computed from database values.
 * Used by: checkout/summary.php, orders/create.php, payments/stripe/create_intent.php
 */

// Keep in sync with _kFosLensExportPrice in lib/views/fos_lens/fos_lens_editor_screen.dart
const PRICING_FOS_LENS_EXPORT_PRICE = 0.99;

// Keep in sync with WatchFacesConfig.defaultPrice in lib/watch_faces/watch_faces_config.dart
const PRICING_WATCH_FACE_PRICE = 1.99;

// Only used when the admin has never saved tax settings (keeps the previous 10% behaviour)
const PRICING_DEFAULT_TAX_RATE = 10.0;

function pricingSetting($conn, $key, $default = null) {
    $stmt = $conn->prepare("SELECT key_value FROM settings WHERE key_name = ? LIMIT 1");
    if (!$stmt) {
        return $default;
    }
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return ($row && $row['key_value'] !== null && $row['key_value'] !== '') ? $row['key_value'] : $default;
}

/**
 * Tax configuration from the admin Tax Configuration tab (settings table).
 */
function pricingGetTaxConfig($conn) {
    $rate = pricingSetting($conn, 'tax_rate', null);
    return [
        'rate' => $rate === null ? PRICING_DEFAULT_TAX_RATE : max(0.0, (float)$rate),
        'type' => pricingSetting($conn, 'tax_type', 'percentage') === 'fixed' ? 'fixed' : 'percentage',
        'inclusive' => (string)pricingSetting($conn, 'tax_inclusive', '0') === '1',
    ];
}

/**
 * Sale price when set (> 0), otherwise regular price.
 */
function pricingEffectivePrice($price, $salePrice) {
    $sale = (float)$salePrice;
    return round($sale > 0 ? $sale : (float)$price, 2);
}

function pricingCalculateShipping($subtotal, $digitalOnly) {
    if ($digitalOnly) {
        return 0.0;
    }
    return $subtotal >= 500 ? 0.0 : 50.0;
}

/**
 * Tax amount that is ADDED on top of the subtotal.
 * Tax-inclusive mode: prices already contain tax, so nothing is added.
 */
function pricingCalculateTax($subtotal, $digitalOnly, $cfg) {
    if ($digitalOnly || $subtotal <= 0 || $cfg['rate'] <= 0 || $cfg['inclusive']) {
        return 0.0;
    }
    $tax = $cfg['type'] === 'fixed' ? $cfg['rate'] : $subtotal * $cfg['rate'] / 100;
    return round($tax, 2);
}

/**
 * Product with DB-verified price and digital flag. Returns null if product does not exist.
 */
function pricingProduct($conn, $productId) {
    $stmt = $conn->prepare("SELECT name, price, sale_price, COALESCE(is_digital, 0) AS is_digital FROM products WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }
    return [
        'name' => $row['name'],
        'price' => pricingEffectivePrice($row['price'], $row['sale_price']),
        'is_digital' => (int)$row['is_digital'] === 1,
    ];
}

/**
 * Coupon discount, same rules as orders/create.php.
 */
function pricingCouponDiscount($conn, $code, $subtotal) {
    if (!is_string($code) || trim($code) === '') {
        return 0.0;
    }
    $stmt = $conn->prepare("SELECT * FROM coupons WHERE code = ? AND status = 'active'");
    $stmt->bind_param("s", $code);
    $stmt->execute();
    $coupon = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$coupon) {
        return 0.0;
    }

    $now = date('Y-m-d H:i:s');
    $valid = $subtotal >= (float)$coupon['min_order_amount']
        && (!$coupon['valid_from'] || $now >= $coupon['valid_from'])
        && (!$coupon['valid_until'] || $now <= $coupon['valid_until'])
        && (!$coupon['usage_limit'] || $coupon['used_count'] < $coupon['usage_limit']);
    if (!$valid) {
        return 0.0;
    }

    if ($coupon['discount_type'] === 'percentage') {
        $discount = $subtotal * ((float)$coupon['discount_value'] / 100);
        if ($coupon['max_discount_amount'] && $discount > (float)$coupon['max_discount_amount']) {
            $discount = (float)$coupon['max_discount_amount'];
        }
    } else {
        $discount = (float)$coupon['discount_value'];
    }
    return round(min($discount, $subtotal), 2);
}

/**
 * Total the customer must pay, computed entirely on the server.
 *  - $purpose 'fos_lens' : fixed export fee
 *  - $items non-empty    : direct items (watch face quick pay); price from DB by product_id
 *  - otherwise           : the user's cart
 * Throws Exception with a client-safe message on invalid input.
 */
function pricingComputePaymentTotal($conn, $userId, array $items, $couponCode, $purpose) {
    $cfg = pricingGetTaxConfig($conn);

    if ($purpose === 'fos_lens') {
        $cfgPrice = pricingSetting($conn, 'fos_lens_export_price', null);
        $subtotal = ($cfgPrice !== null && (float)$cfgPrice > 0) ? round((float)$cfgPrice, 2) : PRICING_FOS_LENS_EXPORT_PRICE;
        $digitalOnly = true;
    } elseif ($purpose === 'watch_face') {
        $cfgPrice = pricingSetting($conn, 'watch_face_price', null);
        $subtotal = ($cfgPrice !== null && (float)$cfgPrice > 0) ? round((float)$cfgPrice, 2) : PRICING_WATCH_FACE_PRICE;
        $digitalOnly = true;
    } elseif (count($items) > 0) {
        $subtotal = 0.0;
        $digitalOnly = true;
        foreach ($items as $item) {
            $productId = is_array($item) && isset($item['product_id']) ? (int)$item['product_id'] : 0;
            $qty = is_array($item) ? max(1, min(99, (int)($item['quantity'] ?? 1))) : 1;
            $product = $productId > 0 ? pricingProduct($conn, $productId) : null;
            if (!$product) {
                throw new Exception('Invalid product in payment');
            }
            if ($product['is_digital']) {
                $qty = 1;
            } else {
                $digitalOnly = false;
            }
            $subtotal += $product['price'] * $qty;
        }
    } else {
        $stmt = $conn->prepare(
            "SELECT c.quantity, p.price, p.sale_price, COALESCE(p.is_digital, 0) AS is_digital
             FROM cart c
             INNER JOIN products p ON c.product_id = p.id
             WHERE c.user_id = ?"
        );
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();

        $subtotal = 0.0;
        $digitalOnly = true;
        $rows = 0;
        while ($row = $result->fetch_assoc()) {
            $rows++;
            $subtotal += pricingEffectivePrice($row['price'], $row['sale_price']) * (int)$row['quantity'];
            if ((int)$row['is_digital'] !== 1) {
                $digitalOnly = false;
            }
        }
        $stmt->close();
        if ($rows === 0) {
            throw new Exception('Cart is empty');
        }
    }

    $subtotal = round($subtotal, 2);
    $discount = pricingCouponDiscount($conn, $couponCode, $subtotal);
    $shipping = pricingCalculateShipping($subtotal, $digitalOnly);
    $tax = pricingCalculateTax($subtotal, $digitalOnly, $cfg);
    $total = round($subtotal + $shipping + $tax - $discount, 2);

    return [
        'subtotal' => $subtotal,
        'shipping' => $shipping,
        'tax' => $tax,
        'discount' => $discount,
        'total' => $total,
        'digital_only' => $digitalOnly,
    ];
}
