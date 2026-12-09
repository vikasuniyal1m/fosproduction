<?php
/**
 * Forgot Password API
 * POST /api/auth/forgot-password
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/rate_limit.php';
require_once __DIR__ . '/../helpers/sanitize.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/email.php';

enforceRateLimit('forgot', 5, 60);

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

$email = trim($input['email'] ?? '');

// Validation
if (empty($email)) {
    sendValidationError(['email' => 'Email is required']);
}

if (!validateEmail($email)) {
    sendValidationError(['email' => 'Invalid email format']);
}

// Check if user exists
$stmt = $conn->prepare("SELECT id, name, email FROM users WHERE email = ? AND status = 'active'");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    // Don't reveal if email exists or not (security best practice)
    sendSuccess('If the email exists, a password reset link has been sent');
}

$user = $result->fetch_assoc();

// Generate reset token as a 6-digit OTP (easy to type on mobile)
$resetToken = (string) random_int(100000, 999999);
$resetExpires = date('Y-m-d H:i:s', strtotime('+1 hour'));

// Check if reset_token columns exist
$columnCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'reset_token'");
$hasResetTokenColumn = $columnCheck && $columnCheck->num_rows > 0;

if ($hasResetTokenColumn) {
    // Save reset token to database
    $stmt = $conn->prepare("UPDATE users SET reset_token = ?, reset_token_expires = ? WHERE id = ?");
    $stmt->bind_param("ssi", $resetToken, $resetExpires, $user['id']);
    $stmt->execute();
} else {
    // If columns don't exist, we'll store token in a temporary way
    // For production, you should add these columns to the database:
    // ALTER TABLE users ADD COLUMN reset_token VARCHAR(255) NULL, ADD COLUMN reset_token_expires DATETIME NULL;
    // For now, we'll return the token and the app will handle it
}

// Send email with reset link
$emailSent = false;
$emailError = '';

if (isEmailConfigured()) {
    try {
        $emailSent = sendPasswordResetEmail($user['email'], $user['name'], $resetToken);
        if (!$emailSent) {
            $emailError = "Email sending failed. Check server logs.";
            error_log("Password reset email failed for {$user['email']}: Email function returned false");
        }
    } catch (Exception $e) {
        $emailError = $e->getMessage();
        error_log("Password reset email exception for {$user['email']}: " . $e->getMessage());
    }
} else {
    $emailError = "Email is not configured. Please check email_config.php";
    error_log("Email not configured - isEmailConfigured() returned false");
}
    
// Prepare response
$responseData = [
    'message' => 'Password reset link sent to your email',
];

// Include token in response for testing/mobile app
// In production, you can remove this and only send via email
$responseData['reset_token'] = $resetToken;
$responseData['note'] = 'Check your email inbox for the reset link. Token also included for app use.';

// Log email status
if ($emailSent) {
    error_log("Password reset email sent successfully to: {$user['email']}");
} else {
    error_log("Password reset email failed for: {$user['email']}. Error: {$emailError}");
}

sendSuccess($responseData['message'], $responseData);

?>

