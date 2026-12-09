<?php
/**
 * Referral Statistics API
 * GET /api/referrals/stats.php - Get user's referral statistics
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

// Get referral code
$stmt = $conn->prepare("SELECT referral_code FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$userData = $result->fetch_assoc();
$referralCode = $userData['referral_code'] ?? null;

if (!$referralCode) {
    sendError('Referral code not found. Please generate one first.');
}

// Count total referrals (users who signed up using this code)
$refCountStmt = $conn->prepare("SELECT COUNT(*) as total FROM users WHERE referred_by = ?");
$refCountStmt->bind_param("i", $user['id']);
$refCountStmt->execute();
$refResult = $refCountStmt->get_result();
$totalReferrals = (int)($refResult->fetch_assoc()['total'] ?? 0);

// Count successful referrals (users who made at least one order)
$successStmt = $conn->prepare("SELECT COUNT(DISTINCT u.id) as successful 
    FROM users u 
    INNER JOIN orders o ON u.id = o.user_id 
    WHERE u.referred_by = ? AND o.status = 'delivered'");
$successStmt->bind_param("i", $user['id']);
$successStmt->execute();
$successResult = $successStmt->get_result();
$successfulReferrals = (int)($successResult->fetch_assoc()['successful'] ?? 0);

// Get total reward points earned from referrals (if any)
// Assuming 100 points per successful referral
$rewardPoints = $successfulReferrals * 100;

// Get list of referred users (last 10)
$listStmt = $conn->prepare("SELECT 
    u.id,
    u.name,
    u.email,
    u.created_at as signed_up_at,
    (SELECT COUNT(*) FROM orders WHERE user_id = u.id AND status = 'delivered') as orders_count,
    (SELECT SUM(total_amount) FROM orders WHERE user_id = u.id AND status = 'delivered') as total_spent
FROM users u
WHERE u.referred_by = ?
ORDER BY u.created_at DESC
LIMIT 10");
$listStmt->bind_param("i", $user['id']);
$listStmt->execute();
$listResult = $listStmt->get_result();

$referredUsers = [];
while ($row = $listResult->fetch_assoc()) {
    $referredUsers[] = [
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'email' => $row['email'],
        'signed_up_at' => $row['signed_up_at'],
        'orders_count' => (int)$row['orders_count'],
        'total_spent' => (float)($row['total_spent'] ?? 0),
        'is_active' => (int)$row['orders_count'] > 0
    ];
}

sendSuccess('Referral statistics retrieved successfully', [
    'referral_code' => $referralCode,
    'total_referrals' => $totalReferrals,
    'successful_referrals' => $successfulReferrals,
    'reward_points_earned' => $rewardPoints,
    'referred_users' => $referredUsers
]);

?>

