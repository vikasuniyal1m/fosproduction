<?php
/**
 * SMS Service Helper
 * Handles sending SMS via Twilio or other providers
 */

require_once __DIR__ . '/../config.php';

class SMSService {
    private $provider; // 'twilio' or 'other'
    private $twilioConfig;
    private $otherConfig;
    
    public function __construct() {
        // Get SMS configuration
        $this->provider = defined('SMS_PROVIDER') ? SMS_PROVIDER : 'twilio';
        
        if ($this->provider === 'twilio') {
            $this->twilioConfig = [
                'account_sid' => defined('TWILIO_ACCOUNT_SID') ? TWILIO_ACCOUNT_SID : '',
                'auth_token' => defined('TWILIO_AUTH_TOKEN') ? TWILIO_AUTH_TOKEN : '',
                'from_number' => defined('TWILIO_FROM_NUMBER') ? TWILIO_FROM_NUMBER : ''
            ];
        } else {
            $this->otherConfig = [
                'api_url' => defined('SMS_API_URL') ? SMS_API_URL : '',
                'api_key' => defined('SMS_API_KEY') ? SMS_API_KEY : '',
                'sender_id' => defined('SMS_SENDER_ID') ? SMS_SENDER_ID : ''
            ];
        }
    }
    
    /**
     * Send SMS using configured provider
     * @param string $to Recipient phone number (E.164 format: +1234567890)
     * @param string $message SMS message
     * @return array Result with success status and message
     */
    public function sendSMS($to, $message) {
        if ($this->provider === 'twilio') {
            return $this->sendViaTwilio($to, $message);
        } else {
            return $this->sendViaOther($to, $message);
        }
    }
    
    /**
     * Send SMS via Twilio API
     */
    private function sendViaTwilio($to, $message) {
        if (empty($this->twilioConfig['account_sid']) || empty($this->twilioConfig['auth_token'])) {
            return [
                'success' => false,
                'message' => 'Twilio credentials not configured'
            ];
        }
        
        // Format phone number (ensure it starts with +)
        if (!str_starts_with($to, '+')) {
            $to = '+' . ltrim($to, '0');
        }
        
        $url = 'https://api.twilio.com/2010-04-01/Accounts/' . $this->twilioConfig['account_sid'] . '/Messages.json';
        
        $data = [
            'From' => $this->twilioConfig['from_number'],
            'To' => $to,
            'Body' => $message
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_USERPWD, $this->twilioConfig['account_sid'] . ':' . $this->twilioConfig['auth_token']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            error_log('Twilio Error: ' . $error);
            return [
                'success' => false,
                'message' => 'Failed to send SMS: ' . $error
            ];
        }
        
        $responseData = json_decode($response, true);
        
        if ($httpCode >= 200 && $httpCode < 300 && isset($responseData['sid'])) {
            return [
                'success' => true,
                'message' => 'SMS sent successfully',
                'message_sid' => $responseData['sid']
            ];
        } else {
            $errorMsg = isset($responseData['message']) ? $responseData['message'] : 'Unknown error';
            error_log('Twilio Response Error: ' . $response);
            return [
                'success' => false,
                'message' => 'Failed to send SMS: ' . $errorMsg
            ];
        }
    }
    
    /**
     * Send SMS via other provider (generic API)
     */
    private function sendViaOther($to, $message) {
        if (empty($this->otherConfig['api_url']) || empty($this->otherConfig['api_key'])) {
            return [
                'success' => false,
                'message' => 'SMS provider credentials not configured'
            ];
        }
        
        $payload = [
            'to' => $to,
            'message' => $message,
            'sender_id' => $this->otherConfig['sender_id']
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->otherConfig['api_url']);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->otherConfig['api_key'],
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            error_log('SMS Provider Error: ' . $error);
            return [
                'success' => false,
                'message' => 'Failed to send SMS: ' . $error
            ];
        }
        
        if ($httpCode >= 200 && $httpCode < 300) {
            return [
                'success' => true,
                'message' => 'SMS sent successfully'
            ];
        } else {
            $errorData = json_decode($response, true);
            $errorMsg = isset($errorData['message']) ? $errorData['message'] : 'Unknown error';
            error_log('SMS Provider Response Error: ' . $response);
            return [
                'success' => false,
                'message' => 'Failed to send SMS: ' . $errorMsg
            ];
        }
    }
    
    /**
     * Send order status update SMS
     */
    public function sendOrderStatusUpdate($phoneNumber, $orderNumber, $status) {
        $statusText = ucfirst($status);
        $message = "Your order #{$orderNumber} status has been updated to: {$statusText}. Track your order in the app.";
        
        return $this->sendSMS($phoneNumber, $message);
    }
    
    /**
     * Send order confirmation SMS
     */
    public function sendOrderConfirmation($phoneNumber, $orderNumber, $total) {
        $message = "Order confirmed! Order #{$orderNumber} for \${$total} has been placed. We'll notify you when it ships.";
        
        return $this->sendSMS($phoneNumber, $message);
    }
}

