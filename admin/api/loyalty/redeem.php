<?php
/**
 * Redeem Loyalty Points API
 * POST /api/loyalty/redeem.php - Redeem loyalty points for discount
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';

// Only POST method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', null, 405);
}

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}

// Get request data
$data = json_decode(file_get_contents('php://input'), true);
$pointsToRedeem = isset($data['points']) ? intval($data['points']) : 0;
$orderAmount = isset($data['order_amount']) ? floatval($data['order_amount']) : 0;

// Validation
if ($pointsToRedeem <= 0) {
    sendError('Invalid points amount. Points must be greater than 0');
}

// Get user's current points
$stmt = $conn->prepare("SELECT loyalty_points FROM users WHERE id = ?");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$userData = $result->fetch_assoc();
$currentPoints = (int)($userData['loyalty_points'] ?? 0);

if ($pointsToRedeem > $currentPoints) {
    sendError('Insufficient loyalty points. You have ' . $currentPoints . ' points available');
}

// Points to currency conversion: 10 points = 1 currency unit (adjustable)
$pointsToCurrencyRate = 10;
$discountAmount = $pointsToRedeem / $pointsToCurrencyRate;

// Maximum discount is 50% of order amount (if order amount provided)
if ($orderAmount > 0 && $discountAmount > ($orderAmount * 0.5)) {
    $discountAmount = $orderAmount * 0.5;
    $pointsToRedeem = intval($discountAmount * $pointsToCurrencyRate);
}

// Minimum discount amount
if ($discountAmount < 1) {
    sendError('Minimum redemption is 10 points (1 currency unit)');
}

sendSuccess('Points redemption calculated successfully', [
    'points_redeemed' => $pointsToRedeem,
    'discount_amount' => round($discountAmount, 2),
    'remaining_points' => $currentPoints - $pointsToRedeem,
    'points_to_currency_rate' => $pointsToCurrencyRate
]);

?>

