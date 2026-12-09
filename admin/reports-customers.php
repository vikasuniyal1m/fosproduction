<?php
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php';

// Customer Analytics Data
$customer_segments = $conn->query("
    SELECT 
        COUNT(*) as total_customers,
        COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as new_customers,
        COUNT(CASE WHEN id IN (SELECT DISTINCT user_id FROM orders WHERE status = 'delivered') THEN 1 END) as purchasing_customers,
        COUNT(CASE WHEN id IN (SELECT DISTINCT user_id FROM orders WHERE status = 'pending') THEN 1 END) as cart_abandoners
    FROM users
")->fetch_assoc();

// Loyal Customers (more than 2 orders)
$loyal_customers = $conn->query("
    SELECT 
        u.id,
        u.name,
        u.email,
        u.created_at,
        COUNT(o.id) as total_orders,
        SUM(o.total_amount) as total_spent,
        MAX(o.order_date) as last_order_date
    FROM users u
    JOIN orders o ON u.id = o.user_id
    WHERE o.status = 'delivered'
    GROUP BY u.id
    HAVING total_orders >= 2
    ORDER BY total_spent DESC
    LIMIT 20
");

// Cart Abandoners
$cart_abandoners = $conn->query("
    SELECT 
        u.id,
        u.name,
        u.email,
        o.id as order_id,
        o.total_amount,
        o.order_date,
        TIMESTAMPDIFF(HOUR, o.order_date, NOW()) as hours_pending
    FROM users u
    JOIN orders o ON u.id = o.user_id
    WHERE o.status = 'pending' 
    AND o.payment_status = 'pending'
    AND o.order_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ORDER BY o.order_date DESC
    LIMIT 20
");

// Customer Lifetime Value
$customer_lifetime = $conn->query("
    SELECT 
        u.id,
        u.name,
        u.email,
        u.created_at,
        COUNT(o.id) as order_count,
        SUM(o.total_amount) as lifetime_value,
        AVG(o.total_amount) as avg_order_value
    FROM users u
    LEFT JOIN orders o ON u.id = o.user_id AND o.status = 'delivered'
    GROUP BY u.id
    HAVING lifetime_value > 0
    ORDER BY lifetime_value DESC
    LIMIT 15
");
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h4 class="fw-bold mb-0 text-primary">Customer Analytics</h4>
        <div class="d-flex gap-2">
            <a href="reports-analytics.php" class="btn btn-outline-secondary btn-sm">
                <iconify-icon icon="mdi:arrow-left" class="me-1"></iconify-icon>
                Back to Analytics
            </a>
        </div>
    </div>

    <!-- Customer Segments -->
    <div class="row mb-24">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-primary"><?= $customer_segments['total_customers'] ?></div>
                    <div class="stat-label text-muted">Total Customers</div>
                    <iconify-icon icon="mdi:account-group" class="text-primary opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-success"><?= $customer_segments['new_customers'] ?></div>
                    <div class="stat-label text-muted">New (30 days)</div>
                    <iconify-icon icon="mdi:account-plus" class="text-success opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-info"><?= $customer_segments['purchasing_customers'] ?></div>
                    <div class="stat-label text-muted">Purchasing Customers</div>
                    <iconify-icon icon="mdi:account-check" class="text-info opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-warning"><?= $customer_segments['cart_abandoners'] ?></div>
                    <div class="stat-label text-muted">Cart Abandoners</div>
                    <iconify-icon icon="mdi:cart-remove" class="text-warning opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
    </div>

    <div class="row gy-4">
        <!-- Loyal Customers -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Loyal Customers</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Customer</th>
                                    <th>Orders</th>
                                    <th class="text-end pe-4">Total Spent</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($customer = $loyal_customers->fetch_assoc()): ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="fw-medium"><?= htmlspecialchars($customer['name']) ?></div>
                                        <small class="text-muted"><?= $customer['email'] ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-primary"><?= $customer['total_orders'] ?> orders</span>
                                    </td>
                                    <td class="text-end pe-4 fw-semibold">$<?= number_format($customer['total_spent'], 2) ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Cart Abandoners -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Recent Cart Abandoners</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Customer</th>
                                    <th>Order Value</th>
                                    <th class="text-end pe-4">Time Pending</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($abandoner = $cart_abandoners->fetch_assoc()): ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="fw-medium"><?= htmlspecialchars($abandoner['name']) ?></div>
                                        <small class="text-muted">Order #<?= $abandoner['order_id'] ?></small>
                                    </td>
                                    <td class="fw-semibold">$<?= number_format($abandoner['total_amount'], 2) ?></td>
                                    <td class="text-end pe-4">
                                        <span class="badge bg-<?= $abandoner['hours_pending'] > 24 ? 'danger' : 'warning' ?>">
                                            <?= $abandoner['hours_pending'] ?> hours
                                        </span>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Customer Lifetime Value -->
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Customer Lifetime Value</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Customer</th>
                                    <th>Member Since</th>
                                    <th class="text-center">Total Orders</th>
                                    <th class="text-center">Avg Order Value</th>
                                    <th class="text-end pe-4">Lifetime Value</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($customer = $customer_lifetime->fetch_assoc()): ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="fw-medium"><?= htmlspecialchars($customer['name']) ?></div>
                                        <small class="text-muted"><?= $customer['email'] ?></small>
                                    </td>
                                    <td><?= date('M j, Y', strtotime($customer['created_at'])) ?></td>
                                    <td class="text-center">
                                        <span class="badge bg-primary"><?= $customer['order_count'] ?></span>
                                    </td>
                                    <td class="text-center">$<?= number_format($customer['avg_order_value'], 2) ?></td>
                                    <td class="text-end pe-4 fw-bold text-success">$<?= number_format($customer['lifetime_value'], 2) ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include './partials/layouts/layoutBottom.php'; ?>