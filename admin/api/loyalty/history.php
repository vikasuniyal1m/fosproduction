<?php
/**
 * Loyalty Points History API
 * GET /api/loyalty/history.php - Get user's loyalty points transaction history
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

// Get pagination parameters
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = isset($_GET['limit']) ? min(100, max(1, intval($_GET['limit']))) : 20;
$offset = ($page - 1) * $limit;

// Get points history from orders (points earned)
$query = "SELECT 
    o.id as order_id,
    o.order_number,
    o.points_earned as points,
    o.total_amount as order_amount,
    o.status as order_status,
    o.created_at as transaction_date,
    'earned' as type,
    CONCAT('Points earned from order #', o.order_number) as description
FROM orders o
WHERE o.user_id = ? AND o.points_earned > 0

UNION ALL

SELECT 
    o.id as order_id,
    o.order_number,
    ABS(o.discount_amount / 10) as points, -- Assuming 10 points = 1 currency unit redemption
    o.total_amount as order_amount,
    o.status as order_status,
    o.created_at as transaction_date,
    'redeemed' as type,
    CONCAT('Points redeemed for order #', o.order_number) as description
FROM orders o
WHERE o.user_id = ? AND o.discount_amount > 0 AND o.coupon_code LIKE 'POINTS%'

ORDER BY transaction_date DESC
LIMIT ? OFFSET ?";

// For now, we'll just show points earned from orders
// Points redemption can be tracked separately if needed
// Check if points_earned column exists, otherwise calculate from total_amount
try {
    // Try to use points_earned column if it exists
    $stmt = $conn->prepare("SELECT 
        o.id as order_id,
        o.order_number,
        o.points_earned as points,
        o.total_amount as order_amount,
        o.status as order_status,
        o.created_at as transaction_date,
        'earned' as type,
        CONCAT('Points earned from order #', o.order_number) as description
    FROM orders o
    WHERE o.user_id = ? AND o.points_earned > 0
    ORDER BY o.created_at DESC
    LIMIT ? OFFSET ?");
    $stmt->bind_param("iii", $user['id'], $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
} catch (Exception $e) {
    // If points_earned column doesn't exist, calculate from total_amount
    // Formula: 1 point per 10 currency units
    $stmt = $conn->prepare("SELECT 
        o.id as order_id,
        o.order_number,
        FLOOR(o.total_amount / 10) as points,
        o.total_amount as order_amount,
        o.status as order_status,
        o.created_at as transaction_date,
        'earned' as type,
        CONCAT('Points earned from order #', o.order_number) as description
    FROM orders o
    WHERE o.user_id = ? AND o.status != 'cancelled' AND FLOOR(o.total_amount / 10) > 0
    ORDER BY o.created_at DESC
    LIMIT ? OFFSET ?");
    $stmt->bind_param("iii", $user['id'], $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
}

$transactions = [];
while ($row = $result->fetch_assoc()) {
    $transactions[] = [
        'order_id' => (int)$row['order_id'],
        'order_number' => $row['order_number'],
        'points' => (int)$row['points'],
        'order_amount' => (float)$row['order_amount'],
        'order_status' => $row['order_status'],
        'transaction_date' => $row['transaction_date'],
        'type' => $row['type'],
        'description' => $row['description']
    ];
}

// Get total count
try {
    // Try to use points_earned column if it exists
    $countStmt = $conn->prepare("SELECT COUNT(*) as total FROM orders WHERE user_id = ? AND points_earned > 0");
    $countStmt->bind_param("i", $user['id']);
    $countStmt->execute();
    $countResult = $countStmt->get_result();
    $total = (int)($countResult->fetch_assoc()['total'] ?? 0);
} catch (Exception $e) {
    // If points_earned column doesn't exist, count orders with calculated points
    $countStmt = $conn->prepare("SELECT COUNT(*) as total FROM orders WHERE user_id = ? AND status != 'cancelled' AND FLOOR(total_amount / 10) > 0");
    $countStmt->bind_param("i", $user['id']);
    $countStmt->execute();
    $countResult = $countStmt->get_result();
    $total = (int)($countResult->fetch_assoc()['total'] ?? 0);
}

sendSuccess('Loyalty points history retrieved successfully', [
    'transactions' => $transactions,
    'pagination' => [
        'current_page' => $page,
        'per_page' => $limit,
        'total' => $total,
        'total_pages' => ceil($total / $limit),
        'has_next' => ($page * $limit) < $total,
        'has_prev' => $page > 1
    ]
]);

?>

