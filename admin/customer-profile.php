<?php 
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php'; 

// Get customer ID from URL
$customer_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($customer_id <= 0) {
    header("Location: customers-list.php");
    exit;
}

// Get customer basic info
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $customer_id);
$stmt->execute();
$customer = $stmt->get_result()->fetch_assoc();

if (!$customer) {
    header("Location: customers-list.php");
    exit;
}

// Get order statistics
$order_stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_orders,
        SUM(total_amount) as total_spent,
        AVG(total_amount) as avg_order_value,
        MIN(order_date) as first_order,
        MAX(order_date) as last_order
    FROM orders 
    WHERE user_id = ?
");
$order_stmt->bind_param("i", $customer_id);
$order_stmt->execute();
$order_stats = $order_stmt->get_result()->fetch_assoc();

// Get recent orders
$recent_orders_stmt = $conn->prepare("
    SELECT o.*, COUNT(oi.id) as item_count
    FROM orders o
    LEFT JOIN order_items oi ON o.id = oi.order_id
    WHERE o.user_id = ? 
    GROUP BY o.id
    ORDER BY o.order_date DESC 
    LIMIT 10
");
$recent_orders_stmt->bind_param("i", $customer_id);
$recent_orders_stmt->execute();
$recent_orders = $recent_orders_stmt->get_result();

// Get favorite categories
$categories_stmt = $conn->prepare("
    SELECT c.name, COUNT(oi.id) as purchase_count
    FROM order_items oi
    JOIN orders o ON oi.order_id = o.id
    JOIN products p ON oi.product_id = p.id
    JOIN categories c ON p.category_id = c.id
    WHERE o.user_id = ?
    GROUP BY c.id
    ORDER BY purchase_count DESC
    LIMIT 5
");
$categories_stmt->bind_param("i", $customer_id);
$categories_stmt->execute();
$favorite_categories = $categories_stmt->get_result();

$avatar_text = strtoupper(substr($customer['name'], 0, 1));
$status_class = 'status-' . $customer['status'];
$status_text = ucfirst($customer['status']);
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h6 class="fw-semibold mb-0">Customer Profile</h6>
        <ul class="d-flex align-items-center gap-2">
            <li class="fw-medium">
                <a href="index.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    <iconify-icon icon="solar:home-smile-angle-outline" class="icon text-lg"></iconify-icon>
                    Dashboard
                </a>
            </li>
            <li>-</li>
            <li class="fw-medium">
                <a href="customers-list.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    Customers
                </a>
            </li>
            <li>-</li>
            <li class="fw-medium"><?= htmlspecialchars($customer['name']) ?></li>
        </ul>
    </div>

    <div class="row">
        <!-- Customer Information -->
        <div class="col-xl-4 col-lg-5">
            <div class="card mb-4">
                <div class="card-header">
                    <h6 class="mb-0">Customer Information</h6>
                </div>
                <div class="card-body">
                    <div class="text-center mb-4">
                        <div class="customer-avatar mx-auto mb-3" style="width: 80px; height: 80px; font-size: 32px;">
                            <?= $avatar_text ?>
                        </div>
                        <h4><?= htmlspecialchars($customer['name']) ?></h4>
                        <span class="status-badge <?= $status_class ?>"><?= $status_text ?></span>
                    </div>
                    
                    <div class="customer-info">
                        <div class="info-item mb-3">
                            <div class="fw-semibold text-muted mb-1">Email</div>
                            <div class="text-dark"><?= htmlspecialchars($customer['email']) ?></div>
                        </div>
                        
                        <div class="info-item mb-3">
                            <div class="fw-semibold text-muted mb-1">Phone</div>
                            <div class="text-dark"><?= $customer['phone'] ? htmlspecialchars($customer['phone']) : 'Not provided' ?></div>
                        </div>
                        
                        <div class="info-item mb-3">
                            <div class="fw-semibold text-muted mb-1">Member Since</div>
                            <div class="text-dark"><?= date('F j, Y', strtotime($customer['created_at'])) ?></div>
                        </div>
                        
                        <div class="info-item mb-3">
                            <div class="fw-semibold text-muted mb-1">Customer ID</div>
                            <div class="text-dark">#<?= $customer['id'] ?></div>
                        </div>
                    </div>
                    
                    <div class="mt-4">
                        <?php if ($customer['status'] === 'active'): ?>
                            <button class="btn btn-action btn-deactivate w-100" onclick="deactivateCustomer(<?= $customer['id'] ?>, '<?= htmlspecialchars($customer['name']) ?>')">
                                <iconify-icon icon="mdi:account-cancel" class="btn-icon"></iconify-icon>
                                Deactivate Customer
                            </button>
                        <?php elseif ($customer['status'] === 'inactive'): ?>
                            <button class="btn btn-action btn-activate w-100" onclick="activateCustomer(<?= $customer['id'] ?>, '<?= htmlspecialchars($customer['name']) ?>')">
                                <iconify-icon icon="mdi:account-check" class="btn-icon"></iconify-icon>
                                Activate Customer
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Favorite Categories -->
            <div class="card">
                <div class="card-header">
                    <h6 class="mb-0">Favorite Categories</h6>
                </div>
                <div class="card-body">
                    <?php if ($favorite_categories->num_rows > 0): ?>
                        <div class="list-group list-group-flush">
                            <?php while($category = $favorite_categories->fetch_assoc()): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center border-0 px-0 py-2">
                                    <span class="text-muted"><?= htmlspecialchars($category['name']) ?></span>
                                    <span class="badge bg-primary rounded-pill"><?= $category['purchase_count'] ?> purchases</span>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center mb-0">No category data available</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Order Statistics and History -->
        <div class="col-xl-8 col-lg-7">
            <!-- Order Statistics -->
            <div class="row mb-4">
                <div class="col-md-3 col-6 mb-3">
                    <div class="card text-center h-100">
                        <div class="card-body">
                            <div class="stat-number text-primary"><?= $order_stats['total_orders'] ?? 0 ?></div>
                            <div class="stat-label text-muted">Total Orders</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6 mb-3">
                    <div class="card text-center h-100">
                        <div class="card-body">
                            <div class="stat-number text-success">$<?= number_format($order_stats['total_spent'] ?? 0, 2) ?></div>
                            <div class="stat-label text-muted">Total Spent</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6 mb-3">
                    <div class="card text-center h-100">
                        <div class="card-body">
                            <div class="stat-number text-info">$<?= number_format($order_stats['avg_order_value'] ?? 0, 2) ?></div>
                            <div class="stat-label text-muted">Avg. Order</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-6 mb-3">
                    <div class="card text-center h-100">
                        <div class="card-body">
                            <div class="stat-number text-warning"><?= $order_stats['first_order'] ? date('M Y', strtotime($order_stats['first_order'])) : 'N/A' ?></div>
                            <div class="stat-label text-muted">First Order</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Orders -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">Recent Orders</h6>
                    <span class="badge bg-primary"><?= $recent_orders->num_rows ?> orders</span>
                </div>
                <div class="card-body p-0">
                    <?php if ($recent_orders->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Order #</th>
                                        <th>Date</th>
                                        <th>Items</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($order = $recent_orders->fetch_assoc()): 
                                        $status_class = $order['status'] == 'delivered' ? 'success' : 
                                                      ($order['status'] == 'pending' ? 'warning' : 
                                                      ($order['status'] == 'cancelled' ? 'danger' : 'info'));
                                    ?>
                                        <tr>
                                            <td>
                                                <strong>#<?= $order['order_number'] ?></strong>
                                            </td>
                                            <td><?= date('M j, Y', strtotime($order['order_date'])) ?></td>
                                            <td><?= $order['item_count'] ?> items</td>
                                            <td class="fw-bold text-success">$<?= number_format($order['total_amount'], 2) ?></td>
                                            <td>
                                                <span class="badge bg-<?= $status_class ?>">
                                                    <?= ucfirst($order['status']) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <iconify-icon icon="mdi:package-variant-closed" class="text-muted" style="font-size: 3rem;"></iconify-icon>
                            <p class="text-muted mt-2 mb-0">No orders found</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.object-fit-cover {
    object-fit: cover;
}
.customer-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    font-size: 16px;
}
.status-badge {
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 500;
}
.status-active { background-color: #d1e7dd; color: #0f5132; }
.status-inactive { background-color: #f8d7da; color: #721c24; }

/* Improved Button Styles */
.btn-action {
    padding: 12px 20px;
    border: none;
    border-radius: 8px;
    font-weight: 600;
    font-size: 14px;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    position: relative;
    overflow: hidden;
}

.btn-action::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
    transition: left 0.5s ease;
}

.btn-action:hover::before {
    left: 100%;
}

.btn-action:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(0,0,0,0.2);
}

.btn-activate {
    background: linear-gradient(135deg, #198754 0%, #20c997 100%);
    color: white;
}

.btn-activate:hover {
    background: linear-gradient(135deg, #157347 0%, #1ba87e 100%);
    color: white;
}

.btn-deactivate {
    background: linear-gradient(135deg, #dc3545 0%, #e35d6a 100%);
    color: white;
}

.btn-deactivate:hover {
    background: linear-gradient(135deg, #bb2d3b 0%, #d04a57 100%);
    color: white;
}

.btn-icon {
    font-size: 18px;
    transition: transform 0.3s ease;
}

.btn-action:hover .btn-icon {
    transform: scale(1.1);
}

.customer-name-link {
    color: #333;
    text-decoration: none;
    transition: color 0.2s ease;
    cursor: pointer;
}
.customer-name-link:hover {
    color: #667eea;
}

/* Card improvements */
.card {
    border: 1px solid #e9ecef;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
}

.card:hover {
    box-shadow: 0 4px 15px rgba(0,0,0,0.12);
    transform: translateY(-2px);
}

.card-header {
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    border-bottom: 1px solid #dee2e6;
    padding: 1rem 1.25rem;
}

.stat-number {
    font-size: 1.75rem;
    font-weight: 700;
    margin-bottom: 0.25rem;
}

.stat-label {
    font-size: 0.875rem;
    color: #6c757d;
}

.info-item {
    padding: 0.5rem 0;
    border-bottom: 1px solid #f8f9fa;
}

.info-item:last-child {
    border-bottom: none;
}
.stat-number {
    font-size: 1.3rem;
    font-weight: 700;
    margin-bottom: 0.25rem;
}
</style>

<script>
function activateCustomer(id, name) {
    if(confirm(`Are you sure you want to activate ${name}?`)){
        $.post("customers-action.php", {id: id, action: 'activate'}, function(res){
            if(res.success) {
                showNotification(res.message, 'success');
                setTimeout(() => location.reload(), 1000);
            } else {
                showNotification(res.message, 'danger');
            }
        }, "json");
    }
}

function deactivateCustomer(id, name) {
    if(confirm(`Are you sure you want to deactivate ${name}? This will prevent them from making purchases.`)){
        $.post("customers-action.php", {id: id, action: 'deactivate'}, function(res){
            if(res.success) {
                showNotification(res.message, 'success');
                setTimeout(() => location.reload(), 1000);
            } else {
                showNotification(res.message, 'danger');
            }
        }, "json");
    }
}

function showNotification(message, type) {
    const notification = document.createElement('div');
    notification.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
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

<?php include './partials/layouts/layoutBottom.php'; ?>