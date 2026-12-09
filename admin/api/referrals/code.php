<?php
/**
 * Referral Code API
 * GET /api/referrals/code.php - Get user's referral code
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}

$userId = $user['id'];

// Get user's referral code
$stmt = $conn->prepare("SELECT referral_code FROM users WHERE id = ?");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$userData = $result->fetch_assoc();

$referralCode = $userData['referral_code'] ?? null;

// If no referral code exists, generate one
if (!$referralCode) {
    // Generate unique referral code: REF + user_id padded + random 4 chars
    $userId = $user['id'];
    $randomPart = strtoupper(substr(md5($userId . $user['email'] . time()), 0, 4));
    $referralCode = 'REF' . str_pad($userId, 6, '0', STR_PAD_LEFT) . $randomPart;
    
    // Ensure uniqueness
    $checkStmt = $conn->prepare("SELECT id FROM users WHERE referral_code = ?");
    $checkStmt->bind_param("s", $referralCode);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows > 0) {
        // If exists, add more random characters
        $referralCode = 'REF' . str_pad($userId, 6, '0', STR_PAD_LEFT) . strtoupper(substr(md5($userId . time() . rand()), 0, 6));
    }
    
    // Save referral code
    $updateStmt = $conn->prepare("UPDATE users SET referral_code = ? WHERE id = ?");
    $updateStmt->bind_param("si", $referralCode, $userId);
    $updateStmt->execute();
}

sendSuccess('Referral code retrieved successfully', [
    'referral_code' => $referralCode,
    'referral_link' => 'Use code: ' . $referralCode . ' during signup'
]);

?>

