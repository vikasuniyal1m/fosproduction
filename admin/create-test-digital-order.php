<?php
/**
 * Create one test order with a digital product for a user (by email).
 * Open in browser: create-test-digital-order.php?email=vikasuniyal222@gmail.com
 * After running, use test-digital-download.html and "Load my digital products".
 */

require_once __DIR__ . '/includes/db.php';

header('Content-Type: text/html; charset=utf-8');

$email = trim($_GET['email'] ?? 'vikasuniyal222@gmail.com');
if (empty($email)) {
    echo '<p>Usage: create-test-digital-order.php?email=your@email.com</p>';
    exit;
}

$conn->set_charset("utf8mb4");

// 1) Find user
$stmt = $conn->prepare("SELECT id, name FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
if (!$user) {
    echo '<p style="color:red;">User not found: ' . htmlspecialchars($email) . '</p>';
    exit;
}
$userId = (int) $user['id'];

// 2) Find a digital product (is_digital=1, digital_file_path set), else find any product and make it digital
$stmt = $conn->prepare("SELECT id, name, price FROM products WHERE is_digital = 1 AND digital_file_path IS NOT NULL AND digital_file_path != '' LIMIT 1");
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();

if (!$product) {
    // Set first available product as digital with themsong.mp4
    $stmt = $conn->prepare("SELECT id, name, price FROM products LIMIT 1");
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    if (!$product) {
        echo '<p style="color:red;">No product found. Add at least one product in panel.</p>';
        exit;
    }
    $pid = (int) $product['id'];
    $digitalPath = 'themsong.mp4';
    $up = $conn->prepare("UPDATE products SET is_digital = 1, digital_file_path = ? WHERE id = ?");
    $up->bind_param("si", $digitalPath, $pid);
    $up->execute();
    $product = ['id' => $pid, 'name' => $product['name'], 'price' => $product['price']];
}

$productId = (int) $product['id'];
$productName = $product['name'];
$price = (float) $product['price'];
if ($price <= 0) {
    $price = 1.0;
}
$quantity = 1;
$itemTotal = $price * $quantity;

// 3) Get or create user address (orders need shipping_address_id)
$stmt = $conn->prepare("SELECT id FROM user_addresses WHERE user_id = ? LIMIT 1");
$stmt->bind_param("i", $userId);
$stmt->execute();
$addr = $stmt->get_result()->fetch_assoc();

if (!$addr) {
    $stmt = $conn->prepare("INSERT INTO user_addresses (user_id, name, phone, address_line1, city, state, pincode, type) VALUES (?, ?, ?, ?, ?, ?, ?, 'home')");
    $name = $user['name'] ?? 'Test User';
    $phone = '0000000000';
    $line1 = 'Test Address';
    $city = 'City';
    $state = 'State';
    $pincode = '110001';
    $stmt->bind_param("issssss", $userId, $name, $phone, $line1, $city, $state, $pincode);
    $stmt->execute();
    $addressId = (int) $conn->insert_id;
} else {
    $addressId = (int) $addr['id'];
}

$addressJson = json_encode(['name' => 'Test', 'phone' => '0', 'address_line1' => 'Test', 'city' => 'City', 'state' => 'State', 'pincode' => '110001']);

// 4) Create order
$orderNumber = 'ORD-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
$status = 'confirmed';
$paymentStatus = 'paid';
$paymentMethod = 'cod';
$shippingCost = 0.0;
$taxAmount = 0.0;
$discountAmount = 0.0;
$totalAmount = $itemTotal;
$orderNotes = 'Test digital order (create-test-digital-order.php)';

// Omit payment_method_id so it stays NULL (FK references user_payment_methods)
$stmt = $conn->prepare("INSERT INTO orders (
    user_id, order_number, status, payment_status, payment_method,
    shipping_cost, tax_amount, discount_amount, total_amount,
    shipping_address_id, billing_address_id,
    shipping_address, billing_address, order_notes
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->bind_param(
    "issssddddiisss",
    $userId,
    $orderNumber,
    $status,
    $paymentStatus,
    $paymentMethod,
    $shippingCost,
    $taxAmount,
    $discountAmount,
    $totalAmount,
    $addressId,
    $addressId,
    $addressJson,
    $addressJson,
    $orderNotes
);
if (!$stmt->execute()) {
    echo '<p style="color:red;">Order insert failed: ' . htmlspecialchars($conn->error) . '</p>';
    exit;
}
$orderId = (int) $conn->insert_id;

// 5) Create order item
$stmt = $conn->prepare("INSERT INTO order_items (order_id, product_id, variant_id, product_name, price, quantity, total) VALUES (?, ?, NULL, ?, ?, ?, ?)");
$totalInt = (int) round($itemTotal);
$stmt->bind_param("iisddi", $orderId, $productId, $productName, $price, $quantity, $totalInt);
if (!$stmt->execute()) {
    echo '<p style="color:red;">Order item insert failed: ' . htmlspecialchars($conn->error) . '</p>';
    exit;
}
$orderItemId = (int) $conn->insert_id;

$baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'https') . '://' . ($_SERVER['HTTP_HOST'] ?? 'ecommercepanel.templateforwebsites.com');
$testPage = rtrim($baseUrl, '/') . '/test-digital-download.html';

echo '<h2>Test digital order created</h2>';
echo '<p><strong>User:</strong> ' . htmlspecialchars($email) . ' (ID: ' . $userId . ')</p>';
echo '<p><strong>Order:</strong> ' . htmlspecialchars($orderNumber) . ' (ID: ' . $orderId . ')</p>';
echo '<p><strong>Order Item ID (digital):</strong> ' . $orderItemId . '</p>';
echo '<p><strong>Product:</strong> ' . htmlspecialchars($productName) . ' (ID: ' . $productId . ')</p>';
echo '<p><a href="' . htmlspecialchars($testPage) . '">Open test-digital-download.html</a> — login with same email, click "Load my digital products", then "Get Download Link".</p>';
