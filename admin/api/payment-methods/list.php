<?php
/**
 * Get User Payment Methods API
 * GET /api/payment-methods/list.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}

$userId = $user['id'];

// Check if user_payment_methods table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'user_payment_methods'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    // Return empty array if table doesn't exist
    sendSuccess('Payment methods retrieved successfully', [
        'payment_methods' => []
    ]);
}

// Get payment methods
$stmt = $conn->prepare("
    SELECT 
        id,
        type,
        provider,
        card_number,
        card_holder_name,
        card_expiry_month,
        card_expiry_year,
        upi_id,
        wallet_type,
        bank_name,
        account_number,
        is_default,
        is_active,
        created_at,
        updated_at
    FROM user_payment_methods
    WHERE user_id = ? AND is_active = 1
    ORDER BY is_default DESC, created_at DESC
");

$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();

$paymentMethods = [];
while ($row = $result->fetch_assoc()) {
    $method = [
        'id' => (int)$row['id'],
        'type' => $row['type'],
        'provider' => $row['provider'],
        'is_default' => (bool)$row['is_default'],
        'is_active' => (bool)$row['is_active'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    ];
    
    // Add type-specific fields
    if ($row['type'] === 'card') {
        $method['card_number'] = $row['card_number']; // Last 4 digits
        $method['card_holder_name'] = $row['card_holder_name'];
        $method['card_expiry_month'] = $row['card_expiry_month'] ? (int)$row['card_expiry_month'] : null;
        $method['card_expiry_year'] = $row['card_expiry_year'] ? (int)$row['card_expiry_year'] : null;
        // Format display: **** **** **** 1234
        $method['display'] = '**** **** **** ' . $row['card_number'];
        $method['label'] = ($row['provider'] ?? 'Card') . ' ending in ' . $row['card_number'];
    } elseif ($row['type'] === 'upi') {
        $method['upi_id'] = $row['upi_id'];
        $method['display'] = $row['upi_id'];
        $method['label'] = 'UPI: ' . $row['upi_id'];
    } elseif ($row['type'] === 'wallet') {
        $method['wallet_type'] = $row['wallet_type'];
        $method['display'] = ucfirst($row['wallet_type'] ?? 'Wallet');
        $method['label'] = ucfirst($row['wallet_type'] ?? 'Wallet') . ' Wallet';
    } elseif ($row['type'] === 'netbanking') {
        $method['bank_name'] = $row['bank_name'];
        $method['account_number'] = $row['account_number']; // Last 4 digits
        $method['display'] = $row['bank_name'] . ' (****' . $row['account_number'] . ')';
        $method['label'] = $row['bank_name'] . ' ending in ' . $row['account_number'];
    }
    
    $paymentMethods[] = $method;
}

sendSuccess('Payment methods retrieved successfully', [
    'payment_methods' => $paymentMethods
]);

?>

