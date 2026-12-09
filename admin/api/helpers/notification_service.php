<?php
/**
 * Notification Service Helper
 * Centralized service for sending all types of notifications (Push, Email, SMS)
 */

require_once __DIR__ . '/fcm_helper.php';
require_once __DIR__ . '/email_service.php';
require_once __DIR__ . '/sms_service.php';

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
     */
    public function sendOrderConfirmation($userId, $userEmail, $userPhone, $userName, $orderData) {
        $results = [
            'push' => ['success' => false, 'message' => 'Not sent'],
            'email' => ['success' => false, 'message' => 'Not sent'],
            'sms' => ['success' => false, 'message' => 'Not sent']
        ];
        
        $orderNumber = $orderData['order_number'];
        $total = number_format($orderData['total_amount'], 2);
        
        // Send Push Notification
        if ($this->fcmHelper) {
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
        
        // Send Email
        if ($this->emailService && !empty($userEmail)) {
            $emailResult = $this->emailService->sendOrderConfirmation($userEmail, $userName, $orderData);
            $results['email'] = $emailResult;
        }
        
        // Send SMS
        if ($this->smsService && !empty($userPhone)) {
            $smsResult = $this->smsService->sendOrderConfirmation($userPhone, $orderNumber, $total);
            $results['sms'] = $smsResult;
        }
        
        return $results;
    }
    
    /**
     * Send order status update notifications
     */
    public function sendOrderStatusUpdate($userId, $userEmail, $userPhone, $userName, $orderData, $status) {
        $results = [
            'push' => ['success' => false, 'message' => 'Not sent'],
            'email' => ['success' => false, 'message' => 'Not sent'],
            'sms' => ['success' => false, 'message' => 'Not sent']
        ];
        
        $orderNumber = $orderData['order_number'];
        $statusText = ucfirst($status);
        
        // Send Push Notification
        if ($this->fcmHelper) {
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
        
        // Send Email
        if ($this->emailService && !empty($userEmail)) {
            $emailResult = $this->emailService->sendOrderStatusUpdate($userEmail, $userName, $orderData, $status);
            $results['email'] = $emailResult;
        }
        
        // Send SMS
        if ($this->smsService && !empty($userPhone)) {
            $smsResult = $this->smsService->sendOrderStatusUpdate($userPhone, $orderNumber, $status);
            $results['sms'] = $smsResult;
        }
        
        return $results;
    }
    
    /**
     * Send invoice email to customer
     * @param int $userId User ID
     * @param string $userEmail User email
     * @param string $userName User name
     * @param array $orderData Order information
     * @param string $invoiceUrl Invoice URL with token
     * @param string $userPhone Optional user phone for SMS
     * @return array Results with success status
     */
    public function sendInvoiceEmail($userId, $userEmail, $userName, $orderData, $invoiceUrl, $userPhone = '') {
        $results = [
            'push' => ['success' => false, 'message' => 'Not sent'],
            'email' => ['success' => false, 'message' => 'Not sent'],
            'sms' => ['success' => false, 'message' => 'Not sent']
        ];
        
        $orderNumber = $orderData['order_number'];
        
        // Send Push Notification
        if ($this->fcmHelper) {
            $title = "Invoice Ready";
            $message = "Your invoice for order #{$orderNumber} is ready for download.";
            $data = [
                'type' => 'invoice_ready',
                'order_id' => (string)$orderData['id'],
                'order_number' => $orderNumber,
                'invoice_url' => $invoiceUrl
            ];
            
            $pushResult = $this->fcmHelper->sendToUser($userId, $title, $message, $data);
            $results['push'] = $pushResult;
        }
        
        // Send Email
        if ($this->emailService && !empty($userEmail)) {
            $emailResult = $this->emailService->sendInvoiceEmail($userEmail, $userName, $orderData, $invoiceUrl);
            $results['email'] = $emailResult;
        }
        
        // Send SMS (optional - invoice link in SMS)
        if ($this->smsService && !empty($userPhone)) {
            $smsMessage = "Your invoice for order #{$orderNumber} is ready. View: " . substr($invoiceUrl, 0, 50) . "...";
            $smsResult = $this->smsService->sendSMS($userPhone, $smsMessage);
            $results['sms'] = $smsResult;
        }
        
        return $results;
    }
    
    /**
     * Send custom notification
     */
    public function sendNotification($userId, $userEmail, $userPhone, $title, $message, $data = []) {
        $results = [
            'push' => ['success' => false, 'message' => 'Not sent'],
            'email' => ['success' => false, 'message' => 'Not sent'],
            'sms' => ['success' => false, 'message' => 'Not sent']
        ];
        
        // Send Push Notification
        if ($this->fcmHelper) {
            $pushResult = $this->fcmHelper->sendToUser($userId, $title, $message, $data);
            $results['push'] = $pushResult;
        }
        
        // Send Email
        if ($this->emailService && !empty($userEmail)) {
            $emailResult = $this->emailService->sendEmail($userEmail, $title, "<p>{$message}</p>");
            $results['email'] = $emailResult;
        }
        
        // Send SMS
        if ($this->smsService && !empty($userPhone)) {
            $smsResult = $this->smsService->sendSMS($userPhone, $message);
            $results['sms'] = $smsResult;
        }
        
        return $results;
    }
}

