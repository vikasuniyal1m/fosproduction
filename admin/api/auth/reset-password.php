<?php
/**
 * Reset Password API
 * POST /api/auth/reset-password
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/rate_limit.php';

enforceRateLimit('reset_password', 5, 300);

// Only allow POST method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', null, 405);
}

// Get input data
$input = json_decode(file_get_contents('php://input'), true);

// If JSON decode failed, try POST data
if (!$input) {
    $input = $_POST;
}

$token = is_string($input['token'] ?? null) ? trim($input['token']) : '';
$password = is_string($input['password'] ?? null) ? $input['password'] : '';
$confirm_password = is_string($input['confirm_password'] ?? null) ? $input['confirm_password'] : '';

// Validation
$errors = [];

if (empty($token)) {
    $errors['token'] = 'Reset token is required';
}

if (empty($password)) {
    $errors['password'] = 'Password is required';
} elseif (strlen($password) < 6) {
    $errors['password'] = 'Password must be at least 6 characters';
}

if ($password !== $confirm_password) {
    $errors['confirm_password'] = 'Passwords do not match';
}

if (!empty($errors)) {
    sendValidationError($errors);
}

// Check if reset_token columns exist
$columnCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'reset_token'");
$hasResetTokenColumn = $columnCheck && $columnCheck->num_rows > 0;

$user = null;

if ($hasResetTokenColumn) {
    // Verify reset token from database
    $stmt = $conn->prepare("SELECT id FROM users WHERE reset_token = ? AND reset_token_expires > NOW() AND status = 'active'");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        sendError('Invalid or expired reset token');
    }
    
    $user = $result->fetch_assoc();
} else {
    // If columns don't exist, we need an alternative method
    // For now, we'll accept the token but this is less secure
    // In production, you should add reset_token columns to the database
    sendError('Password reset is not configured. Please contact support.');
}

// Hash new password
$hashedPassword = hashPassword($password);

// Update password and clear reset token
if ($hasResetTokenColumn) {
    $stmt = $conn->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_token_expires = NULL WHERE id = ?");
    $stmt->bind_param("si", $hashedPassword, $user['id']);
} else {
    sendError('Password reset is not configured. Please contact support.');
}

if ($stmt->execute()) {
    sendSuccess('Password reset successful');
} else {
    sendError('Password reset failed: ' . $conn->error);
}

?>

