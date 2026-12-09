<?php
/**
 * Download Invoice API
 * GET /api/orders/invoice.php?order_id={id}
 * Returns invoice data (uses existing orders and order_items tables)
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

try {
    // Verify authentication (optional)
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $userId = $user['id'];
    
    $orderId = isset($_GET['order_id']) ? intval($_GET['order_id']) : 0;
    $format = $_GET['format'] ?? 'json';
    
    if (!$orderId) {
        sendValidationError(['order_id' => 'Order ID is required']);
    }
    
    // Get order with addresses (same structure as order details API)
    $orderQuery = "
        SELECT 
            o.*,
            u.name as customer_name,
            u.email as customer_email,
            u.phone as customer_phone,
            
            -- Shipping Address
            sa.id as shipping_address_id,
            sa.name as shipping_name,
            sa.phone as shipping_phone,
            sa.address_line1 as shipping_address_line1,
            sa.address_line2 as shipping_address_line2,
            sa.city as shipping_city,
            sa.state as shipping_state,
            sa.pincode as shipping_pincode,
            
            -- Billing Address
            ba.id as billing_address_id,
            ba.name as billing_name,
            ba.phone as billing_phone,
            ba.address_line1 as billing_address_line1,
            ba.address_line2 as billing_address_line2,
            ba.city as billing_city,
            ba.state as billing_state,
            ba.pincode as billing_pincode
            
        FROM orders o
        INNER JOIN users u ON o.user_id = u.id
        LEFT JOIN user_addresses sa ON o.shipping_address_id = sa.id AND sa.user_id = u.id
        LEFT JOIN user_addresses ba ON o.billing_address_id = ba.id AND ba.user_id = u.id
        WHERE o.id = ? AND o.user_id = ?
    ";
    $stmt = $conn->prepare($orderQuery);
    $stmt->bind_param("ii", $orderId, $userId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    
    if (!$order) {
        sendNotFound('Order not found');
    }
    
    // Get order items
    $itemsQuery = "
        SELECT oi.*, p.name as product_name, p.sku as product_sku
        FROM order_items oi
        LEFT JOIN products p ON oi.product_id = p.id
        WHERE oi.order_id = ?
    ";
    $stmt = $conn->prepare($itemsQuery);
    $stmt->bind_param("i", $orderId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $items = [];
    while ($item = $result->fetch_assoc()) {
        $items[] = [
            'product_name' => $item['product_name'],
            'sku' => $item['product_sku'],
            'quantity' => (int)$item['quantity'],
            'price' => floatval($item['price']),
            'total' => floatval($item['total'])
        ];
    }
    
    // Get shipping address (from JOIN or parse from text field)
    $shippingAddress = null;
    if (!empty($order['shipping_address_id']) && !empty($order['shipping_name'])) {
        $shippingAddress = [
            'name' => $order['shipping_name'],
            'phone' => $order['shipping_phone'],
            'address_line1' => $order['shipping_address_line1'],
            'address_line2' => $order['shipping_address_line2'],
            'city' => $order['shipping_city'],
            'state' => $order['shipping_state'],
            'pincode' => $order['shipping_pincode'],
            'country' => 'India'
        ];
    } elseif (!empty($order['shipping_address'])) {
        $addressData = json_decode($order['shipping_address'], true);
        if ($addressData) {
            $shippingAddress = $addressData;
        }
    }
    
    // Get billing address
    $billingAddress = null;
    if (!empty($order['billing_address_id']) && !empty($order['billing_name'])) {
        $billingAddress = [
            'name' => $order['billing_name'],
            'phone' => $order['billing_phone'],
            'address_line1' => $order['billing_address_line1'],
            'address_line2' => $order['billing_address_line2'],
            'city' => $order['billing_city'],
            'state' => $order['billing_state'],
            'pincode' => $order['billing_pincode'],
            'country' => 'India'
        ];
    } elseif (!empty($order['billing_address'])) {
        $billingData = json_decode($order['billing_address'], true);
        if ($billingData) {
            $billingAddress = $billingData;
        }
    }
    
    // If no billing address, use shipping address
    if (!$billingAddress && $shippingAddress) {
        $billingAddress = $shippingAddress;
    }
    
    // Get store settings
    $settingsQuery = "SELECT key_name, key_value FROM settings WHERE key_name IN ('store_name', 'store_email', 'store_phone', 'store_address')";
    $settingsResult = $conn->query($settingsQuery);
    $settings = [];
    while ($row = $settingsResult->fetch_assoc()) {
        $settings[$row['key_name']] = $row['key_value'];
    }
    
    $invoiceData = [
        'invoice_number' => 'INV-' . $order['order_number'],
        'order_number' => $order['order_number'],
        'order_date' => $order['order_date'],
        'invoice_date' => date('Y-m-d'),
        'store' => [
            'name' => $settings['store_name'] ?? 'E-Commerce Store',
            'email' => $settings['store_email'] ?? '',
            'phone' => $settings['store_phone'] ?? '',
            'address' => $settings['store_address'] ?? ''
        ],
        'customer' => [
            'name' => $order['customer_name'],
            'email' => $order['customer_email'],
            'phone' => $order['customer_phone']
        ],
        'shipping_address' => $shippingAddress ? [
            'name' => $shippingAddress['name'],
            'phone' => $shippingAddress['phone'],
            'address_line1' => $shippingAddress['address_line1'],
            'address_line2' => $shippingAddress['address_line2'],
            'city' => $shippingAddress['city'],
            'state' => $shippingAddress['state'],
            'pincode' => $shippingAddress['pincode'],
            'country' => 'India'
        ] : null,
        'billing_address' => $billingAddress ? [
            'name' => $billingAddress['name'],
            'phone' => $billingAddress['phone'],
            'address_line1' => $billingAddress['address_line1'],
            'address_line2' => $billingAddress['address_line2'],
            'city' => $billingAddress['city'],
            'state' => $billingAddress['state'],
            'pincode' => $billingAddress['pincode'],
            'country' => 'India'
        ] : null,
        'items' => $items,
        'summary' => [
            'subtotal' => round(floatval($order['subtotal'] ?? 0), 2),
            'shipping_charges' => round(floatval($order['shipping_amount'] ?? $order['shipping_charges'] ?? $order['shipping_cost'] ?? 0), 2),
            'tax' => round(floatval($order['tax_amount'] ?? $order['tax'] ?? 0), 2),
            'discount' => round(floatval($order['discount_amount'] ?? $order['discount'] ?? 0), 2),
            'total' => round(floatval($order['total_amount']), 2)
        ],
        'payment' => [
            'method' => $order['payment_method'],
            'status' => $order['payment_status']
        ],
        'status' => $order['status'],
        'tracking_number' => $order['tracking_number'] ?? null
    ];
    
    // Get user token for invoice URL
    $headers = getallheaders();
    $userToken = null;
    
    // Get token from Authorization header
    if (isset($headers['Authorization'])) {
        $authHeader = $headers['Authorization'];
        if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
            $userToken = $matches[1];
        }
    }
    
    // Fallback to GET/POST parameter
    if (!$userToken && isset($_GET['token'])) {
        $userToken = $_GET['token'];
    }
    
    if (!$userToken && isset($_POST['token'])) {
        $userToken = $_POST['token'];
    }
    
    // If still no token, get from database
    if (!$userToken) {
        $columnCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'api_token'");
        if ($columnCheck && $columnCheck->num_rows > 0) {
            $stmt = $conn->prepare("SELECT api_token FROM users WHERE id = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $userToken = $row['api_token'];
            }
        }
    }
    
    // If still no token, generate one (for backward compatibility)
    if (!$userToken) {
        $tokenData = $userId . ':' . bin2hex(random_bytes(8));
        $userToken = base64_encode($tokenData);
    }
    
    // Always generate invoice URL (for download/view option)
    // Use rawurlencode for proper URL encoding
    $invoiceUrl = BASE_URL . 'api/invoice/view.php?id=' . $orderId . '&token=' . rawurlencode($userToken);
    
    if ($format === 'pdf' || $format === 'html') {
        // Return invoice view URL (mobile-friendly HTML page that can be printed as PDF)
        sendSuccess('Invoice URL generated', [
            'invoice_url' => $invoiceUrl,
            'download_url' => $invoiceUrl . '&print=1', // Auto-print version
            'invoice_data' => $invoiceData,
            'note' => 'Open invoice_url in browser to view/print invoice. Use download_url for auto-print. Mobile-friendly design.'
        ]);
    } else {
        // Return JSON data with invoice URL included
        $invoiceData['invoice_url'] = $invoiceUrl;
        $invoiceData['download_url'] = $invoiceUrl . '&print=1';
        sendSuccess('Invoice data retrieved successfully', $invoiceData);
    }
    
} catch (Exception $e) {
    sendError('Failed to get invoice: ' . $e->getMessage());
}

