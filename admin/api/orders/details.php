<?php
/**
 * Get Order Details API
 * GET /api/orders/details.php?id={order_id}
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/image_helper.php';

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}

$userId = $user['id'];

// Get order ID
$orderId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($orderId <= 0) {
    sendValidationError(['id' => 'Order ID is required']);
}

// Get order details with addresses and payment method
$stmt = $conn->prepare("
    SELECT 
        o.*,
        u.name as customer_name,
        u.email as customer_email,
        u.phone as customer_phone,
        
        -- Shipping Address (from user_addresses if available, else from text field)
        sa.id as shipping_address_id,
        sa.name as shipping_name,
        sa.phone as shipping_phone,
        sa.address_line1 as shipping_address_line1,
        sa.address_line2 as shipping_address_line2,
        sa.city as shipping_city,
        sa.state as shipping_state,
        sa.pincode as shipping_pincode,
        sa.type as shipping_address_type,
        
        -- Billing Address
        ba.id as billing_address_id,
        ba.name as billing_name,
        ba.phone as billing_phone,
        ba.address_line1 as billing_address_line1,
        ba.address_line2 as billing_address_line2,
        ba.city as billing_city,
        ba.state as billing_state,
        ba.pincode as billing_pincode,
        
        -- Payment Method
        pm.id as payment_method_id,
        pm.type as payment_method_type,
        pm.provider as payment_provider,
        pm.card_number as card_last_4,
        pm.card_holder_name,
        pm.upi_id,
        pm.wallet_type,
        pm.bank_name
        
    FROM orders o
    INNER JOIN users u ON o.user_id = u.id
    LEFT JOIN user_addresses sa ON o.shipping_address_id = sa.id AND sa.user_id = u.id
    LEFT JOIN user_addresses ba ON o.billing_address_id = ba.id AND ba.user_id = u.id
    LEFT JOIN user_payment_methods pm ON o.payment_method_id = pm.id AND pm.user_id = u.id
    WHERE o.id = ? AND o.user_id = ?
");

$stmt->bind_param("ii", $orderId, $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    sendNotFound('Order not found');
}

$order = $result->fetch_assoc();

// Get order items
$itemsStmt = $conn->prepare("
    SELECT 
        oi.*,
        p.name as product_name,
        p.slug as product_slug,
        p.sku as product_sku,
        COALESCE(p.is_digital, 0) as is_digital,
        p.category_id,
        (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as product_image
    FROM order_items oi
    INNER JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ?
    ORDER BY oi.id ASC
");

$itemsStmt->bind_param("i", $orderId);
$itemsStmt->execute();
$itemsResult = $itemsStmt->get_result();

$items = [];
$subtotal = 0;
while ($item = $itemsResult->fetch_assoc()) {
    $imageUrl = '';
    if (!empty($item['product_image'])) {
        $imageUrl = getVerifiedImageUrl($item['product_image']);
    }

    // Build full image URL if relative
    if (!empty($imageUrl) && !str_starts_with($imageUrl, 'http')) {
        if (str_starts_with($imageUrl, '/')) {
            $imageUrl = BASE_URL . $imageUrl;
        }
        else {
            $imageUrl = BASE_URL . '/uploads/products/' . $imageUrl;
        }
    }

    $itemTotal = floatval($item['price']) * (int)$item['quantity'];
    $subtotal += $itemTotal;

    $items[] = [
        'id' => (int)$item['id'],
        'product_id' => (int)$item['product_id'],
        'product_name' => $item['product_name'],
        'product_slug' => $item['product_slug'],
        'product_sku' => $item['product_sku'],
        'quantity' => (int)$item['quantity'],
        'price' => floatval($item['price']),
        'total' => $itemTotal,
        'image' => $imageUrl,
        'is_digital' => (int)($item['is_digital'] ?? 0) === 1,
        'category_id' => (int)($item['category_id'] ?? 0),
    ];
}

// Get shipping address (from JOIN or parse from text field)
$address = null;
if (!empty($order['shipping_address_id']) && !empty($order['shipping_name'])) {
    // Use data from JOIN
    $address = [
        'id' => (int)$order['shipping_address_id'],
        'name' => $order['shipping_name'],
        'phone' => $order['shipping_phone'],
        'address_line1' => $order['shipping_address_line1'],
        'address_line2' => $order['shipping_address_line2'],
        'city' => $order['shipping_city'],
        'state' => $order['shipping_state'],
        'pincode' => $order['shipping_pincode'],
        'type' => $order['shipping_address_type'] ?? 'home',
    ];
}
elseif (!empty($order['shipping_address'])) {
    // Parse from JSON text field (for old orders)
    $addressData = json_decode($order['shipping_address'], true);
    if ($addressData) {
        $address = $addressData;
    }
}

// Get billing address
$billingAddress = null;
if (!empty($order['billing_address_id']) && !empty($order['billing_name'])) {
    $billingAddress = [
        'id' => (int)$order['billing_address_id'],
        'name' => $order['billing_name'],
        'phone' => $order['billing_phone'],
        'address_line1' => $order['billing_address_line1'],
        'address_line2' => $order['billing_address_line2'],
        'city' => $order['billing_city'],
        'state' => $order['billing_state'],
        'pincode' => $order['billing_pincode'],
    ];
}
elseif (!empty($order['billing_address'])) {
    $billingData = json_decode($order['billing_address'], true);
    if ($billingData) {
        $billingAddress = $billingData;
    }
}

// Get payment method details
$paymentMethodDetails = null;
if (!empty($order['payment_method_id']) && !empty($order['payment_method_type'])) {
    $paymentMethodDetails = [
        'id' => (int)$order['payment_method_id'],
        'type' => $order['payment_method_type'],
        'provider' => $order['payment_provider'],
        'card_last_4' => $order['card_last_4'],
        'card_holder_name' => $order['card_holder_name'],
        'upi_id' => $order['upi_id'],
        'wallet_type' => $order['wallet_type'],
        'bank_name' => $order['bank_name'],
    ];
}

$orderData = [
    'id' => (int)$order['id'],
    'order_number' => $order['order_number'] ?? 'ORD' . str_pad($order['id'], 6, '0', STR_PAD_LEFT),
    'status' => $order['status'] ?? 'pending',
    'payment_status' => $order['payment_status'] ?? 'pending',
    'subtotal' => $subtotal,
    'shipping_amount' => floatval($order['shipping_amount'] ?? 0),
    'tax_amount' => floatval($order['tax_amount'] ?? 0),
    'discount_amount' => floatval($order['discount_amount'] ?? 0),
    'total_amount' => floatval($order['total_amount']),
    'payment_method' => $order['payment_method'] ?? 'cash_on_delivery',
    'payment_method_details' => $paymentMethodDetails,
    'tracking_number' => $order['tracking_number'] ?? null,
    'created_at' => $order['created_at'],
    'updated_at' => $order['updated_at'],
    'items' => $items,
    'shipping_address' => $address,
    'billing_address' => $billingAddress ?: $address, // Fallback to shipping if billing not set
    'customer' => [
        'name' => $order['customer_name'],
        'email' => $order['customer_email'],
        'phone' => $order['customer_phone'],
    ],
];

sendSuccess('Order details retrieved successfully', $orderData);

?>

