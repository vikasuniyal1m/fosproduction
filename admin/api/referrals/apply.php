<?php
/**
 * Apply Referral Code API
 * POST /api/referrals/apply.php - Apply referral code during registration or checkout
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';

// Only POST method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', null, 405);
}

// Get request data
$data = json_decode(file_get_contents('php://input'), true);
$referralCode = isset($data['referral_code']) ? trim($data['referral_code']) : '';
$userId = isset($data['user_id']) ? intval($data['user_id']) : null;

// If user_id not provided, try to get from auth (for logged in users)
if (!$userId) {
    try {
        // Verify authentication (optional)
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
        $userId = $user['id'];
    } catch (Exception $e) {
        // User not logged in - this is OK for registration
    }
}

// Validation
if (empty($referralCode)) {
    sendError('Referral code is required');
}

// Find user with this referral code
$stmt = $conn->prepare("SELECT id, name, email FROM users WHERE referral_code = ?");
$stmt->bind_param("s", $referralCode);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    sendError('Invalid referral code');
}

$referrer = $result->fetch_assoc();

// Check if user is trying to use their own referral code
if ($userId && $userId == $referrer['id']) {
    sendError('You cannot use your own referral code');
}

// Check if user has already used a referral code
if ($userId) {
    $checkStmt = $conn->prepare("SELECT referred_by FROM users WHERE id = ?");
    $checkStmt->bind_param("i", $userId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    $userData = $checkResult->fetch_assoc();
    
    if ($userData && $userData['referred_by']) {
        sendError('You have already used a referral code');
    }
}

sendSuccess('Referral code is valid', [
    'referral_code' => $referralCode,
    'referrer_name' => $referrer['name'],
    'message' => 'Referral code will be applied during checkout'
]);

?>

