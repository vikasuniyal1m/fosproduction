<?php
/**
 * Checkout Summary API
 * GET /api/checkout/summary.php
 * Returns checkout summary with cart items, addresses, payment methods, and calculated totals
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/image_helper.php';
require_once __DIR__ . '/../helpers/pricing.php';
require_once __DIR__ . '/../../includes/stock-helper.php';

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
    
    global $conn;
    
    // Get cart items - use cart table (not cart_items)
    $cartQuery = "SELECT 
        c.id,
        c.product_id,
        c.quantity,
        c.size,
        c.color,
        c.variant_id,
        p.name as product_name,
        p.slug as product_slug,
        p.sku as product_sku,
        p.price,
        p.sale_price,
        p.stock_quantity,
        COALESCE(p.is_digital, 0) as is_digital,
        COALESCE(
            (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1),
            (SELECT image_url FROM product_images WHERE product_id = p.id ORDER BY id ASC LIMIT 1)
        ) as image
    FROM cart c
    INNER JOIN products p ON c.product_id = p.id
    WHERE c.user_id = ?
    ORDER BY c.created_at DESC";
    
    $stmt = $conn->prepare($cartQuery);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $items = [];
    $subtotal = 0;
    $hasPhysicalItems = false;

    while ($row = $result->fetch_assoc()) {
        $price = pricingEffectivePrice($row['price'], $row['sale_price']);
        $itemTotal = $price * $row['quantity'];
        $subtotal += $itemTotal;

        $isDigital = (int)($row['is_digital'] ?? 0) === 1;

        if (!$isDigital) {
            $hasPhysicalItems = true;
        }

        $imageUrl = '';
        if (!empty($row['image'])) {
            $imageUrl = getVerifiedImageUrl($row['image']);
        }
        
        $items[] = [
            'id' => (int)$row['id'],
            'product_id' => (int)$row['product_id'],
            'product_name' => $row['product_name'],
            'product_slug' => $row['product_slug'],
            'product_sku' => $row['product_sku'],
            'quantity' => (int)$row['quantity'],
            'price' => (float)$price,
            'item_total' => (float)$itemTotal,
            'size' => $row['size'],
            'color' => $row['color'],
            'variant_id' => $row['variant_id'] ? (int)$row['variant_id'] : null,
            'image' => $imageUrl,
            'stock_quantity' => $row['stock_quantity'] !== null ? (int)$row['stock_quantity'] : null,
            'in_stock' => productIsInStock($row['stock_quantity'], $isDigital),
            'is_digital' => $isDigital,
        ];
    }
    
    // Get user addresses
    // Note: Table uses 'name' not 'full_name', 'pincode' not 'postal_code', no 'is_deleted' column
    $addressQuery = "SELECT * FROM user_addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC";
    $stmt = $conn->prepare($addressQuery);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $addresses = [];
    while ($row = $result->fetch_assoc()) {
        $addresses[] = [
            'id' => (int)$row['id'],
            'type' => $row['type'] ?? 'home',
            'full_name' => $row['name'] ?? '', // Map 'name' to 'full_name'
            'phone' => $row['phone'] ?? '',
            'address_line1' => $row['address_line1'] ?? '',
            'address_line2' => $row['address_line2'] ?? '',
            'city' => $row['city'] ?? '',
            'state' => $row['state'] ?? '',
            'postal_code' => $row['pincode'] ?? '', // Map 'pincode' to 'postal_code'
            'country' => $row['country'] ?? 'India', // Default country if not exists
            'is_default' => (bool)($row['is_default'] ?? false),
        ];
    }
    
    // Get payment methods
    // Note: Table uses 'is_active' not 'is_deleted', 'card_expiry_month/year' not 'expiry_month/year'
    $paymentQuery = "SELECT * FROM user_payment_methods WHERE user_id = ? AND is_active = 1 ORDER BY is_default DESC, created_at DESC";
    $stmt = $conn->prepare($paymentQuery);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $paymentMethods = [];
    while ($row = $result->fetch_assoc()) {
        $paymentMethods[] = [
            'id' => (int)$row['id'],
            'type' => $row['type'] ?? 'card',
            'provider' => $row['provider'] ?? '',
            'card_number' => $row['card_number'] ?? null, // Already last 4 digits in table
            'card_holder_name' => $row['card_holder_name'] ?? '',
            'expiry_month' => $row['card_expiry_month'] ?? null, // Map 'card_expiry_month' to 'expiry_month'
            'expiry_year' => $row['card_expiry_year'] ?? null, // Map 'card_expiry_year' to 'expiry_year'
            'upi_id' => $row['upi_id'] ?? null,
            'wallet_type' => $row['wallet_type'] ?? null,
            'account_number' => $row['account_number'] ?? null, // Already last 4 digits in table
            'ifsc_code' => $row['ifsc_code'] ?? null, // May not exist in table
            'is_default' => (bool)($row['is_default'] ?? false),
        ];
    }
    
    // Always add COD as an option (even if no saved payment methods)
    // COD doesn't need to be saved in database, it's always available
    $codMethod = [
        'id' => 0, // Special ID for COD
        'type' => 'cod',
        'provider' => 'Cash on Delivery',
        'card_number' => null,
        'card_holder_name' => null,
        'expiry_month' => null,
        'expiry_year' => null,
        'upi_id' => null,
        'wallet_type' => null,
        'account_number' => null,
        'ifsc_code' => null,
        'is_default' => count($paymentMethods) === 0, // Default if no other methods
    ];
    
    // Add COD at the beginning if no payment methods, or at the end if methods exist
    if (count($paymentMethods) === 0) {
        $paymentMethods[] = $codMethod;
    } else {
        // Add COD at the end
        $paymentMethods[] = $codMethod;
    }

    // Check if the whole cart is digital-only
    $digitalOnly = count($items) > 0 && !$hasPhysicalItems;
    
    // Shipping and tax come from server rules + admin Tax Configuration (settings table)
    $shippingCharges = pricingCalculateShipping($subtotal, $digitalOnly);
    $tax = pricingCalculateTax($subtotal, $digitalOnly, pricingGetTaxConfig($conn));
    
    // Total
    $total = $subtotal + $shippingCharges + $tax;
    
    sendSuccess('Checkout summary retrieved successfully', [
        'items' => $items,
        'addresses' => $addresses,
        'payment_methods' => $paymentMethods,
        'summary' => [
            'subtotal' => round($subtotal, 2),
            'shipping_charges' => round($shippingCharges, 2),
            'tax' => round($tax, 2),
            'discount' => 0,
            'total' => round($total, 2),
            'total_items' => count($items),
        ],
    ]);
    
} catch (Exception $e) {
    sendError('Failed to get checkout summary: ' . $e->getMessage());
}

