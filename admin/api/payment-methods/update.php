<?php
/**
 * Update Payment Method API
 * PUT /api/payment-methods/update.php?id={payment_method_id}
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

// Get payment method ID
$paymentMethodId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

if (!$paymentMethodId && isset($input['id'])) {
    $paymentMethodId = (int)$input['id'];
}

if ($paymentMethodId <= 0) {
    sendValidationError(['id' => 'Payment method ID is required']);
}

// Check if payment method exists and belongs to user
$checkStmt = $conn->prepare("SELECT type FROM user_payment_methods WHERE id = ? AND user_id = ?");
$checkStmt->bind_param("ii", $paymentMethodId, $userId);
$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows === 0) {
    sendNotFound('Payment method not found');
}

$existingMethod = $checkResult->fetch_assoc();
$type = $existingMethod['type'];

$errors = [];

// Type-specific validation
if ($type === 'card') {
    if (isset($input['card_number']) && (empty($input['card_number']) || strlen($input['card_number']) < 4)) {
        $errors['card_number'] = 'Card number (last 4 digits) is required';
    }
    if (isset($input['card_holder_name']) && empty($input['card_holder_name'])) {
        $errors['card_holder_name'] = 'Card holder name is required';
    }
    if (isset($input['card_expiry_month']) && ($input['card_expiry_month'] < 1 || $input['card_expiry_month'] > 12)) {
        $errors['card_expiry_month'] = 'Valid expiry month is required';
    }
    if (isset($input['card_expiry_year']) && $input['card_expiry_year'] < date('Y')) {
        $errors['card_expiry_year'] = 'Valid expiry year is required';
    }
} elseif ($type === 'upi') {
    if (isset($input['upi_id'])) {
        if (empty($input['upi_id'])) {
            $errors['upi_id'] = 'UPI ID is required';
        } elseif (!preg_match('/^[a-zA-Z0-9._-]+@[a-zA-Z0-9]+$/', $input['upi_id'])) {
            $errors['upi_id'] = 'Invalid UPI ID format';
        }
    }
} elseif ($type === 'wallet') {
    if (isset($input['wallet_type']) && empty($input['wallet_type'])) {
        $errors['wallet_type'] = 'Wallet type is required';
    }
} elseif ($type === 'netbanking') {
    if (isset($input['bank_name']) && empty($input['bank_name'])) {
        $errors['bank_name'] = 'Bank name is required';
    }
    if (isset($input['account_number']) && (empty($input['account_number']) || strlen($input['account_number']) < 4)) {
        $errors['account_number'] = 'Account number (last 4 digits) is required';
    }
}

if (!empty($errors)) {
    sendValidationError($errors);
}

// Build update query dynamically
$updateFields = [];
$updateValues = [];
$updateTypes = '';

if (isset($input['provider'])) {
    $updateFields[] = 'provider = ?';
    $updateValues[] = $input['provider'];
    $updateTypes .= 's';
}

if ($type === 'card') {
    if (isset($input['card_number'])) {
        $updateFields[] = 'card_number = ?';
        $updateValues[] = substr($input['card_number'], -4);
        $updateTypes .= 's';
    }
    if (isset($input['card_holder_name'])) {
        $updateFields[] = 'card_holder_name = ?';
        $updateValues[] = $input['card_holder_name'];
        $updateTypes .= 's';
    }
    if (isset($input['card_expiry_month'])) {
        $updateFields[] = 'card_expiry_month = ?';
        $updateValues[] = (int)$input['card_expiry_month'];
        $updateTypes .= 'i';
    }
    if (isset($input['card_expiry_year'])) {
        $updateFields[] = 'card_expiry_year = ?';
        $updateValues[] = (int)$input['card_expiry_year'];
        $updateTypes .= 'i';
    }
} elseif ($type === 'upi' && isset($input['upi_id'])) {
    $updateFields[] = 'upi_id = ?';
    $updateValues[] = $input['upi_id'];
    $updateTypes .= 's';
} elseif ($type === 'wallet' && isset($input['wallet_type'])) {
    $updateFields[] = 'wallet_type = ?';
    $updateValues[] = $input['wallet_type'];
    $updateTypes .= 's';
} elseif ($type === 'netbanking') {
    if (isset($input['bank_name'])) {
        $updateFields[] = 'bank_name = ?';
        $updateValues[] = $input['bank_name'];
        $updateTypes .= 's';
    }
    if (isset($input['account_number'])) {
        $updateFields[] = 'account_number = ?';
        $updateValues[] = substr($input['account_number'], -4);
        $updateTypes .= 's';
    }
}

if (isset($input['is_default'])) {
    $isDefault = $input['is_default'] ? 1 : 0;
    $updateFields[] = 'is_default = ?';
    $updateValues[] = $isDefault;
    $updateTypes .= 'i';
    
    // If setting as default, unset other defaults
    if ($isDefault) {
        $unsetStmt = $conn->prepare("UPDATE user_payment_methods SET is_default = 0 WHERE user_id = ? AND id != ?");
        $unsetStmt->bind_param("ii", $userId, $paymentMethodId);
        $unsetStmt->execute();
    }
}

if (empty($updateFields)) {
    sendValidationError(['message' => 'No fields to update']);
}

$updateValues[] = $paymentMethodId;
$updateValues[] = $userId;
$updateTypes .= 'ii';

$sql = "UPDATE user_payment_methods SET " . implode(', ', $updateFields) . " WHERE id = ? AND user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param($updateTypes, ...$updateValues);

if ($stmt->execute()) {
    sendSuccess('Payment method updated successfully', [
        'id' => $paymentMethodId,
    ]);
} else {
    sendError('Failed to update payment method: ' . $conn->error, 500);
}

?>

