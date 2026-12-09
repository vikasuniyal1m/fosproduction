<?php
/**
 * Set Default Payment Method API
 * PUT /api/payment-methods/set-default.php?id={payment_method_id}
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
if ($input && isset($input['id'])) {
    $paymentMethodId = (int)$input['id'];
}

if ($paymentMethodId <= 0) {
    sendValidationError(['id' => 'Payment method ID is required']);
}

// Check if payment method exists and belongs to user
$checkStmt = $conn->prepare("SELECT id FROM user_payment_methods WHERE id = ? AND user_id = ? AND is_active = 1");
$checkStmt->bind_param("ii", $paymentMethodId, $userId);
$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows === 0) {
    sendNotFound('Payment method not found');
}

// Unset all other default payment methods
$unsetStmt = $conn->prepare("UPDATE user_payment_methods SET is_default = 0 WHERE user_id = ?");
$unsetStmt->bind_param("i", $userId);
$unsetStmt->execute();

// Set this payment method as default
$setStmt = $conn->prepare("UPDATE user_payment_methods SET is_default = 1 WHERE id = ? AND user_id = ?");
$setStmt->bind_param("ii", $paymentMethodId, $userId);

if ($setStmt->execute()) {
    sendSuccess('Default payment method updated successfully', [
        'id' => $paymentMethodId,
    ]);
} else {
    sendError('Failed to set default payment method: ' . $conn->error, 500);
}

?>

