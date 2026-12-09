<?php
/**
 * Stripe Configuration
 * SECURITY: Put keys ONLY in admin/.env — never hardcode live secrets.
 */

require_once __DIR__ . '/load_env.php';

function envOrFail($key, $fallback = null) {
    $val = $_ENV[$key] ?? getenv($key);
    if ($val === false || $val === null || $val === '') {
        return $fallback;
    }
    return $val;
}

$stripeSecret = envOrFail('STRIPE_SECRET_KEY');
$stripePub = envOrFail('STRIPE_PUBLISHABLE_KEY');
$stripeWebhook = envOrFail('STRIPE_WEBHOOK_SECRET');

if (!$stripeSecret || !$stripePub) {
    // Fail closed — do not ship with embedded live keys
    if (php_sapi_name() !== 'cli') {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'Stripe keys not configured. Set STRIPE_SECRET_KEY and STRIPE_PUBLISHABLE_KEY in admin/.env',
        ]);
        exit;
    }
    throw new RuntimeException('Stripe keys missing in .env');
}

define('STRIPE_SECRET_KEY', $stripeSecret);
define('STRIPE_PUBLISHABLE_KEY', $stripePub);
define('STRIPE_WEBHOOK_SECRET', $stripeWebhook ?: '');
define('STRIPE_MODE', envOrFail('STRIPE_MODE', 'live'));
define('STRIPE_CURRENCY', envOrFail('STRIPE_CURRENCY', 'usd'));
define('STRIPE_APP_NAME', 'FOS productions');
define('STRIPE_APP_URL', defined('BASE_URL') ? BASE_URL : 'https://admin.fosproductions.org/');
define('STRIPE_USE_AUTOMATIC_PAYMENT_METHODS', true);

define('STRIPE_PAYMENT_METHODS', [
    'card', 'link', 'klarna', 'affirm', 'afterpay_clearpay', 'cashapp',
    'us_bank_account', 'sepa_debit', 'ideal', 'bancontact', 'eps', 'giropay',
    'p24', 'sofort', 'blik', 'mb_way', 'bacs_debit',
]);
define('STRIPE_PAYMENT_METHODS_EUR_ONLY', ['bancontact', 'eps', 'ideal', 'sofort', 'giropay', 'sepa_debit', 'blik', 'mb_way']);
define('STRIPE_PAYMENT_METHODS_GBP_ONLY', ['bacs_debit']);
define('STRIPE_PAYMENT_METHODS_USD_ONLY', ['us_bank_account']);
define('STRIPE_PAYMENT_METHODS_EUR_OR_PLN', ['p24']);
define('STRIPE_PAYMENT_METHODS_NOT_USD', ['afterpay_clearpay']);

define('STRIPE_TIMEOUT', 30);
define('STRIPE_ENABLE_LOGGING', true);
define('STRIPE_LOG_FILE', __DIR__ . '/../logs/stripe.log');

function getStripeSecretKey() {
    return STRIPE_SECRET_KEY;
}

function getStripePublishableKey() {
    return STRIPE_PUBLISHABLE_KEY;
}

function logStripeEvent($message, $context = []) {
    if (!STRIPE_ENABLE_LOGGING) {
        return;
    }
    $dir = dirname(STRIPE_LOG_FILE);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $line = date('c') . ' ' . $message . ' ' . json_encode($context) . PHP_EOL;
    @file_put_contents(STRIPE_LOG_FILE, $line, FILE_APPEND);
}
