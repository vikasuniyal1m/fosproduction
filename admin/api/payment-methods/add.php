<?php
/**
 * Add Payment Method API
 * POST /api/payment-methods/add.php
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
    sendError('Payment methods feature is not available. Please contact support.', 503);
}

// Get request data
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

$type = isset($input['type']) ? $input['type'] : '';
$errors = [];

// Validation
if (!in_array($type, ['card', 'upi', 'wallet', 'netbanking'])) {
    sendValidationError(['type' => 'Invalid payment method type']);
}

// Type-specific validation
if ($type === 'card') {
    if (empty($input['card_number']) || strlen($input['card_number']) < 4) {
        $errors['card_number'] = 'Card number (last 4 digits) is required';
    }
    if (empty($input['card_holder_name'])) {
        $errors['card_holder_name'] = 'Card holder name is required';
    }
    if (empty($input['card_expiry_month']) || $input['card_expiry_month'] < 1 || $input['card_expiry_month'] > 12) {
        $errors['card_expiry_month'] = 'Valid expiry month is required';
    }
    if (empty($input['card_expiry_year']) || $input['card_expiry_year'] < date('Y')) {
        $errors['card_expiry_year'] = 'Valid expiry year is required';
    }
    if (empty($input['provider'])) {
        $errors['provider'] = 'Card provider (visa/mastercard) is required';
    }
} elseif ($type === 'upi') {
    if (empty($input['upi_id'])) {
        $errors['upi_id'] = 'UPI ID is required';
    } elseif (!preg_match('/^[a-zA-Z0-9._-]+@[a-zA-Z0-9]+$/', $input['upi_id'])) {
        $errors['upi_id'] = 'Invalid UPI ID format';
    }
} elseif ($type === 'wallet') {
    if (empty($input['wallet_type'])) {
        $errors['wallet_type'] = 'Wallet type is required';
    }
} elseif ($type === 'netbanking') {
    if (empty($input['bank_name'])) {
        $errors['bank_name'] = 'Bank name is required';
    }
    if (empty($input['account_number']) || strlen($input['account_number']) < 4) {
        $errors['account_number'] = 'Account number (last 4 digits) is required';
    }
}

if (!empty($errors)) {
    sendValidationError($errors);
}

$isDefault = isset($input['is_default']) && $input['is_default'] ? 1 : 0;

// If setting as default, unset other defaults
if ($isDefault) {
    $updateStmt = $conn->prepare("UPDATE user_payment_methods SET is_default = 0 WHERE user_id = ?");
    $updateStmt->bind_param("i", $userId);
    $updateStmt->execute();
}

// Insert payment method
$stmt = $conn->prepare("
    INSERT INTO user_payment_methods (
        user_id, type, provider, card_number, card_holder_name, 
        card_expiry_month, card_expiry_year, upi_id, wallet_type, 
        bank_name, account_number, is_default
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$provider = $input['provider'] ?? null;
$cardNumber = ($type === 'card') ? substr($input['card_number'], -4) : null;
$cardHolderName = ($type === 'card') ? $input['card_holder_name'] : null;
$cardExpiryMonth = ($type === 'card') ? (int)$input['card_expiry_month'] : null;
$cardExpiryYear = ($type === 'card') ? (int)$input['card_expiry_year'] : null;
$upiId = ($type === 'upi') ? $input['upi_id'] : null;
$walletType = ($type === 'wallet') ? $input['wallet_type'] : null;
$bankName = ($type === 'netbanking') ? $input['bank_name'] : null;
$accountNumber = ($type === 'netbanking') ? substr($input['account_number'], -4) : null;

// Count: user_id(i), type(s), provider(s), card_number(s), card_holder_name(s), 
// card_expiry_month(i), card_expiry_year(i), upi_id(s), wallet_type(s), 
// bank_name(s), account_number(s), is_default(i) = 12 params
$stmt->bind_param(
    "issssiiisssi",
    $userId, $type, $provider, $cardNumber, $cardHolderName,
    $cardExpiryMonth, $cardExpiryYear, $upiId, $walletType,
    $bankName, $accountNumber, $isDefault
);

if ($stmt->execute()) {
    $paymentMethodId = $conn->insert_id;
    
    sendSuccess('Payment method added successfully', [
        'id' => $paymentMethodId,
        'type' => $type,
    ], 201);
} else {
    sendError('Failed to add payment method: ' . $conn->error, 500);
}

?>

