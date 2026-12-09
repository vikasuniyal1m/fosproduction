<?php
// API Configuration
// Only send headers if not in CLI mode. Skip JSON headers when serving binary (e.g. preview media).
require_once __DIR__ . '/../config/load_env.php';

if (php_sapi_name() !== 'cli' && !defined('STDIN') && !defined('API_SERVE_BINARY')) {
    header('Content-Type: application/json; charset=utf-8');

    $allowed = array_filter(array_map('trim', explode(',', $_ENV['CORS_ALLOWED_ORIGINS'] ?? getenv('CORS_ALLOWED_ORIGINS') ?: 'https://admin.fosproductions.org,capacitor://localhost,http://localhost,http://127.0.0.1')));
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin && in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    } elseif (!$origin) {
        // Native mobile apps often send no Origin — allow without *
        header('Access-Control-Allow-Origin: https://admin.fosproductions.org');
    }
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Auth-Token, X-Requested-With');

    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

// Security helpers (payload limit, sanitising, idempotency, lockout, Stripe verification)
require_once __DIR__ . '/helpers/security.php';
securityEnforcePayloadLimit();

// Include database connection
require_once __DIR__ . '/../includes/db.php';

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Production-safe errors
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Base URL for the application
define('BASE_URL', 'https://admin.fosproductions.org/');

// API Base URL
define('API_BASE_URL', BASE_URL . 'api/');

// Image Base URL
define('IMAGE_BASE_URL', BASE_URL . 'uploads/');

// Upload paths
define('UPLOAD_PATH', __DIR__ . '/../uploads/');
define('PRODUCT_IMAGE_PATH', UPLOAD_PATH . 'products/');
define('BANNER_IMAGE_PATH', UPLOAD_PATH . 'banners/');
define('DIGITAL_PRODUCT_PATH', UPLOAD_PATH . 'digital_products/');

// JWT Secret (change this in production)
define('JWT_SECRET_KEY', $_ENV['JWT_SECRET_KEY'] ?? getenv('JWT_SECRET_KEY') ?: 'CHANGE_ME_SET_JWT_SECRET_KEY_IN_ENV');
define('ALLOW_QUERY_TOKEN', (($_ENV['ALLOW_QUERY_TOKEN'] ?? getenv('ALLOW_QUERY_TOKEN') ?: '1') === '1'));


// Pagination defaults
define('DEFAULT_PAGE', 1);
define('DEFAULT_LIMIT', 20);
define('MAX_LIMIT', 100);

// ============================================
// PUSH NOTIFICATIONS CONFIGURATION (FCM)
// ============================================
// Get FCM Server Key from Firebase Console:
// Firebase Console > Project Settings > Cloud Messaging > Server Key
define('FCM_SERVER_KEY', ''); // Add your FCM Server Key here

// ============================================
// EMAIL CONFIGURATION
// ============================================
// Email sending method: 'smtp' or 'sendgrid'
define('EMAIL_METHOD', 'smtp'); // Options: 'smtp' or 'sendgrid'

// SMTP Configuration (for EMAIL_METHOD = 'smtp')
define('SMTP_HOST', ''); // e.g., 'smtp.gmail.com'
define('SMTP_PORT', 587); // Usually 587 for TLS, 465 for SSL
define('SMTP_USERNAME', ''); // Your SMTP username/email
define('SMTP_PASSWORD', ''); // Your SMTP password or app password
define('SMTP_FROM_EMAIL', ''); // From email address
define('SMTP_FROM_NAME', 'FOS productions'); // From name

// SendGrid Configuration (for EMAIL_METHOD = 'sendgrid')
define('SENDGRID_API_KEY', ''); // Your SendGrid API Key

// ============================================
// SMS CONFIGURATION
// ============================================
// SMS provider: 'twilio' or 'other'
define('SMS_PROVIDER', 'twilio'); // Options: 'twilio' or 'other'

// Twilio Configuration (for SMS_PROVIDER = 'twilio')
define('TWILIO_ACCOUNT_SID', ''); // Your Twilio Account SID
define('TWILIO_AUTH_TOKEN', ''); // Your Twilio Auth Token
define('TWILIO_FROM_NUMBER', ''); // Your Twilio phone number (E.164 format: +1234567890)

// Other SMS Provider Configuration (for SMS_PROVIDER = 'other')
define('SMS_API_URL', ''); // Your SMS provider API URL
define('SMS_API_KEY', ''); // Your SMS provider API Key
define('SMS_SENDER_ID', ''); // Your SMS sender ID

// ============================================
// SHIPROCKET CONFIGURATION
// ============================================
// Shiprocket API credentials for order tracking
define('SHIPROCKET_EMAIL', ''); // Your Shiprocket account email
define('SHIPROCKET_PASSWORD', ''); // Your Shiprocket account password

// ============================================
// SOCIAL LOGIN CONFIGURATION
// ============================================
// Google OAuth Client ID (for Google Sign-In)
define('GOOGLE_CLIENT_ID', ''); // Your Google OAuth Client ID

// Apple OAuth Client ID (for Apple Sign-In)
define('APPLE_CLIENT_ID', ''); // Your Apple OAuth Client ID

// ============================================
// NOTIFICATION SETTINGS
// ============================================
// Enable/disable notifications (set to false to disable all notifications)
define('NOTIFICATIONS_ENABLED', true);
define('EMAIL_NOTIFICATIONS_ENABLED', true);
define('SMS_NOTIFICATIONS_ENABLED', true);
define('PUSH_NOTIFICATIONS_ENABLED', true);

// ============================================
// APP ENVIRONMENT
// ============================================
// Set to 'development' for testing, 'production' for live
define('APP_ENV', 'production'); // Options: 'development' or 'production'

?>

