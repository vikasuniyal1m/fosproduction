<?php
/**
 * Updated Notification Service with User Preferences Check
 * This version checks user preferences before sending notifications
 */

require_once __DIR__ . '/fcm_helper.php';
require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/sms_service.php';
require_once __DIR__ . '/notification_preferences_helper.php';

class NotificationService {
    private $fcmHelper;
    private $emailService;
    private $smsService;
    
    public function __construct() {
        if (defined('PUSH_NOTIFICATIONS_ENABLED') && PUSH_NOTIFICATIONS_ENABLED) {
            $this->fcmHelper = new FCMHelper();
        }
        if (defined('EMAIL_NOTIFICATIONS_ENABLED') && EMAIL_NOTIFICATIONS_ENABLED) {
            $this->emailService = new EmailService();
        }
        if (defined('SMS_NOTIFICATIONS_ENABLED') && SMS_NOTIFICATIONS_ENABLED) {
            $this->smsService = new SMSService();
        }
    }
    
    /**
     * Send order confirmation notifications (Push, Email, SMS)
     * Respects user notification preferences
     */
    public function sendOrderConfirmation($userId, $userEmail, $userPhone, $userName, $orderData) {
        $results = [
            'push' => ['success' => false, 'message' => 'Not sent - user disabled or not configured'],
            'email' => ['success' => false, 'message' => 'Not sent - user disabled or not configured'],
            'sms' => ['success' => false, 'message' => 'Not sent - user disabled or not configured']
        ];
        
        $orderNumber = $orderData['order_number'];
        $total = number_format($orderData['total_amount'], 2);
        
        // Send Push Notification (check preferences)
        if ($this->fcmHelper && NotificationPreferencesHelper::shouldSendNotification($userId, 'order', 'push')) {
            $title = "Order Confirmed!";
            $message = "Your order #{$orderNumber} for \${$total} has been placed successfully.";
            $data = [
                'type' => 'order_confirmation',
                'order_id' => (string)$orderData['id'],
                'order_number' => $orderNumber
            ];
            
            $pushResult = $this->fcmHelper->sendToUser($userId, $title, $message, $data);
            $results['push'] = $pushResult;
        }
        
        // Send Email (check preferences)
        if ($this->emailService && !empty($userEmail) && NotificationPreferencesHelper::shouldSendNotification($userId, 'order', 'email')) {
            $emailResult = $this->emailService->sendOrderConfirmation($userEmail, $userName, $orderData);
            $results['email'] = $emailResult;
        }
        
        // Send SMS (check preferences)
        if ($this->smsService && !empty($userPhone) && NotificationPreferencesHelper::shouldSendNotification($userId, 'order', 'sms')) {
            $smsResult = $this->smsService->sendOrderConfirmation($userPhone, $orderNumber, $total);
            $results['sms'] = $smsResult;
        }
        
        return $results;
    }
    
    /**
     * Send order status update notifications
     * Respects user notification preferences
     */
    public function sendOrderStatusUpdate($userId, $userEmail, $userPhone, $userName, $orderData, $status) {
        $results = [
            'push' => ['success' => false, 'message' => 'Not sent - user disabled or not configured'],
            'email' => ['success' => false, 'message' => 'Not sent - user disabled or not configured'],
            'sms' => ['success' => false, 'message' => 'Not sent - user disabled or not configured']
        ];
        
        $orderNumber = $orderData['order_number'];
        $statusText = ucfirst($status);
        
        // Send Push Notification (check preferences)
        if ($this->fcmHelper && NotificationPreferencesHelper::shouldSendNotification($userId, 'order', 'push')) {
            $title = "Order Status Updated";
            $message = "Your order #{$orderNumber} status: {$statusText}";
            $data = [
                'type' => 'order_status_update',
                'order_id' => (string)$orderData['id'],
                'order_number' => $orderNumber,
                'status' => $status
            ];
            
            $pushResult = $this->fcmHelper->sendToUser($userId, $title, $message, $data);
            $results['push'] = $pushResult;
        }
        
        // Send Email (check preferences)
        if ($this->emailService && !empty($userEmail) && NotificationPreferencesHelper::shouldSendNotification($userId, 'order', 'email')) {
            $emailResult = $this->emailService->sendOrderStatusUpdate($userEmail, $userName, $orderData, $status);
            $results['email'] = $emailResult;
        }
        
        // Send SMS (check preferences)
        if ($this->smsService && !empty($userPhone) && NotificationPreferencesHelper::shouldSendNotification($userId, 'order', 'sms')) {
            $smsResult = $this->smsService->sendOrderStatusUpdate($userPhone, $orderNumber, $status);
            $results['sms'] = $smsResult;
        }
        
        return $results;
    }
    
    /**
     * Send offer/promotion notification
     * Respects user notification preferences
     */
    public function sendOfferNotification($userId, $userEmail, $userPhone, $title, $message, $data = []) {
        $results = [
            'push' => ['success' => false, 'message' => 'Not sent - user disabled or not configured'],
            'email' => ['success' => false, 'message' => 'Not sent - user disabled or not configured'],
            'sms' => ['success' => false, 'message' => 'Not sent - user disabled or not configured']
        ];
        
        // Send Push Notification (check preferences)
        if ($this->fcmHelper && NotificationPreferencesHelper::shouldSendNotification($userId, 'offer', 'push')) {
            $pushResult = $this->fcmHelper->sendToUser($userId, $title, $message, array_merge(['type' => 'offer'], $data));
            $results['push'] = $pushResult;
        }
        
        // Send Email (check preferences)
        if ($this->emailService && !empty($userEmail) && NotificationPreferencesHelper::shouldSendNotification($userId, 'offer', 'email')) {
            $emailResult = $this->emailService->sendEmail($userEmail, $title, "<p>{$message}</p>");
            $results['email'] = $emailResult;
        }
        
        // Send SMS (check preferences)
        if ($this->smsService && !empty($userPhone) && NotificationPreferencesHelper::shouldSendNotification($userId, 'offer', 'sms')) {
            $smsResult = $this->smsService->sendSMS($userPhone, $title . ": " . $message);
            $results['sms'] = $smsResult;
        }
        
        return $results;
    }
    
    /**
     * Send payment notification
     * Respects user notification preferences
     */
    public function sendPaymentNotification($userId, $userEmail, $userPhone, $title, $message, $data = []) {
        $results = [
            'push' => ['success' => false, 'message' => 'Not sent - user disabled or not configured'],
            'email' => ['success' => false, 'message' => 'Not sent - user disabled or not configured'],
            'sms' => ['success' => false, 'message' => 'Not sent - user disabled or not configured']
        ];
        
        // Send Push Notification (check preferences)
        if ($this->fcmHelper && NotificationPreferencesHelper::shouldSendNotification($userId, 'payment', 'push')) {
            $pushResult = $this->fcmHelper->sendToUser($userId, $title, $message, array_merge(['type' => 'payment'], $data));
            $results['push'] = $pushResult;
        }
        
        // Send Email (check preferences)
        if ($this->emailService && !empty($userEmail) && NotificationPreferencesHelper::shouldSendNotification($userId, 'payment', 'email')) {
            $emailResult = $this->emailService->sendEmail($userEmail, $title, "<p>{$message}</p>");
            $results['email'] = $emailResult;
        }
        
        // Send SMS (check preferences)
        if ($this->smsService && !empty($userPhone) && NotificationPreferencesHelper::shouldSendNotification($userId, 'payment', 'sms')) {
            $smsResult = $this->smsService->sendSMS($userPhone, $title . ": " . $message);
            $results['sms'] = $smsResult;
        }
        
        return $results;
    }
    
    /**
     * Send custom notification
     * Respects user notification preferences
     */
    public function sendNotification($userId, $userEmail, $userPhone, $title, $message, $data = [], $type = 'general') {
        $results = [
            'push' => ['success' => false, 'message' => 'Not sent - user disabled or not configured'],
            'email' => ['success' => false, 'message' => 'Not sent - user disabled or not configured'],
            'sms' => ['success' => false, 'message' => 'Not sent - user disabled or not configured']
        ];
        
        // Send Push Notification (check preferences)
        if ($this->fcmHelper && NotificationPreferencesHelper::shouldSendNotification($userId, $type, 'push')) {
            $pushResult = $this->fcmHelper->sendToUser($userId, $title, $message, array_merge(['type' => $type], $data));
            $results['push'] = $pushResult;
        }
        
        // Send Email (check preferences)
        if ($this->emailService && !empty($userEmail) && NotificationPreferencesHelper::shouldSendNotification($userId, $type, 'email')) {
            $emailResult = $this->emailService->sendEmail($userEmail, $title, "<p>{$message}</p>");
            $results['email'] = $emailResult;
        }
        
        // Send SMS (check preferences)
        if ($this->smsService && !empty($userPhone) && NotificationPreferencesHelper::shouldSendNotification($userId, $type, 'sms')) {
            $smsResult = $this->smsService->sendSMS($userPhone, $message);
            $results['sms'] = $smsResult;
        }
        
        return $results;
    }
}
