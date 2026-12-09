<?php
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php';

if(!isset($_GET['id']) || empty($_GET['id'])) {
    header('Location: orders.php');
    exit;
}

$order_id = (int)$_GET['id'];

// Get order details
$order_sql = "
    SELECT o.*, u.name as customer_name, u.email as customer_email, u.phone as customer_phone
    FROM orders o 
    JOIN users u ON o.user_id = u.id 
    WHERE o.id = ?
";
$stmt = $conn->prepare($order_sql);
$stmt->bind_param('i', $order_id);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();

if(!$order) {
    echo "<div class='alert alert-danger'>Order not found</div>";
    include './partials/layouts/layoutBottom.php';
    exit;
}

// Get order items
$items_sql = "
    SELECT oi.*, p.name as product_name, p.sku as product_sku
    FROM order_items oi 
    LEFT JOIN products p ON oi.product_id = p.id 
    WHERE oi.order_id = ?
";
$stmt = $conn->prepare($items_sql);
$stmt->bind_param('i', $order_id);
$stmt->execute();
$order_items = $stmt->get_result();

// Calculate totals
$subtotal = 0;
while($item = $order_items->fetch_assoc()) {
    $subtotal += $item['total'];
}
$order_items->data_seek(0); // Reset pointer

// Status update handling
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $new_status = $_POST['status'];
    $tracking_number = $_POST['tracking_number'] ?? null;
    $old_status = $order['status'];
    
    $update_sql = "UPDATE orders SET status = ?, tracking_number = ? WHERE id = ?";
    $stmt = $conn->prepare($update_sql);
    $stmt->bind_param('ssi', $new_status, $tracking_number, $order_id);
    
    if($stmt->execute()) {
        $success_message = "Order status updated successfully!";
        // Refresh order data
        $order['status'] = $new_status;
        $order['tracking_number'] = $tracking_number;
        
        // Send invoice email when order is marked as delivered
        if ($new_status === 'delivered' && $old_status !== 'delivered') {
            try {
                // Get user's API token for invoice URL
                $userTokenQuery = "SELECT api_token FROM users WHERE id = ?";
                $userTokenStmt = $conn->prepare($userTokenQuery);
                $userTokenStmt->bind_param('i', $order['user_id']);
                $userTokenStmt->execute();
                $userTokenResult = $userTokenStmt->get_result();
                $userTokenRow = $userTokenResult->fetch_assoc();
                
                $userToken = null;
                if ($userTokenRow && !empty($userTokenRow['api_token'])) {
                    $userToken = $userTokenRow['api_token'];
                } else {
                    // Generate token if not exists
                    $tokenData = $order['user_id'] . ':' . bin2hex(random_bytes(8));
                    $userToken = base64_encode($tokenData);
                }
                
                // Generate invoice URL
                $baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'];
                $invoiceUrl = $baseUrl . '/api/invoice/view.php?id=' . $order_id . '&token=' . rawurlencode($userToken);
                
                // Send invoice email via notification service
                require_once __DIR__ . '/api/helpers/notification_service.php';
                
                $notificationService = new NotificationService();
                $notificationResult = $notificationService->sendInvoiceEmail(
                    $order['user_id'],
                    $order['customer_email'],
                    $order['customer_name'],
                    $order,
                    $invoiceUrl,
                    $order['customer_phone'] ?? ''
                );
                
                // Log result
                if ($notificationResult['email']['success']) {
                    $success_message .= " Invoice email sent to customer.";
                } else {
                    error_log('Failed to send invoice email: ' . ($notificationResult['email']['message'] ?? 'Unknown error'));
                }
            } catch (Exception $e) {
                // Log error but don't fail the status update
                error_log('Error sending invoice email: ' . $e->getMessage());
            }
        }
    } else {
        $error_message = "Error updating order status";
    }
}

// Payment status update handling
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_payment_status'])) {
    $new_payment_status = $_POST['payment_status'];
    
    $update_sql = "UPDATE orders SET payment_status = ? WHERE id = ?";
    $stmt = $conn->prepare($update_sql);
    $stmt->bind_param('si', $new_payment_status, $order_id);
    
    if($stmt->execute()) {
        $success_message = "Payment status updated successfully!";
        $order['payment_status'] = $new_payment_status;
    } else {
        $error_message = "Error updating payment status";
    }
}
?>

<div class="dashboard-main-body">
    <!-- Header -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <div>
            <h4 class="fw-bold mb-0 text-primary">Order #<?= $order['order_number'] ?></h4>
            <p class="text-muted mb-0">Placed on <?= date('F j, Y \a\t g:i A', strtotime($order['order_date'])) ?></p>
        </div>
        <div class="d-flex gap-2">
            <a href="generate-invoice.php?id=<?= $order['id'] ?>" target="_blank" class="btn btn-primary">
                <iconify-icon icon="mdi:file-pdf" class="me-1"></iconify-icon>
                Generate Invoice
            </a>
            <a href="orders.php" class="btn btn-outline-secondary">
                <iconify-icon icon="mdi:arrow-left" class="me-1"></iconify-icon>
                Back to Orders
            </a>
        </div>
    </div>

    <!-- Alerts -->
    <?php if(isset($success_message)): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?= $success_message ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
    
    <?php if(isset($error_message)): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <?= $error_message ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="row gy-4">
        <!-- Order Summary -->
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Order Items</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Product</th>
                                    <th>Price</th>
                                    <th>Quantity</th>
                                    <th class="text-end pe-4">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($item = $order_items->fetch_assoc()): ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="fw-medium"><?= htmlspecialchars($item['product_name']) ?></div>
                                        <?php if($item['product_sku']): ?>
                                        <small class="text-muted">SKU: <?= $item['product_sku'] ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>$<?= number_format($item['price'], 2) ?></td>
                                    <td><?= $item['quantity'] ?></td>
                                    <td class="text-end pe-4 fw-semibold">$<?= number_format($item['total'], 2) ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Order Status Update -->
            <div class="card mt-4">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Update Order Status</h6>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Order Status</label>
                                <select name="status" class="form-select" required>
                                    <option value="pending" <?= $order['status'] == 'pending' ? 'selected' : '' ?>>Pending</option>
                                    <option value="confirmed" <?= $order['status'] == 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                                    <option value="processing" <?= $order['status'] == 'processing' ? 'selected' : '' ?>>Processing</option>
                                    <option value="shipped" <?= $order['status'] == 'shipped' ? 'selected' : '' ?>>Shipped</option>
                                    <option value="delivered" <?= $order['status'] == 'delivered' ? 'selected' : '' ?>>Delivered</option>
                                    <option value="cancelled" <?= $order['status'] == 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Tracking Number</label>
                                <input type="text" name="tracking_number" class="form-control" 
                                       value="<?= htmlspecialchars($order['tracking_number'] ?? '') ?>" 
                                       placeholder="Enter tracking number">
                            </div>
                            <div class="col-12">
                                <button type="submit" name="update_status" class="btn btn-primary">
                                    Update Status
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Sidebar -->
        <div class="col-lg-4">
            <!-- Order Summary -->
            <div class="card">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Order Summary</h6>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Subtotal:</span>
                        <span>$<?= number_format($subtotal, 2) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Shipping:</span>
                        <span>$<?= number_format($order['shipping_cost'], 2) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Tax:</span>
                        <span>$<?= number_format($order['tax_amount'], 2) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Discount:</span>
                        <span class="text-danger">-$<?= number_format($order['discount_amount'], 2) ?></span>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between mb-3">
                        <span class="fw-semibold">Total:</span>
                        <span class="fw-bold text-primary">$<?= number_format($order['total_amount'], 2) ?></span>
                    </div>
                    
                    <div class="row g-2">
                        <div class="col-6">
                            <div class="text-center p-2 rounded bg-light">
                                <div class="fw-semibold text-<?= getStatusColor($order['status']) ?>">
                                    <?= ucfirst($order['status']) ?>
                                </div>
                                <small class="text-muted">Order Status</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="text-center p-2 rounded bg-light">
                                <div class="fw-semibold text-<?= getPaymentStatusColor($order['payment_status']) ?>">
                                    <?= ucfirst($order['payment_status']) ?>
                                </div>
                                <small class="text-muted">Payment</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payment Status Update -->
            <div class="card mt-4">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Payment Status</h6>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <select name="payment_status" class="form-select" required>
                                <option value="pending" <?= $order['payment_status'] == 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="paid" <?= $order['payment_status'] == 'paid' ? 'selected' : '' ?>>Paid</option>
                                <option value="failed" <?= $order['payment_status'] == 'failed' ? 'selected' : '' ?>>Failed</option>
                                <option value="refunded" <?= $order['payment_status'] == 'refunded' ? 'selected' : '' ?>>Refunded</option>
                            </select>
                        </div>
                        <button type="submit" name="update_payment_status" class="btn btn-outline-primary w-100">
                            Update Payment Status
                        </button>
                    </form>
                </div>
            </div>

            <!-- Customer Information -->
            <div class="card mt-4">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Customer Information</h6>
                </div>
                <div class="card-body">
                    <div class="mb-2">
                        <strong><?= htmlspecialchars($order['customer_name']) ?></strong>
                    </div>
                    <div class="mb-2">
                        <iconify-icon icon="mdi:email" class="text-muted me-2"></iconify-icon>
                        <?= htmlspecialchars($order['customer_email']) ?>
                    </div>
                    <?php if($order['customer_phone']): ?>
                    <div class="mb-2">
                        <iconify-icon icon="mdi:phone" class="text-muted me-2"></iconify-icon>
                        <?= htmlspecialchars($order['customer_phone']) ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Shipping Address -->
            <div class="card mt-4">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Shipping Address</h6>
                </div>
                <div class="card-body">
                    <?php if($order['shipping_address']): ?>
                        <?= nl2br(htmlspecialchars($order['shipping_address'])) ?>
                    <?php else: ?>
                        <span class="text-muted">No shipping address provided</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
// Helper functions
function getStatusColor($status) {
    switch($status) {
        case 'pending': return 'warning';
        case 'confirmed': return 'info';
        case 'processing': return 'primary';
        case 'shipped': return 'secondary';
        case 'delivered': return 'success';
        case 'cancelled': return 'danger';
        default: return 'secondary';
    }
}

function getPaymentStatusColor($status) {
    switch($status) {
        case 'pending': return 'warning';
        case 'paid': return 'success';
        case 'failed': return 'danger';
        case 'refunded': return 'info';
        default: return 'secondary';
    }
}

include './partials/layouts/layoutBottom.php'; 
?>