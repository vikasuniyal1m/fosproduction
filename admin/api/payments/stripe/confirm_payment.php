<?php
/**
 * Confirm Stripe Payment API
 * POST /api/payments/stripe/confirm_payment.php
 * 
 * Confirms a payment after frontend confirmation
 * Updates order status and payment records
 * 
 * SECURITY:
 * - Verifies payment intent status with Stripe
 * - Server-side validation of payment success
 * - Updates order only if payment is actually successful
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/rate_limit.php';

enforceRateLimit('payment', 20, 60);
require_once __DIR__ . '/../../../config/stripe_config.php';

// Load Stripe PHP SDK
// Make sure vendor/stripe/stripe-php is installed via composer
require_once __DIR__ . '/../../../vendor/autoload.php';

use Stripe\Stripe;
use Stripe\PaymentIntent;
use Stripe\Exception\ApiErrorException;

// Initialize Stripe
Stripe::setApiKey(getStripeSecretKey());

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
    
    // Get request data
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Validate required fields
    $orderId = intval($data['order_id'] ?? 0);
    $paymentIntentId = $data['payment_intent_id'] ?? null;
    
    if (!$orderId || $orderId <= 0) {
        sendValidationError(['order_id' => 'Valid order ID is required']);
    }
    
    if (!$paymentIntentId) {
        sendValidationError(['payment_intent_id' => 'Payment Intent ID is required']);
    }
    
    // Verify order exists and belongs to user
    $orderQuery = $conn->prepare("
        SELECT id, user_id, total_amount, payment_status, status, order_number
        FROM orders 
        WHERE id = ? AND user_id = ?
    ");
    $orderQuery->bind_param("ii", $orderId, $userId);
    $orderQuery->execute();
    $order = $orderQuery->get_result()->fetch_assoc();
    
    if (!$order) {
        sendNotFound('Order not found');
    }
    
    // Check if already paid
    if ($order['payment_status'] === 'paid') {
        sendSuccess('Payment already confirmed', [
            'order_id' => $orderId,
            'status' => 'paid'
        ]);
    }
    
    // Retrieve Payment Intent from Stripe
    try {
        $paymentIntent = PaymentIntent::retrieve($paymentIntentId);
    } catch (ApiErrorException $e) {
        logStripeEvent('Failed to retrieve Payment Intent', [
            'payment_intent_id' => $paymentIntentId,
            'error' => $e->getMessage()
        ]);
        
        sendError('Failed to retrieve payment intent: ' . $e->getMessage());
    }
    
    // Verify payment intent belongs to this order
    if ($paymentIntent->metadata->order_id != $orderId) {
        sendError('Payment intent does not match order');
    }
    
    // Check payment status
    $paymentStatus = $paymentIntent->status;
    
    if ($paymentStatus === 'succeeded') {
        // Payment successful - update order
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Update order payment status
            $updateOrder = $conn->prepare("
                UPDATE orders 
                SET payment_status = 'paid',
                    status = 'confirmed',
                    order_notes = CONCAT(COALESCE(order_notes, ''), '\nPayment Confirmed via Stripe: ', ?)
                WHERE id = ?
            ");
            $notes = "Payment confirmed. Payment Intent: " . $paymentIntentId;
            $updateOrder->bind_param("si", $notes, $orderId);
            $updateOrder->execute();
            
            // Update payment record
            $updatePayment = $conn->prepare("
                UPDATE order_payments 
                SET status = 'success',
                    payment_data = JSON_SET(
                        COALESCE(payment_data, '{}'),
                        '$.confirmed_at', NOW(),
                        '$.stripe_status', ?,
                        '$.charge_id', ?
                    )
                WHERE order_id = ? AND transaction_id = ?
            ");
            $chargeId = $paymentIntent->charges->data[0]->id ?? null;
            $updatePayment->bind_param("ssis", $paymentStatus, $chargeId, $orderId, $paymentIntentId);
            $updatePayment->execute();
            
            // Commit transaction
            $conn->commit();
            
            logStripeEvent('Payment Confirmed Successfully', [
                'order_id' => $orderId,
                'payment_intent_id' => $paymentIntentId,
                'charge_id' => $chargeId
            ]);
            
            sendSuccess('Payment confirmed successfully', [
                'order_id' => $orderId,
                'payment_intent_id' => $paymentIntentId,
                'status' => 'paid',
                'charge_id' => $chargeId
            ]);
            
        } catch (Exception $e) {
            // Rollback on error
            $conn->rollback();
            throw $e;
        }
        
    } elseif ($paymentStatus === 'requires_payment_method' || 
              $paymentStatus === 'requires_confirmation' ||
              $paymentStatus === 'requires_action') {
        // Payment needs more action
        sendError('Payment requires additional action', [
            'status' => $paymentStatus,
            'client_secret' => $paymentIntent->client_secret
        ], 402); // 402 Payment Required
        
    } elseif ($paymentStatus === 'canceled') {
        // Payment was canceled
        $updateOrder = $conn->prepare("
            UPDATE orders 
            SET payment_status = 'failed',
                order_notes = CONCAT(COALESCE(order_notes, ''), '\nPayment Canceled: ', ?)
            WHERE id = ?
        ");
        $notes = "Payment canceled. Payment Intent: " . $paymentIntentId;
        $updateOrder->bind_param("si", $notes, $orderId);
        $updateOrder->execute();
        
        sendError('Payment was canceled', [
            'status' => $paymentStatus
        ]);
        
    } else {
        // Payment failed or other status
        $updateOrder = $conn->prepare("
            UPDATE orders 
            SET payment_status = 'failed',
                order_notes = CONCAT(COALESCE(order_notes, ''), '\nPayment Failed: ', ?)
            WHERE id = ?
        ");
        $notes = "Payment failed. Status: $paymentStatus. Payment Intent: " . $paymentIntentId;
        $updateOrder->bind_param("si", $notes, $orderId);
        $updateOrder->execute();
        
        sendError('Payment failed', [
            'status' => $paymentStatus,
            'message' => $paymentIntent->last_payment_error->message ?? 'Unknown error'
        ]);
    }
    
} catch (Exception $e) {
    logStripeEvent('Confirm Payment Exception', [
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
    
    sendError('Failed to confirm payment: ' . $e->getMessage());
}

?>

