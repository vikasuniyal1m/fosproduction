<?php
/**
 * Loyalty Points API
 * GET /api/loyalty/points.php - Get user's current loyalty points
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

// Get user's loyalty points
$stmt = $conn->prepare("SELECT loyalty_points FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$userData = $result->fetch_assoc();

$points = (int)($userData['loyalty_points'] ?? 0);

// Get total points earned (from orders)
// Calculate points from total_amount if points_earned column doesn't exist
// Formula: 1 point per 10 currency units
try {
    // Try to use points_earned column if it exists
    $earnedStmt = $conn->prepare("SELECT SUM(points_earned) as total_earned FROM orders WHERE user_id = ? AND points_earned > 0");
    $earnedStmt->bind_param("i", $user['id']);
    $earnedStmt->execute();
    $earnedResult = $earnedStmt->get_result();
    $totalEarned = (int)($earnedResult->fetch_assoc()['total_earned'] ?? 0);
} catch (Exception $e) {
    // If points_earned column doesn't exist, calculate from total_amount
    $earnedStmt = $conn->prepare("SELECT SUM(FLOOR(total_amount / 10)) as total_earned FROM orders WHERE user_id = ? AND status != 'cancelled'");
    $earnedStmt->bind_param("i", $user['id']);
    $earnedStmt->execute();
    $earnedResult = $earnedStmt->get_result();
    $totalEarned = (int)($earnedResult->fetch_assoc()['total_earned'] ?? 0);
}

// Get total orders count
$orderStmt = $conn->prepare("SELECT COUNT(*) as count FROM orders WHERE user_id = ? AND status = 'delivered'");
$orderStmt->bind_param("i", $user['id']);
$orderStmt->execute();
$orderResult = $orderStmt->get_result();
$orderCount = (int)($orderResult->fetch_assoc()['count'] ?? 0);

sendSuccess('Loyalty points retrieved successfully', [
    'current_points' => $points,
    'total_earned' => $totalEarned,
    'total_orders' => $orderCount,
    'points_per_order' => $orderCount > 0 ? round($totalEarned / $orderCount) : 0
]);

?>

