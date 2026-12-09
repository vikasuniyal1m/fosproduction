<?php
/**
 * User Login API
 * POST /api/auth/login
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/rate_limit.php';
require_once __DIR__ . '/../helpers/sanitize.php';
require_once __DIR__ . '/../helpers/auth.php';

enforceRateLimit('login', 8, 60);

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

$email = is_string($input['email'] ?? null) ? trim($input['email']) : '';
$phone = is_string($input['phone'] ?? null) ? trim($input['phone']) : '';
$password = is_string($input['password'] ?? null) ? $input['password'] : '';

// Validation
$errors = [];

if (empty($email) && empty($phone)) {
    $errors['email'] = 'Email or phone is required';
}

if (empty($password)) {
    $errors['password'] = 'Password is required';
}

if (!empty($errors)) {
    sendValidationError($errors);
}

// Per-account lockout: stops password guessing from many IPs against one account
$lockKey = 'login:' . ($email !== '' ? strtolower($email) : $phone);
if (accountLockIsActive($lockKey, 5, 900)) {
    sendError('Too many failed login attempts. Please try again after 15 minutes.', null, 429);
}

// Find user by email or phone
if (!empty($email)) {
    $stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
} else {
    $stmt = $conn->prepare("SELECT * FROM users WHERE phone = ?");
    $stmt->bind_param("s", $phone);
}

$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    accountLockRecordFailure($lockKey, 900);
    sendError('User not found');
}

$user = $result->fetch_assoc();

// Check if account is active
if ($user['status'] !== 'active') {
    sendError('Account is inactive. Please contact support.');
}

// Verify password
if (!verifyPassword($password, $user['password'])) {
    accountLockRecordFailure($lockKey, 900);
    sendError('Incorrect password');
}
accountLockClear($lockKey);

// Generate new API token
$apiToken = generateToken($user['id']);

// Update last login (if column exists)
$columnCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'last_login'");
if ($columnCheck && $columnCheck->num_rows > 0) {
    $stmt = $conn->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
}
// If column doesn't exist, skip the update (not critical)

// Prepare user data
$userData = [
    'id' => $user['id'],
    'name' => $user['name'],
    'email' => $user['email'],
    'phone' => $user['phone'],
    'status' => $user['status'],
    'created_at' => $user['created_at']
];

sendSuccess('Login successful', [
    'user' => $userData,
    'token' => $apiToken
]);

?>

