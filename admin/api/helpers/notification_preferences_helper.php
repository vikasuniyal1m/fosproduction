<?php
/**
 * Notification Preferences Helper
 * Checks user notification preferences before sending notifications
 */

require_once __DIR__ . '/../config.php';

class NotificationPreferencesHelper {
    
    /**
     * Check if user has enabled push notifications
     * @param int $userId
     * @return bool
     */
    public static function isPushEnabled($userId) {
        return self::getPreference($userId, 'push_enabled', true);
    }
    
    /**
     * Check if user has enabled email notifications
     * @param int $userId
     * @return bool
     */
    public static function isEmailEnabled($userId) {
        return self::getPreference($userId, 'email_enabled', true);
    }
    
    /**
     * Check if user has enabled SMS notifications
     * @param int $userId
     * @return bool
     */
    public static function isSmsEnabled($userId) {
        return self::getPreference($userId, 'sms_enabled', false);
    }
    
    /**
     * Check if user has enabled order notifications
     * @param int $userId
     * @return bool
     */
    public static function isOrdersEnabled($userId) {
        return self::getPreference($userId, 'orders_enabled', true);
    }
    
    /**
     * Check if user has enabled offer notifications
     * @param int $userId
     * @return bool
     */
    public static function isOffersEnabled($userId) {
        return self::getPreference($userId, 'offers_enabled', true);
    }
    
    /**
     * Check if user has enabled payment notifications
     * @param int $userId
     * @return bool
     */
    public static function isPaymentsEnabled($userId) {
        return self::getPreference($userId, 'payments_enabled', true);
    }
    
    /**
     * Check if user has enabled general notifications
     * @param int $userId
     * @return bool
     */
    public static function isGeneralEnabled($userId) {
        return self::getPreference($userId, 'general_enabled', true);
    }
    
    /**
     * Check if user should receive notification of specific type
     * @param int $userId
     * @param string $type - 'order', 'offer', 'payment', 'general'
     * @param string $channel - 'push', 'email', 'sms'
     * @return bool
     */
    public static function shouldSendNotification($userId, $type, $channel) {
        // First check if channel is enabled
        switch ($channel) {
            case 'push':
                if (!self::isPushEnabled($userId)) return false;
                break;
            case 'email':
                if (!self::isEmailEnabled($userId)) return false;
                break;
            case 'sms':
                if (!self::isSmsEnabled($userId)) return false;
                break;
        }
        
        // Then check if notification type is enabled
        switch ($type) {
            case 'order':
            case 'order_confirmation':
            case 'order_status_update':
                return self::isOrdersEnabled($userId);
            case 'offer':
            case 'promotion':
            case 'discount':
                return self::isOffersEnabled($userId);
            case 'payment':
            case 'payment_confirmation':
            case 'refund':
                return self::isPaymentsEnabled($userId);
            case 'general':
            case 'system':
            case 'announcement':
                return self::isGeneralEnabled($userId);
            default:
                return true; // Default to allowing unknown types
        }
    }
    
    /**
     * Get user preference from database
     * @param int $userId
     * @param string $field
     * @param mixed $default
     * @return mixed
     */
    private static function getPreference($userId, $field, $default = true) {
        global $conn;
        
        // Check if table exists
        $tableCheck = $conn->query("SHOW TABLES LIKE 'user_notification_settings'");
        if ($tableCheck->num_rows === 0) {
            return $default; // Table doesn't exist, return default
        }
        
        $stmt = $conn->prepare("SELECT $field FROM user_notification_settings WHERE user_id = ?");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            return (bool)$row[$field];
        }
        
        return $default; // No record found, return default
    }
    
    /**
     * Get all user preferences
     * @param int $userId
     * @return array
     */
    public static function getAllPreferences($userId) {
        global $conn;
        
        $defaults = [
            'push_enabled' => true,
            'email_enabled' => true,
            'sms_enabled' => false,
            'orders_enabled' => true,
            'offers_enabled' => true,
            'payments_enabled' => true,
            'general_enabled' => true
        ];
        
        // Check if table exists
        $tableCheck = $conn->query("SHOW TABLES LIKE 'user_notification_settings'");
        if ($tableCheck->num_rows === 0) {
            return $defaults;
        }
        
        $stmt = $conn->prepare("SELECT * FROM user_notification_settings WHERE user_id = ?");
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
                'general_enabled' => (bool)$row['general_enabled']
            ];
        }
        
        return $defaults;
    }
}

/**
 * Helper function to check before sending notification
 * Usage in your order creation or other notification triggers:
 * 
 * // Before sending order confirmation
 * if (NotificationPreferencesHelper::shouldSendNotification($userId, 'order', 'push')) {
 *     $notificationService->sendOrderConfirmation(...);
 * }
 */
