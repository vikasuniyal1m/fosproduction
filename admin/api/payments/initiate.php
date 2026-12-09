<?php
/**
 * Initiate Payment API
 * POST /api/payments/initiate.php
 * Initiates payment with payment gateway (uses existing orders table)
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

try {
    // Verify authentication (optional)
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $userId = $user['id'];
    
    $data = json_decode(file_get_contents('php://input'), true);
    $orderId = intval($data['order_id'] ?? 0);
    $paymentMethod = $data['payment_method'] ?? 'card';
    $amount = floatval($data['amount'] ?? 0);
    
    if (!$orderId || $amount <= 0) {
        sendValidationError([
            'order_id' => 'Valid order ID is required',
            'amount' => 'Valid amount is required'
        ]);
    }
    
    // Verify order belongs to user
    $orderCheck = $conn->prepare("SELECT id, total_amount, status, payment_status FROM orders WHERE id = ? AND user_id = ?");
    $orderCheck->bind_param("ii", $orderId, $userId);
    $orderCheck->execute();
    $order = $orderCheck->get_result()->fetch_assoc();
    
    if (!$order) {
        sendNotFound('Order not found');
    }
    
    if ($order['payment_status'] === 'paid') {
        sendError('Order is already paid');
    }
    
    // Gateway-specific initiation (mock for now - SDK integration needed)
    $gatewayResponse = null;
    $transactionId = null;
    
    switch ($paymentMethod) {
        case 'stripe':
        case 'card':
            $transactionId = 'pi_mock_' . time();
            $gatewayResponse = [
                'client_secret' => 'pi_mock_' . time() . '_secret',
                'payment_intent_id' => $transactionId,
                'status' => 'requires_payment_method',
                'note' => 'Stripe SDK integration required. Add Stripe API keys in config.'
            ];
            break;
            
        case 'razorpay':
            $transactionId = 'order_mock_' . time();
            $gatewayResponse = [
                'order_id' => $transactionId,
                'amount' => $amount * 100,
                'currency' => 'INR',
                'key' => 'rzp_test_XXXXX',
                'note' => 'Razorpay SDK integration required. Add Razorpay API keys in config.'
            ];
            break;
            
        case 'paypal':
            $transactionId = 'PAYPAL-' . time();
            $gatewayResponse = [
                'order_id' => $transactionId,
                'status' => 'CREATED',
                'approve_url' => 'https://www.paypal.com/checkoutnow?token=' . $transactionId,
                'note' => 'PayPal SDK integration required. Add PayPal API keys in config.'
            ];
            break;
            
        case 'apple_pay':
        case 'google_pay':
            $transactionId = strtoupper($paymentMethod) . '_' . time();
            $gatewayResponse = [
                'status' => 'ready',
                'payment_method' => $paymentMethod,
                'note' => 'Native payment SDK integration required.'
            ];
            break;
            
        default:
            sendError('Unsupported payment method');
    }
    
    // Update order with transaction info (store in order_notes or use tracking_number temporarily)
    $updateOrder = $conn->prepare("
        UPDATE orders 
        SET payment_method = ?,
            order_notes = CONCAT(COALESCE(order_notes, ''), '\nPayment Initiated: ', ?)
        WHERE id = ?
    ");
    $notes = "Payment initiated via $paymentMethod. Transaction ID: $transactionId";
    $updateOrder->bind_param("ssi", $paymentMethod, $notes, $orderId);
    $updateOrder->execute();
    
    sendSuccess('Payment initiated successfully', [
        'order_id' => $orderId,
        'payment_method' => $paymentMethod,
        'amount' => $amount,
        'gateway_response' => $gatewayResponse,
        'transaction_id' => $transactionId
    ]);
    
} catch (Exception $e) {
    sendError('Failed to initiate payment: ' . $e->getMessage());
}

