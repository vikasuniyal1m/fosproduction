<?php
/**
 * User Profile API
 * GET /api/user/profile.php - Get profile
 * PUT /api/user/profile.php - Update profile
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Get user profile
    $stmt = $conn->prepare("SELECT id, name, email, phone, status, loyalty_points, referral_code, created_at FROM users WHERE id = ?");
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $userData = $result->fetch_assoc();
    
    // Get order count
    $orderStmt = $conn->prepare("SELECT COUNT(*) as count FROM orders WHERE user_id = ?");
    $orderStmt->bind_param("i", $user['id']);
    $orderStmt->execute();
    $orderResult = $orderStmt->get_result();
    $orderCount = $orderResult->fetch_assoc()['count'];
    
    // Get total spent
    $spentStmt = $conn->prepare("SELECT SUM(total_amount) as total FROM orders WHERE user_id = ? AND status = 'delivered'");
    $spentStmt->bind_param("i", $user['id']);
    $spentStmt->execute();
    $spentResult = $spentStmt->get_result();
    $totalSpent = $spentResult->fetch_assoc()['total'] ?? 0;
    
    sendSuccess('Profile retrieved successfully', [
        'user' => [
            'id' => (int)$userData['id'],
            'name' => $userData['name'],
            'email' => $userData['email'],
            'phone' => $userData['phone'],
            'status' => $userData['status'],
            'loyalty_points' => (int)($userData['loyalty_points'] ?? 0),
            'referral_code' => $userData['referral_code'] ?? null,
            'created_at' => $userData['created_at']
        ],
        'stats' => [
            'total_orders' => (int)$orderCount,
            'total_spent' => (float)$totalSpent
        ]
    ]);
    
} elseif ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    // Update user profile
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        parse_str(file_get_contents('php://input'), $input);
    }
    
    $name = securityCleanText($input['name'] ?? '', 120) ?? '';
    $phone = securityCleanText($input['phone'] ?? '', 25) ?? '';
    
    $errors = [];
    
    if (empty($name)) {
        $errors['name'] = 'Name is required';
    }
    
    if (!empty($phone) && !validatePhone($phone)) {
        $errors['phone'] = 'Invalid phone number';
    }
    
    if (!empty($errors)) {
        sendValidationError($errors);
    }
    
    // Check if phone already exists (for another user)
    if (!empty($phone)) {
        $phoneCheck = $conn->prepare("SELECT id FROM users WHERE phone = ? AND id != ?");
        $phoneCheck->bind_param("si", $phone, $user['id']);
        $phoneCheck->execute();
        $phoneResult = $phoneCheck->get_result();
        if ($phoneResult->num_rows > 0) {
            sendError('Phone number already registered');
        }
    }
    
    // Update profile
    $stmt = $conn->prepare("UPDATE users SET name = ?, phone = ? WHERE id = ?");
    $stmt->bind_param("ssi", $name, $phone, $user['id']);
    
    if ($stmt->execute()) {
        // Get updated profile
        $stmt = $conn->prepare("SELECT id, name, email, phone, status FROM users WHERE id = ?");
        $stmt->bind_param("i", $user['id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $updatedUser = $result->fetch_assoc();
        
        sendSuccess('Profile updated successfully', [
            'user' => [
                'id' => (int)$updatedUser['id'],
                'name' => $updatedUser['name'],
                'email' => $updatedUser['email'],
                'phone' => $updatedUser['phone'],
                'status' => $updatedUser['status']
            ]
        ]);
    } else {
        sendError('Failed to update profile: ' . $conn->error);
    }
    
} else {
    sendError('Method not allowed', null, 405);
}

?>

