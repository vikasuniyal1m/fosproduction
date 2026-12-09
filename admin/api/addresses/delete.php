<?php
/**
 * Delete Address API
 * DELETE /api/addresses/delete.php?id={address_id}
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

// Get address ID
$addressId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$addressId) {
    $input = json_decode(file_get_contents('php://input'), true);
    if ($input && isset($input['id'])) {
        $addressId = (int)$input['id'];
    }
}

if ($addressId <= 0) {
    sendValidationError(['id' => 'Address ID is required']);
}

// Check if address exists and belongs to user
$checkStmt = $conn->prepare("SELECT id FROM user_addresses WHERE id = ? AND user_id = ?");
$checkStmt->bind_param("ii", $addressId, $userId);
$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows === 0) {
    sendNotFound('Address not found');
}

// Delete address
$deleteStmt = $conn->prepare("DELETE FROM user_addresses WHERE id = ? AND user_id = ?");
$deleteStmt->bind_param("ii", $addressId, $userId);

if ($deleteStmt->execute()) {
    sendSuccess('Address deleted successfully');
} else {
    sendError('Failed to delete address: ' . $conn->error);
}

?>

