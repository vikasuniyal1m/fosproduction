<?php
/**
 * User Notification Settings API
 * GET/POST /api/notifications/settings.php
 * 
 * GET: Get user notification preferences
 * POST: Update user notification preferences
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

// GET Request - Get settings
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Ensure user_notification_settings table exists
    ensureSettingsTableExists();
    
    // Get user settings
    $settings = getUserSettings($userId);
    
    sendSuccess('Notification settings retrieved successfully', [
        'settings' => $settings
    ]);
}

// POST Request - Update settings
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Ensure table exists
    ensureSettingsTableExists();
    
    // Get request data
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Build update fields
    $updates = [];
    $params = [];
    $types = '';
    
    // Boolean fields
    $booleanFields = [
        'push_enabled', 'email_enabled', 'sms_enabled',
        'orders_enabled', 'offers_enabled', 'payments_enabled', 'general_enabled'
    ];
    
    foreach ($booleanFields as $field) {
        if (isset($data[$field])) {
            $updates[] = "$field = ?";
            $params[] = $data[$field] ? 1 : 0;
            $types .= 'i';
        }
    }
    
    if (empty($updates)) {
        sendValidationError(['general' => 'No valid settings provided']);
    }
    
    // Add user_id and updated_at
    $updates[] = 'updated_at = NOW()';
    $params[] = $userId;
    $types .= 'i';
    
    // Check if record exists
    $checkStmt = $conn->prepare("SELECT id FROM user_notification_settings WHERE user_id = ?");
    $checkStmt->bind_param('i', $userId);
    $checkStmt->execute();
    $existing = $checkStmt->get_result()->fetch_assoc();
    
    if ($existing) {
        // Update existing record
        $sql = "UPDATE user_notification_settings SET " . implode(', ', $updates) . " WHERE user_id = ?";
    } else {
        // Insert new record
        // Get field names from $data
        $fields = [];
        $placeholders = [];
        $insertParams = [];
        $insertTypes = '';
        
        foreach ($booleanFields as $field) {
            if (isset($data[$field])) {
                $fields[] = $field;
                $placeholders[] = '?';
                $insertParams[] = $data[$field] ? 1 : 0;
                $insertTypes .= 'i';
            }
        }
        
        // Add required fields
        $fields[] = 'user_id';
        $fields[] = 'created_at';
        $fields[] = 'updated_at';
        $placeholders[] = '?';
        $placeholders[] = 'NOW()';
        $placeholders[] = 'NOW()';
        $insertParams[] = $userId;
        $insertTypes .= 'i';
        
        // Set defaults for missing fields
        foreach ($booleanFields as $field) {
            if (!isset($data[$field])) {
                $fields[] = $field;
                $placeholders[] = '?';
                $insertParams[] = 1; // Default to enabled
                $insertTypes .= 'i';
            }
        }
        
        $sql = "INSERT INTO user_notification_settings (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $params = $insertParams;
        $types = $insertTypes;
    }
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    
    if ($stmt->execute()) {
        // Get updated settings
        $settings = getUserSettings($userId);
        
        sendSuccess('Notification settings updated successfully', [
            'settings' => $settings
        ]);
    } else {
        sendError('Failed to update notification settings: ' . $conn->error);
    }
}

// Unsupported method
sendError('Method not allowed', 405);

/**
 * Ensure user_notification_settings table exists
 */
function ensureSettingsTableExists() {
    global $conn;
    
    $sql = "CREATE TABLE IF NOT EXISTS user_notification_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        push_enabled TINYINT(1) DEFAULT 1,
        email_enabled TINYINT(1) DEFAULT 1,
        sms_enabled TINYINT(1) DEFAULT 0,
        orders_enabled TINYINT(1) DEFAULT 1,
        offers_enabled TINYINT(1) DEFAULT 1,
        payments_enabled TINYINT(1) DEFAULT 1,
        general_enabled TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_user (user_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    $conn->query($sql);
}

/**
 * Get user notification settings
 */
function getUserSettings($userId) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT 
        push_enabled, email_enabled, sms_enabled,
        orders_enabled, offers_enabled, payments_enabled, general_enabled,
        created_at, updated_at
        FROM user_notification_settings 
        WHERE user_id = ?");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        return [
            'push_enabled' => (bool)$row['push_enabled'],
            'email_enabled' => (bool)$row['email_enabled'],
            'sms_enabled' => (bool)$row['sms_enabled'],
            'orders_enabled' => (bool)$row['orders_enabled'],
            'offers_enabled' => (bool)$row['offers_enabled'],
            'payments_enabled' => (bool)$row['payments_enabled'],
            'general_enabled' => (bool)$row['general_enabled'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at']
        ];
    }
    
    // Return defaults if no settings found
    return [
        'push_enabled' => true,
        'email_enabled' => true,
        'sms_enabled' => false,
        'orders_enabled' => true,
        'offers_enabled' => true,
        'payments_enabled' => true,
        'general_enabled' => true
    ];
}
