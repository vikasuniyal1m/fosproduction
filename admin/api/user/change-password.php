<?php
/**
 * Change Password API
 * POST /api/user/change-password.php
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

// Lockout after repeated wrong current passwords
$changeLockKey = 'change_password:' . $userId;
if (accountLockIsActive($changeLockKey, 5, 900)) {
    sendError('Too many failed attempts. Please try again after 15 minutes.', null, 429);
}

// Get request data
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

$currentPassword = is_string($input['current_password'] ?? null) ? $input['current_password'] : '';
$newPassword = is_string($input['new_password'] ?? null) ? $input['new_password'] : '';
$confirmPassword = is_string($input['confirm_password'] ?? null) ? $input['confirm_password'] : '';

// Validation
$errors = [];

if (empty($currentPassword)) {
    $errors['current_password'] = 'Current password is required';
}

if (empty($newPassword)) {
    $errors['new_password'] = 'New password is required';
} elseif (strlen($newPassword) < 8) {
    $errors['new_password'] = 'Password must be at least 8 characters long';
}

if (empty($confirmPassword)) {
    $errors['confirm_password'] = 'Please confirm your new password';
} elseif ($newPassword !== $confirmPassword) {
    $errors['confirm_password'] = 'Passwords do not match';
}

if (!empty($errors)) {
    sendValidationError($errors);
}

// Verify current password
$stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$userData = $result->fetch_assoc();

if (!password_verify($currentPassword, $userData['password'])) {
    accountLockRecordFailure($changeLockKey, 900);
    sendError('Current password is incorrect');
}
accountLockClear($changeLockKey);

// Update password
$hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
$updateStmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
$updateStmt->bind_param("si", $hashedPassword, $userId);

if ($updateStmt->execute()) {
    sendSuccess('Password changed successfully');
} else {
    sendError('Failed to change password: ' . $conn->error);
}

?>

