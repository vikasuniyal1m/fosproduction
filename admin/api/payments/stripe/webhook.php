<?php
/**
 * Stripe Webhook Endpoint
 * POST /api/payments/stripe/webhook.php
 * 
 * Handles incoming Stripe webhook events to update order and payment statuses.
 * 
 * SECURITY:
 * - Verify webhook signature to ensure the event is from Stripe.
 * - Handle events idempotently to prevent duplicate processing.
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../../config/stripe_config.php';
require_once __DIR__ . '/../../helpers/response.php';

// Load Stripe PHP SDK
require_once __DIR__ . '/../../../vendor/autoload.php';

use Stripe\Stripe;
use Stripe\Webhook;
use Stripe\Exception\SignatureVerificationException;

// Initialize Stripe
Stripe::setApiKey(getStripeSecretKey());

// Get the webhook payload and header
$payload = @file_get_contents('php://input');
$sig_header = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? null;

if (!$sig_header) {
    http_response_code(400);
    echo json_encode(['error' => 'No Stripe-Signature header found']);
    exit();
}

try {
    $event = Webhook::constructEvent(
        $payload, $sig_header, STRIPE_WEBHOOK_SECRET
    );
} catch (SignatureVerificationException $e) {
    // Invalid signature
    logStripeEvent('Webhook Signature Verification Failed', ['error' => $e->getMessage()]);
    http_response_code(400);
    echo json_encode(['error' => 'Invalid webhook signature']);
    exit();
} catch (\UnexpectedValueException $e) {
    // Invalid payload
    logStripeEvent('Webhook Invalid Payload', ['error' => $e->getMessage()]);
    http_response_code(400);
    echo json_encode(['error' => 'Invalid payload']);
    exit();
}

// Log the event for debugging
logStripeEvent('Webhook Event Received', ['type' => $event->type, 'id' => $event->id]);

// Handle the event
switch ($event->type) {
    case 'payment_intent.succeeded':
        $paymentIntent = $event->data->object; // contains a Stripe\PaymentIntent
        // Handle payment_intent.succeeded
        // Update order status to paid, etc.
        updateOrderStatus($paymentIntent->metadata->order_id, 'paid', $paymentIntent->id, $paymentIntent->charges->data[0]->id ?? null);
        logStripeEvent('Payment Intent Succeeded', ['payment_intent_id' => $paymentIntent->id, 'order_id' => $paymentIntent->metadata->order_id ?? 'N/A']);
        break;
    case 'payment_intent.payment_failed':
        $paymentIntent = $event->data->object; // contains a Stripe\PaymentIntent
        // Handle payment_intent.payment_failed
        // Update order status to failed, etc.
        updateOrderStatus($paymentIntent->metadata->order_id, 'failed', $paymentIntent->id, null, $paymentIntent->last_payment_error->message ?? 'Unknown error');
        logStripeEvent('Payment Intent Failed', ['payment_intent_id' => $paymentIntent->id, 'order_id' => $paymentIntent->metadata->order_id ?? 'N/A', 'error' => $paymentIntent->last_payment_error->message ?? '']);
        break;
    case 'charge.succeeded':
        $charge = $event->data->object; // contains a Stripe\Charge
        // Handle charge.succeeded
        // This event is often redundant if you handle payment_intent.succeeded,
        // but can be useful for specific charge-related logic.
        logStripeEvent('Charge Succeeded', ['charge_id' => $charge->id, 'payment_intent_id' => $charge->payment_intent ?? 'N/A']);
        break;
    // ... handle other event types
    default:
        // Unexpected event type
        logStripeEvent('Received unknown webhook event type', ['type' => $event->type]);
}

http_response_code(200); // Respond with 200 OK to acknowledge receipt of the event
echo json_encode(['status' => 'success']);

// Placeholder for database update function
function updateOrderStatus($orderId, $status, $paymentIntentId, $chargeId = null, $errorMessage = null) {
    global $conn; // Assuming $conn is your database connection

    if (!$orderId) {
        logStripeEvent('updateOrderStatus called with no orderId', ['status' => $status, 'payment_intent_id' => $paymentIntentId]);
        return;
    }

    // Start transaction
    $conn->begin_transaction();

    try {
        // Update order payment status
        $orderNotes = "Stripe Webhook: Payment Intent " . $status . ". ID: " . $paymentIntentId;
        if ($errorMessage) {
            $orderNotes .= ". Error: " . $errorMessage;
        }

        $updateOrder = $conn->prepare("
            UPDATE orders 
            SET payment_status = ?,
                status = ?,
                order_notes = CONCAT(COALESCE(order_notes, ''), '\n', ?)
            WHERE id = ?
        ");
        $orderStatus = ($status === 'paid') ? 'confirmed' : 'failed';
        $updateOrder->bind_param("sssi", $status, $orderStatus, $orderNotes, $orderId);
        $updateOrder->execute();

        // Update payment record
        $updatePayment = $conn->prepare("
            UPDATE order_payments 
            SET status = ?,
                transaction_id = ?,
                payment_data = JSON_SET(
                    COALESCE(payment_data, '{}'),
                    '$.webhook_status', ?,
                    '$.charge_id', ?,
                    '$.error_message', ?
                )
            WHERE order_id = ? AND payment_gateway = 'stripe'
        ");
        $webhookStatus = $status; // Use the status from the webhook event
        $updatePayment->bind_param("sssssi", $status, $paymentIntentId, $webhookStatus, $chargeId, $errorMessage, $orderId);
        $updatePayment->execute();
        
        // Commit transaction
        $conn->commit();

        logStripeEvent('Order and Payment Updated via Webhook', [
            'order_id' => $orderId,
            'payment_intent_id' => $paymentIntentId,
            'status' => $status
        ]);

    } catch (Exception $e) {
        // Rollback on error
        $conn->rollback();
        logStripeEvent('Webhook Database Update Failed', [
            'order_id' => $orderId,
            'payment_intent_id' => $paymentIntentId,
            'status' => $status,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
    }
}

?>