<?php
/**
 * FCM v1 API Push Notification Helper
 * Uses Firebase HTTP v1 API with Service Account authentication
 */

require_once __DIR__ . '/../config.php';

class FCMHelper {
    private $serviceAccountJson;
    private $projectId;
    private $accessToken;
    private $tokenExpiry;
    
    public function __construct() {
        // Path to service account JSON file
        $this->serviceAccountJson = defined('FCM_SERVICE_ACCOUNT_JSON') ? FCM_SERVICE_ACCOUNT_JSON : '';
        $this->projectId = defined('FCM_PROJECT_ID') ? FCM_PROJECT_ID : '';
        
        if (empty($this->serviceAccountJson) || !file_exists($this->serviceAccountJson)) {
            error_log('FCM Service Account JSON not configured or file not found: ' . $this->serviceAccountJson);
        }
    }
    
    /**
     * Get OAuth2 access token from service account
     */
    private function getAccessToken() {
        // Return cached token if still valid
        if ($this->accessToken && $this->tokenExpiry > time()) {
            return $this->accessToken;
        }
        
        if (!file_exists($this->serviceAccountJson)) {
            return null;
        }
        
        $serviceAccount = json_decode(file_get_contents($this->serviceAccountJson), true);
        if (!$serviceAccount) {
            return null;
        }
        
        $now = time();
        $exp = $now + 3600; // 1 hour expiry
        
        // Create JWT
        $header = json_encode(['alg' => 'RS256', 'typ' => 'JWT']);
        $claim = json_encode([
            'iss' => $serviceAccount['client_email'],
            'sub' => $serviceAccount['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $exp
        ]);
        
        $base64Header = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($header));
        $base64Claim = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($claim));
        
        $signatureInput = $base64Header . '.' . $base64Claim;
        
        // Load private key
        $privateKey = $serviceAccount['private_key'];
        openssl_sign($signatureInput, $signature, $privateKey, 'sha256');
        $base64Signature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));
        
        $jwt = $signatureInput . '.' . $base64Signature;
        
        // Exchange JWT for access token
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt
        ]));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $response = curl_exec($ch);
        curl_close($ch);
        
        $data = json_decode($response, true);
        if (isset($data['access_token'])) {
            $this->accessToken = $data['access_token'];
            $this->tokenExpiry = $now + ($data['expires_in'] ?? 3600);
            return $this->accessToken;
        }
        
        return null;
    }
    
    /**
     * Send push notification to single device using FCM v1 API
     */
    public function sendToDevice($deviceToken, $title, $body, $data = [], $imageUrl = null) {
        $accessToken = $this->getAccessToken();
        
        if (empty($accessToken)) {
            return [
                'success' => false,
                'message' => 'Failed to get OAuth access token'
            ];
        }
        
        if (empty($deviceToken)) {
            return [
                'success' => false,
                'message' => 'Device token is required'
            ];
        }
        
        $message = [
            'message' => [
                'token' => $deviceToken,
                'notification' => [
                    'title' => $title,
                    'body' => $body
                ],
                'data' => array_map('strval', $data),
                'android' => [
                    'notification' => [
                        'sound' => 'default',
                        'channel_id' => 'high_importance_channel'
                    ]
                ],
                'apns' => [
                    'payload' => [
                        'aps' => [
                            'sound' => 'default',
                            'badge' => 1
                        ]
                    ]
                ]
            ]
        ];
        
        $url = "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send";
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($message));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            return [
                'success' => true,
                'message' => 'Notification sent successfully',
                'response' => json_decode($response, true)
            ];
        } else {
            error_log('FCM v1 Error: ' . $response);
            return [
                'success' => false,
                'message' => 'Failed to send notification: ' . $response
            ];
        }
    }
    
    /**
     * Send to multiple devices (batch)
     */
    public function sendToMultipleDevices($deviceTokens, $title, $body, $data = []) {
        $results = [];
        foreach ($deviceTokens as $token) {
            $results[] = $this->sendToDevice($token, $title, $body, $data);
        }
        return $results;
    }
    
    /**
     * Send to user (all their devices)
     */
    public function sendToUser($userId, $title, $body, $data = [], $imageUrl = null) {
        global $conn;
        
        // Get all active device tokens for user
        $stmt = $conn->prepare("SELECT device_token FROM user_device_tokens WHERE user_id = ? AND is_active = 1");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $deviceTokens = [];
        while ($row = $result->fetch_assoc()) {
            $deviceTokens[] = $row['device_token'];
        }
        
        if (empty($deviceTokens)) {
            return [
                'success' => false,
                'message' => 'No active device tokens found for user',
                'sent_count' => 0
            ];
        }
        
        // Send to all devices
        $successCount = 0;
        foreach ($deviceTokens as $token) {
            $result = $this->sendToDevice($token, $title, $body, $data, $imageUrl);
            if ($result['success']) {
                $successCount++;
            }
        }
        
        return [
            'success' => $successCount > 0,
            'message' => "Sent to {$successCount}/" . count($deviceTokens) . " devices",
            'sent_count' => $successCount
        ];
    }
    
    /**
     * Send to topic
     */
    public function sendToTopic($topic, $title, $body, $data = []) {
        $accessToken = $this->getAccessToken();
        
        if (empty($accessToken)) {
            return [
                'success' => false,
                'message' => 'Failed to get OAuth access token'
            ];
        }
        
        $message = [
            'message' => [
                'topic' => $topic,
                'notification' => [
                    'title' => $title,
                    'body' => $body
                ],
                'data' => array_map('strval', $data)
            ]
        ];
        
        $url = "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send";
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($message));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return [
            'success' => $httpCode === 200,
            'message' => $httpCode === 200 ? 'Topic notification sent' : 'Failed: ' . $response
        ];
    }
}
