<?php
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Filters
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$payment_filter = isset($_GET['payment_status']) ? $_GET['payment_status'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query
$where_conditions = [];
$params = [];
$types = '';

if (!empty($status_filter)) {
    $where_conditions[] = "o.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if (!empty($payment_filter)) {
    $where_conditions[] = "o.payment_status = ?";
    $params[] = $payment_filter;
    $types .= 's';
}

if (!empty($search)) {
    $where_conditions[] = "(o.order_number LIKE ? OR u.name LIKE ? OR u.email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $types .= 'sss';
}

$where_sql = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count
$count_sql = "SELECT COUNT(*) FROM orders o JOIN users u ON o.user_id = u.id $where_sql";
$stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total_orders = $stmt->get_result()->fetch_row()[0];
$total_pages = ceil($total_orders / $limit);

// Get orders
$orders_sql = "
    SELECT o.*, u.name as customer_name, u.email as customer_email,
           COUNT(oi.id) as item_count
    FROM orders o 
    JOIN users u ON o.user_id = u.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    $where_sql
    GROUP BY o.id
    ORDER BY o.order_date DESC 
    LIMIT ? OFFSET ?
";

$params[] = $limit;
$params[] = $offset;
$types .= 'ii';

$stmt = $conn->prepare($orders_sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$orders = $stmt->get_result();

// Get status counts for filter badges
$status_counts = $conn->query("
    SELECT status, COUNT(*) as count 
    FROM orders 
    GROUP BY status
")->fetch_all(MYSQLI_ASSOC);

$payment_status_counts = $conn->query("
    SELECT payment_status, COUNT(*) as count 
    FROM orders 
    GROUP BY payment_status
")->fetch_all(MYSQLI_ASSOC);
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h4 class="fw-bold mb-0 text-primary">Order Management</h4>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-primary btn-sm" onclick="exportOrders()">
                <iconify-icon icon="mdi:export" class="me-1"></iconify-icon>
                Export
            </button>
        </div>
    </div>

    <!-- Filters Card -->
    <div class="card mb-24">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small text-muted">Order Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Status</option>
                        <option value="pending" <?= $status_filter == 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="confirmed" <?= $status_filter == 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                        <option value="processing" <?= $status_filter == 'processing' ? 'selected' : '' ?>>Processing</option>
                        <option value="shipped" <?= $status_filter == 'shipped' ? 'selected' : '' ?>>Shipped</option>
                        <option value="delivered" <?= $status_filter == 'delivered' ? 'selected' : '' ?>>Delivered</option>
                        <option value="cancelled" <?= $status_filter == 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small text-muted">Payment Status</label>
                    <select name="payment_status" class="form-select">
                        <option value="">All Payments</option>
                        <option value="pending" <?= $payment_filter == 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="paid" <?= $payment_filter == 'paid' ? 'selected' : '' ?>>Paid</option>
                        <option value="failed" <?= $payment_filter == 'failed' ? 'selected' : '' ?>>Failed</option>
                        <option value="refunded" <?= $payment_filter == 'refunded' ? 'selected' : '' ?>>Refunded</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small text-muted">Search Orders</label>
                    <input type="text" name="search" class="form-control" placeholder="Order #, Customer name or email..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">
                        <iconify-icon icon="mdi:filter" class="me-1"></iconify-icon>
                        Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Status Quick Filters -->
    <div class="row mb-24">
        <div class="col-12">
            <div class="d-flex flex-wrap gap-2">
                <a href="?status=" class="btn btn-outline-secondary btn-sm">
                    All <span class="badge bg-secondary ms-1 small-badge"><?= $total_orders ?></span>
                </a>
                <?php foreach($status_counts as $status): 
                    $color = getStatusColor($status['status']);
                ?>
                <a href="?status=<?= $status['status'] ?>" class="btn btn-outline-<?= $color ?> btn-sm">
                    <?= ucfirst($status['status']) ?> <span class="badge bg-<?= $color ?> ms-1 small-badge"><?= $status['count'] ?></span>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Orders Table -->
    <div class="card">
        <div class="card-header bg-transparent border-bottom-0 py-3">
            <h6 class="fw-semibold mb-0">Orders (<?= $total_orders ?>)</h6>
        </div>
        <div class="card-body p-0">
            <?php if($orders->num_rows > 0): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Order #</th>
                            <th>Customer</th>
                            <th>Date</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Payment</th>
                            <th>Items</th>
                            <th class="text-end pe-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($order = $orders->fetch_assoc()): ?>
                        <tr>
                            <td class="ps-4">
                                <div class="fw-semibold"><?= $order['order_number'] ?></div>
                                <small class="text-muted">ID: <?= $order['id'] ?></small>
                            </td>
                            <td>
                                <div class="fw-medium"><?= htmlspecialchars($order['customer_name']) ?></div>
                                <small class="text-muted"><?= htmlspecialchars($order['customer_email']) ?></small>
                            </td>
                            <td>
                                <div><?= date('M j, Y', strtotime($order['order_date'])) ?></div>
                                <small class="text-muted"><?= date('g:i A', strtotime($order['order_date'])) ?></small>
                            </td>
                            <td class="fw-semibold">$<?= number_format($order['total_amount'], 2) ?></td>
                            <td>
                                <span class="badge bg-<?= getStatusColor($order['status']) ?> small-badge">
                                    <?= ucfirst($order['status']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge bg-<?= getPaymentStatusColor($order['payment_status']) ?> small-badge">
                                    <?= ucfirst($order['payment_status']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="text-muted"><?= $order['item_count'] ?> items</span>
                            </td>
                            <td class="text-end pe-4">
                                <div class="btn-group">
                                    <a href="order-details.php?id=<?= $order['id'] ?>" class="btn btn-sm btn-outline-primary" title="View Details">
                                        <iconify-icon icon="mdi:eye"></iconify-icon>
                                    </a>
                                    <button class="btn btn-sm btn-outline-danger" onclick="deleteOrder(<?= $order['id'] ?>)" title="Delete Order">
                                        <iconify-icon icon="mdi:delete"></iconify-icon>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if($total_pages > 1): ?>
            <div class="card-footer bg-transparent border-top-0">
                <nav>
                    <ul class="pagination justify-content-center mb-0">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">Previous</a>
                        </li>
                        
                        <?php for($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                        </li>
                        <?php endfor; ?>
                        
                        <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">Next</a>
                        </li>
                    </ul>
                </nav>
            </div>
            <?php endif; ?>

            <?php else: ?>
            <div class="text-center py-5">
                <iconify-icon icon="mdi:package-variant" class="display-4 text-muted mb-3"></iconify-icon>
                <h5 class="text-muted">No orders found</h5>
                <p class="text-muted">Try adjusting your filters or search terms</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function exportOrders() {
    // Get current filters
    const params = new URLSearchParams(window.location.search);
    window.open(`export-orders.php?${params.toString()}`, '_blank');
}

function deleteOrder(orderId) {
    if(confirm('Are you sure you want to delete this order? This action cannot be undone.')) {
        fetch(`ajax/delete-order.php?id=${orderId}`, {
            method: 'DELETE'
        })
        .then(response => response.json())
        .then(data => {
            if(data.success) {
                showNotification('Order deleted successfully', 'success');
                setTimeout(() => location.reload(), 1000);
            } else {
                showNotification(data.message || 'Error deleting order', 'error');
            }
        })
        .catch(error => {
            showNotification('Network error occurred', 'error');
        });
    }
}

function showNotification(message, type) {
    const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
    const notification = document.createElement('div');
    notification.className = `alert ${alertClass} alert-dismissible fade show position-fixed`;
    notification.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
    notification.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    document.body.appendChild(notification);
    
    setTimeout(() => {
        if (notification.parentNode) {
            notification.remove();
        }
    }, 3000);
}
</script>

<style>
.dashboard-main-body {
    overflow: hidden;
}

.table th {
    border-top: none;
    font-weight: 600;
    font-size: 0.875rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.table td {
    vertical-align: middle;
    padding: 1rem 0.75rem;
}

.btn-group .btn {
    border-radius: 6px !important;
    margin: 0 2px;
}

/* Smaller badge styles */
.badge {
    font-size: 0.65rem;
    padding: 0.2em 0.4em;
    font-weight: 500;
}

.small-badge {
    font-size: 0.6rem;
    padding: 0.15em 0.35em;
    font-weight: 600;
}

/* Make filter badges even smaller */
.btn-sm .small-badge {
    font-size: 0.55rem;
    padding: 0.1em 0.3em;
    margin-left: 0.25rem;
}

/* Table badges */
.table .badge {
    font-size: 0.7rem;
    padding: 0.25em 0.45em;
}
</style>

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