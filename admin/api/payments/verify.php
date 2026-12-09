<?php
/**
 * Verify Payment API
 * POST /api/payments/verify.php
 * Marks an order as paid ONLY when Stripe confirms the PaymentIntent
 * (succeeded, same user, same amount, not used for another order).
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', null, 405);
}

try {
    $user = verifyAuth(false);
    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $userId = $user['id'];

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = [];
    }
    $orderId = intval($data['order_id'] ?? 0);
    $paymentIntentRef = is_string($data['transaction_id'] ?? null) ? trim($data['transaction_id']) : '';

    if (!$orderId) {
        sendValidationError(['order_id' => 'Order ID is required']);
    }

    $stmt = $conn->prepare("SELECT id, payment_status, total_amount FROM orders WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $orderId, $userId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        sendNotFound('Order not found');
    }

    if ($order['payment_status'] === 'paid') {
        sendSuccess('Payment already verified', ['order_id' => $orderId, 'status' => 'paid']);
    }

    securityVerifyPaymentIntent($paymentIntentRef, $userId, (int)round((float)$order['total_amount'] * 100));
    securityClaimPaymentIntent($paymentIntentRef);

    $updateOrder = $conn->prepare("
        UPDATE orders
        SET payment_status = 'paid',
            order_notes = CONCAT(COALESCE(order_notes, ''), '\nPayment Verified: ', ?)
        WHERE id = ?
    ");
    $verifyNote = "Payment verified. Transaction ID: " . $paymentIntentRef;
    $updateOrder->bind_param("si", $verifyNote, $orderId);
    $updateOrder->execute();

    sendSuccess('Payment verified successfully', [
        'order_id' => $orderId,
        'status' => 'paid',
        'transaction_id' => $paymentIntentRef,
    ]);
} catch (Exception $e) {
    sendError('Payment verification failed: ' . $e->getMessage(), null, 400);
}
