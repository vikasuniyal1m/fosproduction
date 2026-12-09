<?php
/**
 * User Registration API
 * POST /api/auth/register
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/rate_limit.php';
require_once __DIR__ . '/../helpers/sanitize.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/email.php';

enforceRateLimit('register', 8, 60);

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

$name = trim($input['name'] ?? '');
$email = trim($input['email'] ?? '');
$phone = trim($input['phone'] ?? '');
$password = $input['password'] ?? '';
$confirm_password = $input['confirm_password'] ?? '';
$referralCode = isset($input['referral_code']) ? trim($input['referral_code']) : null;

// Validation
$errors = [];

if (empty($name)) {
    $errors['name'] = 'Name is required';
}

if (empty($email) && empty($phone)) {
    $errors['email'] = 'Email or phone is required';
}

if (!empty($email) && !validateEmail($email)) {
    $errors['email'] = 'Invalid email format';
}

if (!empty($phone) && !validatePhone($phone)) {
    $errors['phone'] = 'Invalid phone number';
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

// Check if email already exists
if (!empty($email)) {
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        sendError('Email already registered');
    }
}

// Check if phone already exists
if (!empty($phone)) {
    $stmt = $conn->prepare("SELECT id FROM users WHERE phone = ?");
    $stmt->bind_param("s", $phone);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        sendError('Phone number already registered');
    }
}

// Hash password
$hashedPassword = hashPassword($password);

// Handle referral code if provided
$referredBy = null;
if (!empty($referralCode)) {
    $refStmt = $conn->prepare("SELECT id FROM users WHERE referral_code = ?");
    $refStmt->bind_param("s", $referralCode);
    $refStmt->execute();
    $refResult = $refStmt->get_result();
    
    if ($refResult->num_rows > 0) {
        $referrer = $refResult->fetch_assoc();
        $referredBy = $referrer['id'];
    }
}

// Generate referral code for new user
$newReferralCode = 'REF' . str_pad(0, 6, '0', STR_PAD_LEFT) . strtoupper(substr(md5(time() . $email . rand()), 0, 4));

// Insert user (without api_token - will be generated after)
$stmt = $conn->prepare("INSERT INTO users (name, email, phone, password, status, referred_by, created_at) VALUES (?, ?, ?, ?, 'active', ?, NOW())");
$stmt->bind_param("ssssi", $name, $email, $phone, $hashedPassword, $referredBy);

if ($stmt->execute()) {
    $userId = $conn->insert_id;
    
    // Generate unique referral code for new user
    $newReferralCode = 'REF' . str_pad($userId, 6, '0', STR_PAD_LEFT) . strtoupper(substr(md5($userId . $email . time()), 0, 4));
    
    // Ensure uniqueness
    $checkStmt = $conn->prepare("SELECT id FROM users WHERE referral_code = ?");
    $checkStmt->bind_param("s", $newReferralCode);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows > 0) {
        // If exists, regenerate
        $newReferralCode = 'REF' . str_pad($userId, 6, '0', STR_PAD_LEFT) . strtoupper(substr(md5($userId . time() . rand()), 0, 6));
    }
    
    // Update user with referral code
    $updateRefStmt = $conn->prepare("UPDATE users SET referral_code = ? WHERE id = ?");
    $updateRefStmt->bind_param("si", $newReferralCode, $userId);
    $updateRefStmt->execute();
    
    // Generate API token after user is created (same as login)
    $apiToken = generateToken($userId);
    
    // Get user data
    $stmt = $conn->prepare("SELECT id, name, email, phone, status, created_at FROM users WHERE id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    // Remove sensitive data
    unset($user['password']);
    
    // Send welcome email (non-blocking - don't fail registration if email fails)
    if (isEmailConfigured() && !empty($email)) {
        try {
            $emailSent = sendWelcomeEmail($email, $name);
            if ($emailSent) {
                error_log("Welcome email sent successfully to: {$email}");
            } else {
                error_log("Welcome email failed for {$email}: Email function returned false");
            }
        } catch (Exception $e) {
            // Log error but don't fail registration
            error_log("Welcome email exception for {$email}: " . $e->getMessage());
        }
    } else {
        error_log("Welcome email not sent for {$email}: Email not configured");
    }
    
    sendSuccess('Registration successful', [
        'user' => $user,
        'token' => $apiToken
    ], 201);
} else {
    sendError('Registration failed: ' . $conn->error);
}

?>

