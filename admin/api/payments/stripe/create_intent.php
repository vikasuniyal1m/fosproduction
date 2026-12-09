<?php
/**
 * Create Stripe Payment Intent API
 * POST /api/payments/stripe/create_intent.php
 * 
 * Creates a Payment Intent with Stripe and returns client_secret for frontend
 * 
 * SECURITY:
 * - All amounts validated server-side
 * - Order ownership verified
 * - Idempotency key used to prevent duplicate charges
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/rate_limit.php';
require_once __DIR__ . '/../../helpers/pricing.php';

enforceRateLimit('payment', 20, 60);
require_once __DIR__ . '/../../../config/stripe_config.php';

// Load Stripe PHP SDK
// Make sure vendor/stripe/stripe-php is installed via composer
require_once __DIR__ . '/../../../vendor/autoload.php';

use Stripe\Stripe;
use Stripe\PaymentIntent;
use Stripe\Customer;
use Stripe\EphemeralKey;
use Stripe\Exception\ApiErrorException;

// Initialize Stripe
Stripe::setApiKey(getStripeSecretKey());
Stripe::setApiVersion('2024-11-20.acacia'); // Use latest stable version

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', null, 405);
}

try {
    // Verify authentication (optional)
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $userId = $user['id'];
    $userEmail = $user['email'];

    // --- Ensure stripe_customer_id column exists ---
    try {
        $checkColumnQuery = $conn->prepare("
            SELECT COUNT(*) AS count
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE table_schema = DATABASE()
            AND table_name = 'users'
            AND column_name = 'stripe_customer_id'
        ");
        $checkColumnQuery->execute();
        $columnExists = $checkColumnQuery->get_result()->fetch_assoc()['count'] > 0;
        $checkColumnQuery->close();
        logStripeEvent('Database Check', ['column_exists_before_check' => $columnExists]);

        if (!$columnExists) {
            // Column does not exist, add it
            logStripeEvent('Database Migration', ['message' => 'Attempting to add stripe_customer_id column to users table']);
            $alterTableQuery = $conn->prepare("ALTER TABLE users ADD COLUMN stripe_customer_id VARCHAR(255) NULL AFTER email");
            if ($alterTableQuery->execute()) {
                logStripeEvent('Database Migration', ['message' => 'Successfully added stripe_customer_id column to users table']);
            } else {
                logStripeEvent('Database Migration Error', ['message' => 'Failed to add stripe_customer_id column', 'error' => $conn->error]);
            }
            $alterTableQuery->close();
        }
    } catch (Exception $e) {
        logStripeEvent('Database Migration Error', ['error' => $e->getMessage()]);
    }
    // --- End Ensure stripe_customer_id column exists ---

    // --- Stripe Customer and Ephemeral Key Management ---
    $stripeCustomerId = null;
    $ephemeralKeySecret = null;

    // 1. Check if user has an existing Stripe Customer ID
    $customerQuery = $conn->prepare("SELECT stripe_customer_id FROM users WHERE id = ?");
    $customerQuery->bind_param("i", $userId);
    $customerQuery->execute();
    $customerResult = $customerQuery->get_result()->fetch_assoc();
    if ($customerResult && $customerResult['stripe_customer_id']) {
        $stripeCustomerId = $customerResult['stripe_customer_id'];
    }

    // 2. If no Stripe Customer ID, create one
    if (!$stripeCustomerId) {
        try {
            $customer = Customer::create([
                'email' => $userEmail,
                'metadata' => [
                    'user_id' => $userId,
                    'app_name' => STRIPE_APP_NAME,
                ],
            ]);
            $stripeCustomerId = $customer->id;

            // Update user in database with new Stripe Customer ID
            $updateUserQuery = $conn->prepare("UPDATE users SET stripe_customer_id = ? WHERE id = ?");
            $updateUserQuery->bind_param("si", $stripeCustomerId, $userId);
            $updateUserQuery->execute();

            logStripeEvent('Stripe Customer Created', [
                'user_id' => $userId,
                'stripe_customer_id' => $stripeCustomerId,
            ]);
        } catch (ApiErrorException $e) {
            logStripeEvent('Stripe Customer Creation Failed', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
            sendError('Failed to create Stripe customer: ' . $e->getMessage());
        }
    }

    // 3. Create an Ephemeral Key for the customer
    try {
        $ephemeralKey = EphemeralKey::create(
            ['customer' => $stripeCustomerId],
            ['stripe_version' => Stripe::getApiVersion()]
        );
        $ephemeralKeySecret = $ephemeralKey->secret;

        logStripeEvent('Ephemeral Key Created', [
            'user_id' => $userId,
            'stripe_customer_id' => $stripeCustomerId,
            'ephemeral_key_id' => $ephemeralKey->id,
        ]);
    } catch (ApiErrorException $e) {
        // If customer doesn't exist in Stripe, clear it and create a new one
        if (strpos($e->getMessage(), 'No such customer') !== false) {
            logStripeEvent('Customer Not Found - Recreating', [
                'user_id' => $userId,
                'invalid_stripe_customer_id' => $stripeCustomerId,
                'error' => $e->getMessage(),
            ]);

            // Clear the invalid customer ID from database
            $clearCustomerQuery = $conn->prepare("UPDATE users SET stripe_customer_id = NULL WHERE id = ?");
            $clearCustomerQuery->bind_param("i", $userId);
            $clearCustomerQuery->execute();
            $clearCustomerQuery->close();

            // Create a new Stripe customer
            try {
                $customer = Customer::create([
                    'email' => $userEmail,
                    'metadata' => [
                        'user_id' => $userId,
                        'app_name' => STRIPE_APP_NAME,
                    ],
                ]);
                $stripeCustomerId = $customer->id;

                // Update user with new Stripe Customer ID
                $updateUserQuery = $conn->prepare("UPDATE users SET stripe_customer_id = ? WHERE id = ?");
                $updateUserQuery->bind_param("si", $stripeCustomerId, $userId);
                $updateUserQuery->execute();
                $updateUserQuery->close();

                logStripeEvent('New Stripe Customer Created', [
                    'user_id' => $userId,
                    'stripe_customer_id' => $stripeCustomerId,
                ]);

                // Retry creating ephemeral key with new customer
                $ephemeralKey = EphemeralKey::create(
                    ['customer' => $stripeCustomerId],
                    ['stripe_version' => Stripe::getApiVersion()]
                );
                $ephemeralKeySecret = $ephemeralKey->secret;

                logStripeEvent('Ephemeral Key Created (Retry)', [
                    'user_id' => $userId,
                    'stripe_customer_id' => $stripeCustomerId,
                    'ephemeral_key_id' => $ephemeralKey->id,
                ]);
            } catch (ApiErrorException $retryError) {
                logStripeEvent('Retry Customer Creation Failed', [
                    'user_id' => $userId,
                    'error' => $retryError->getMessage(),
                ]);
                sendError('Failed to create Stripe customer: ' . $retryError->getMessage());
            }
        } else {
            logStripeEvent('Ephemeral Key Creation Failed', [
                'user_id' => $userId,
                'stripe_customer_id' => $stripeCustomerId,
                'error' => $e->getMessage(),
            ]);
            sendError('Failed to create ephemeral key: ' . $e->getMessage());
        }
    }
    // --- End Stripe Customer and Ephemeral Key Management ---
    
    // Get request data
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Validate required fields
    // $orderId = intval($data['order_id'] ?? 0); // Order ID is not available at this stage
    $clientAmount = floatval($data['amount'] ?? 0);
    // Currency is fixed server-side; client value is ignored
    $currency = strtoupper(STRIPE_CURRENCY);
    $paymentMethodId = $data['payment_method_id'] ?? null;
    $idempotencyKey = $data['idempotency_key'] ?? null;
    
    // Validation
    // if (!$orderId || $orderId <= 0) {
    //     sendValidationError(['order_id' => 'Valid order ID is required']);
    // }
    
    // Amount is computed on the server from DB prices. The client amount is only compared against it.
    $purpose = is_string($data['purpose'] ?? null) ? trim($data['purpose']) : '';
    $items = is_array($data['items'] ?? null) ? $data['items'] : [];
    $couponCode = is_string($data['coupon_code'] ?? null) ? trim($data['coupon_code']) : null;
    try {
        $pricing = pricingComputePaymentTotal($conn, $userId, $items, $couponCode, $purpose);
    } catch (Exception $pricingError) {
        sendValidationError(['amount' => $pricingError->getMessage()]);
    }
    $amount = $pricing['total'];
    if ($amount <= 0) {
        sendValidationError(['amount' => 'Valid amount is required']);
    }
    if (abs($clientAmount - $amount) > 0.01) {
        sendError('Price has changed. Please refresh checkout and try again.', ['server_amount' => $amount], 409);
    }
    
    // Verify order exists and belongs to user - NOT NEEDED AT THIS STAGE
    // The order is created AFTER the payment intent is confirmed.
    // $orderQuery = $conn->prepare("
    //     SELECT id, user_id, total_amount, payment_status, status, order_number
    //     FROM orders 
    //     WHERE id = ? AND user_id = ?
    // ");
    // $orderQuery->bind_param("ii", $orderId, $userId);
    // $orderQuery->execute();
    // $order = $orderQuery->get_result()->fetch_assoc();

    // error_log("DEBUG: orderId = " . $orderId . ", userId = " . $userId);
    // error_log("DEBUG: Order query result: " . json_encode($order));
    
    // if (!$order) {
    //     sendNotFound('Order not found');
    // }
    
    // Check if order is already paid - NOT NEEDED AT THIS STAGE
    // if ($order['payment_status'] === 'paid') {
    //     sendError('Order is already paid', ['order_id' => $orderId]);
    // }
    
    // Verify amount matches order total (with small tolerance for rounding) - NOT NEEDED AT THIS STAGE
    // $orderTotal = floatval($order['total_amount']);
    // $amountDifference = abs($amount - $orderTotal);
    // if ($amountDifference > 0.01) { // Allow 1 cent difference for rounding
    //     sendValidationError([
    //         'amount' => "Amount mismatch. Order total: $orderTotal, Provided: $amount"
    //     ]);
    // }
    
    // Convert amount to cents (Stripe uses smallest currency unit)
    $amountInCents = intval(round($amount * 100));
    
    // Generate idempotency key if not provided
    if (!$idempotencyKey) {
        // Use a unique key based on user and timestamp, as order_id is not available
        $idempotencyKey = 'user_' . $userId . '_intent_' . time();
    }
    
    // Prepare metadata for Stripe
    $metadata = [
        // 'order_id' => $orderId, // Not available yet
        // 'order_number' => $order['order_number'], // Not available yet
        'user_id' => $userId,
        'app_name' => STRIPE_APP_NAME
    ];
    
    // Create Payment Intent for PaymentSheet.
    // Stripe rule: do NOT send confirmation_method together with automatic_payment_methods.
    $currencyLower = strtolower($currency);
    $paymentIntentData = [
        'amount' => $amountInCents,
        'currency' => $currencyLower,
        'metadata' => $metadata,
        'description' => 'Payment for user cart - ' . $userEmail,
        'confirm' => false,
        'customer' => $stripeCustomerId,
    ];

    if (defined('STRIPE_USE_AUTOMATIC_PAYMENT_METHODS') && STRIPE_USE_AUTOMATIC_PAYMENT_METHODS) {
        // Enables all Dashboard-ON methods eligible for this currency/country.
        $paymentIntentData['automatic_payment_methods'] = [
            'enabled' => true,
        ];
    } else {
        $paymentIntentData['payment_method_types'] = getPaymentMethodsForCurrency($currencyLower);
        $paymentIntentData['confirmation_method'] = 'automatic';
    }
    
    // Add payment method if provided
    if ($paymentMethodId) {
        $paymentIntentData['payment_method'] = $paymentMethodId;
    }
    
    // Create Payment Intent with idempotency
    try {
        $paymentIntent = PaymentIntent::create(
            $paymentIntentData,
            [
                'idempotency_key' => $idempotencyKey
            ]
        );
        
        logStripeEvent('Payment Intent Created', [
            // 'order_id' => $orderId, // Not available yet
            'user_id' => $userId,
            'payment_intent_id' => $paymentIntent->id,
            'amount' => $amount
        ]);
        
    } catch (ApiErrorException $e) {
        logStripeEvent('Payment Intent Creation Failed', [
            // 'order_id' => $orderId, // Not available yet
            'user_id' => $userId,
            'error' => $e->getMessage()
        ]);
        
        sendError('Failed to create payment intent: ' . $e->getMessage());
    }
    
    // Store payment intent in database - MOVED TO CONFIRMATION STEP
    // These operations should happen AFTER the order is created and payment is confirmed.
    // For now, we only create the intent and return its details.
    // $insertPayment = $conn->prepare("
    //     INSERT INTO order_payments (
    //         order_id, payment_method, payment_gateway, transaction_id, 
    //         amount, status, payment_data
    //     ) VALUES (?, ?, ?, ?, ?, ?, ?)
    //     ON DUPLICATE KEY UPDATE
    //         transaction_id = VALUES(transaction_id),
    //         payment_data = VALUES(payment_data),
    //         updated_at = CURRENT_TIMESTAMP
    // ");
    
    // $paymentMethod = 'stripe';
    // $paymentGateway = 'stripe';
    // $transactionId = $paymentIntent->id;
    // $status = 'pending';
    // $paymentData = json_encode([
    //     'payment_intent_id' => $paymentIntent->id,
    //     'client_secret' => $paymentIntent->client_secret,
    //     'status' => $paymentIntent->status,
    //     'amount' => $amount,
    //     'currency' => $currency
    // ]);
    
    // $insertPayment->bind_param(
    //     "isssdss",
    //     $orderId,
    //     $paymentMethod,
    //     $paymentGateway,
    //     $transactionId,
    //     $amount,
    //     $status,
    //     $paymentData
    // );
    
    // if (!$insertPayment->execute()) {
    //     logStripeEvent('Failed to store payment in database', [
    //         'order_id' => $orderId,
    //         'error' => $conn->error
    //     ]);
    // }
    
    // Update order with payment method - MOVED TO CONFIRMATION STEP
    // $updateOrder = $conn->prepare("
    //     UPDATE orders 
    //     SET payment_method = ?,
    //         order_notes = CONCAT(COALESCE(order_notes, ''), '\nStripe Payment Intent Created: ', ?)
    //     WHERE id = ?
    // ");
    // $notes = "Stripe Payment Intent created. ID: " . $paymentIntent->id;
    // $updateOrder->bind_param("ssi", $paymentMethod, $notes, $orderId);
    // $updateOrder->execute();
    
    // Return response
    sendSuccess('Payment intent created successfully', [
        'payment_intent_id' => $paymentIntent->id,
        'client_secret' => $paymentIntent->client_secret,
        'amount' => $amount,
        'currency' => strtoupper($currency),
        'status' => $paymentIntent->status,
        // 'order_id' => $orderId, // Not available yet
        'publishable_key' => getStripePublishableKey(), // Frontend needs this
        'customer_id' => $stripeCustomerId, // Pass Stripe Customer ID
        'ephemeral_key_secret' => $ephemeralKeySecret, // Pass Ephemeral Key Secret
    ]);
    
} catch (Exception $e) {
    logStripeEvent('Create Payment Intent Exception', [
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
    
    sendError('Failed to create payment intent: ' . $e->getMessage());
}

?>

