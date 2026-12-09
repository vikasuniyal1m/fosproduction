<?php
/**
 * Create Stripe Payment Method API
 * POST /api/payments/stripe/create_payment_method.php
 *
 * Creates a Stripe PaymentMethod from card details (server-side).
 * Prefer PaymentSheet / client tokens in production for PCI scope.
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/rate_limit.php';

enforceRateLimit('payment', 20, 60);
require_once __DIR__ . '/../../../config/stripe_config.php';
require_once __DIR__ . '/../../../vendor/autoload.php';

use Stripe\Stripe;
use Stripe\PaymentMethod;
use Stripe\Exception\ApiErrorException;

Stripe::setApiKey(getStripeSecretKey());
Stripe::setApiVersion('2024-11-20.acacia');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', null, 405);
}

$user = verifyAuth(true);
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    sendError('Invalid JSON input', null, 400);
}

$cardNumber = preg_replace('/\s+/', '', (string)($input['card_number'] ?? ''));
$expiryMonth = (int)($input['expiry_month'] ?? 0);
$expiryYear = (int)($input['expiry_year'] ?? 0);
$cvc = (string)($input['cvc'] ?? '');
$billingEmail = isset($input['billing_email']) ? trim((string)$input['billing_email']) : ($user['email'] ?? null);
$billingName = isset($input['billing_name']) ? trim((string)$input['billing_name']) : ($user['name'] ?? null);

$errors = [];
if ($cardNumber === '' || !preg_match('/^\d{12,19}$/', $cardNumber)) {
    $errors['card_number'] = 'Valid card number is required';
}
if ($expiryMonth < 1 || $expiryMonth > 12) {
    $errors['expiry_month'] = 'Valid expiry month is required';
}
if ($expiryYear < (int)date('Y')) {
    $errors['expiry_year'] = 'Valid expiry year is required';
}
if ($cvc === '' || !preg_match('/^\d{3,4}$/', $cvc)) {
    $errors['cvc'] = 'Valid CVC is required';
}
if (!empty($errors)) {
    sendError('Validation failed', ['errors' => $errors], 422);
}

try {
    $payload = [
        'type' => 'card',
        'card' => [
            'number' => $cardNumber,
            'exp_month' => $expiryMonth,
            'exp_year' => $expiryYear,
            'cvc' => $cvc,
        ],
        'metadata' => [
            'user_id' => (string)$user['id'],
            'app_name' => defined('STRIPE_APP_NAME') ? STRIPE_APP_NAME : 'ecommerce',
        ],
    ];
    if ($billingEmail || $billingName) {
        $payload['billing_details'] = array_filter([
            'email' => $billingEmail ?: null,
            'name' => $billingName ?: null,
        ]);
    }

    $pm = PaymentMethod::create($payload);

    sendSuccess('Payment method created successfully', [
        'payment_method_id' => $pm->id,
        'card' => [
            'brand' => $pm->card->brand ?? null,
            'last4' => $pm->card->last4 ?? null,
            'exp_month' => $pm->card->exp_month ?? null,
            'exp_year' => $pm->card->exp_year ?? null,
        ],
    ]);
} catch (ApiErrorException $e) {
    sendError('Failed to create payment method: ' . $e->getMessage(), null, 400);
} catch (Exception $e) {
    sendError('Failed to create payment method: ' . $e->getMessage(), null, 500);
}
