<?php
/**
 * Get Stripe Payment Status API
 * GET /api/payments/stripe/get_status.php
 * 
 * Gets the current status of a payment intent
 * Useful for polling or checking payment status
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../../config/stripe_config.php';

// Load Stripe PHP SDK
// Make sure vendor/stripe/stripe-php is installed via composer
require_once __DIR__ . '/../../../vendor/autoload.php';

use Stripe\Stripe;
use Stripe\PaymentIntent;
use Stripe\Exception\ApiErrorException;

// Initialize Stripe
Stripe::setApiKey(getStripeSecretKey());

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', null, 405);
}

try {
    // Verify authentication (optional)
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $userId = $user['id'];
    
    // Get parameters
    $orderId = intval($_GET['order_id'] ?? 0);
    $paymentIntentId = $_GET['payment_intent_id'] ?? null;
    
    if (!$orderId && !$paymentIntentId) {
        sendValidationError([
            'order_id' => 'Order ID or Payment Intent ID is required'
        ]);
    }
    
    // If order_id provided, verify ownership
    if ($orderId) {
        $orderQuery = $conn->prepare("
            SELECT id, user_id, payment_status, order_number
            FROM orders 
            WHERE id = ? AND user_id = ?
        ");
        $orderQuery->bind_param("ii", $orderId, $userId);
        $orderQuery->execute();
        $order = $orderQuery->get_result()->fetch_assoc();
        
        if (!$order) {
            sendNotFound('Order not found');
        }
        
        // Get payment intent from database if not provided
        if (!$paymentIntentId) {
            $paymentQuery = $conn->prepare("
                SELECT transaction_id, payment_data 
                FROM order_payments 
                WHERE order_id = ? AND payment_gateway = 'stripe'
                ORDER BY created_at DESC 
                LIMIT 1
            ");
            $paymentQuery->bind_param("i", $orderId);
            $paymentQuery->execute();
            $payment = $paymentQuery->get_result()->fetch_assoc();
            
            if ($payment) {
                $paymentData = json_decode($payment['payment_data'], true);
                $paymentIntentId = $paymentData['payment_intent_id'] ?? $payment['transaction_id'];
            }
        }
    }
    
    if (!$paymentIntentId) {
        sendNotFound('Payment intent not found');
    }
    
    // Retrieve Payment Intent from Stripe
    try {
        $paymentIntent = PaymentIntent::retrieve($paymentIntentId);
    } catch (ApiErrorException $e) {
        sendError('Failed to retrieve payment intent: ' . $e->getMessage());
    }
    
    // Prepare response
    $response = [
        'payment_intent_id' => $paymentIntent->id,
        'status' => $paymentIntent->status,
        'amount' => $paymentIntent->amount / 100, // Convert from cents
        'currency' => strtoupper($paymentIntent->currency),
        'created' => date('Y-m-d H:i:s', $paymentIntent->created),
    ];
    
    // Add charge information if available
    if (!empty($paymentIntent->charges->data)) {
        $charge = $paymentIntent->charges->data[0];
        $response['charge_id'] = $charge->id;
        $response['charge_status'] = $charge->status;
        $response['paid'] = $charge->paid;
    }
    
    // Add error information if payment failed
    if ($paymentIntent->last_payment_error) {
        $response['error'] = [
            'message' => $paymentIntent->last_payment_error->message,
            'type' => $paymentIntent->last_payment_error->type,
            'code' => $paymentIntent->last_payment_error->code ?? null
        ];
    }
    
    // Add order info if available
    if (isset($order)) {
        $response['order_id'] = $order['id'];
        $response['order_number'] = $order['order_number'];
        $response['order_payment_status'] = $order['payment_status'];
    }
    
    sendSuccess('Payment status retrieved', $response);
    
} catch (Exception $e) {
    logStripeEvent('Get Payment Status Exception', [
        'error' => $e->getMessage()
    ]);
    
    sendError('Failed to get payment status: ' . $e->getMessage());
}

?>

