<?php
/**
 * Register Device Token API
 * POST /api/notifications/register-token.php
 * Registers or updates device token for push notifications
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

try {
    // Verify authentication (optional)
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $userId = $user['id'];
    
    $data = json_decode(file_get_contents('php://input'), true);
    $deviceToken = trim($data['device_token'] ?? '');
    $deviceType = $data['device_type'] ?? 'android';
    $deviceId = $data['device_id'] ?? null;
    $appVersion = $data['app_version'] ?? null;
    
    if (empty($deviceToken)) {
        sendValidationError(['device_token' => 'Device token is required']);
    }
    
    // Validate device type
    $allowedTypes = ['android', 'ios', 'web'];
    if (!in_array($deviceType, $allowedTypes)) {
        $deviceType = 'android';
    }
    
    // Check if token already exists for this user
    $checkStmt = $conn->prepare("SELECT id FROM user_device_tokens WHERE user_id = ? AND device_token = ?");
    $checkStmt->bind_param("is", $userId, $deviceToken);
    $checkStmt->execute();
    $existing = $checkStmt->get_result()->fetch_assoc();
    
    if ($existing) {
        // Update existing token
        $updateStmt = $conn->prepare("
            UPDATE user_device_tokens 
            SET device_type = ?, 
                device_id = ?, 
                app_version = ?, 
                is_active = 1, 
                last_used_at = NOW(),
                updated_at = NOW()
            WHERE id = ?
        ");
        $updateStmt->bind_param("sssi", $deviceType, $deviceId, $appVersion, $existing['id']);
        $updateStmt->execute();
        
        sendSuccess('Device token updated successfully', [
            'token_id' => (int)$existing['id'],
            'device_token' => $deviceToken,
            'device_type' => $deviceType
        ]);
    } else {
        // Insert new token
        $insertStmt = $conn->prepare("
            INSERT INTO user_device_tokens 
            (user_id, device_token, device_type, device_id, app_version, is_active, last_used_at) 
            VALUES (?, ?, ?, ?, ?, 1, NOW())
        ");
        $insertStmt->bind_param("issss", $userId, $deviceToken, $deviceType, $deviceId, $appVersion);
        $insertStmt->execute();
        
        $tokenId = $conn->insert_id;
        
        sendSuccess('Device token registered successfully', [
            'token_id' => (int)$tokenId,
            'device_token' => $deviceToken,
            'device_type' => $deviceType
        ]);
    }
    
} catch (Exception $e) {
    sendError('Failed to register device token: ' . $e->getMessage());
}

?>

