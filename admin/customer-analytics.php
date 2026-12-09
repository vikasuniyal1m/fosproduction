<?php 
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php'; 

// Get analytics data
$total_customers = $conn->query("SELECT COUNT(*) FROM users")->fetch_row()[0];
$active_customers = $conn->query("SELECT COUNT(*) FROM users WHERE status='active'")->fetch_row()[0];
$blocked_customers = $conn->query("SELECT COUNT(*) FROM users WHERE status='blocked'")->fetch_row()[0];
$customers_with_orders = $conn->query("SELECT COUNT(DISTINCT user_id) FROM orders")->fetch_row()[0];

// Cart Abandoners - Customers who added items to cart but didn't complete purchase
$cart_abandoners = $conn->query("
    SELECT COUNT(DISTINCT user_id) as abandoners_count
    FROM orders 
    WHERE status = 'pending' 
    AND payment_status = 'pending'
    AND order_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
")->fetch_assoc()['abandoners_count'];

// Customer growth data (last 6 months)
$growth_data = [];
$result = $conn->query("
    SELECT DATE_FORMAT(created_at,'%Y-%m') as month, 
           COUNT(*) as customers 
    FROM users 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at,'%Y-%m')
    ORDER BY month ASC
");
while($row = $result->fetch_assoc()) {
    $growth_data[date('M Y', strtotime($row['month'] . '-01'))] = (int)$row['customers'];
}

// Top customers by spending
$top_customers = [];
$result = $conn->query("
    SELECT u.name, u.email, SUM(o.total_amount) as total_spent, COUNT(o.id) as order_count
    FROM users u
    JOIN orders o ON u.id = o.user_id
    WHERE o.status = 'delivered'
    GROUP BY u.id
    ORDER BY total_spent DESC
    LIMIT 10
");
while($row = $result->fetch_assoc()) {
    $top_customers[] = $row;
}

// Enhanced Customer status distribution with more metrics
$status_distribution = [];
$result = $conn->query("SELECT status, COUNT(*) as count FROM users GROUP BY status");
while($row = $result->fetch_assoc()) {
    $status_distribution[$row['status']] = $row['count'];
}

// Get customer engagement metrics
$new_customers_30d = $conn->query("
    SELECT COUNT(*) as count 
    FROM users 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
")->fetch_assoc()['count'];

$active_customers_30d = $conn->query("
    SELECT COUNT(DISTINCT o.user_id) as count 
    FROM orders o 
    WHERE o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    AND o.status = 'delivered'
")->fetch_assoc()['count'];

$repeat_customers = $conn->query("
    SELECT COUNT(*) as count 
    FROM (
        SELECT user_id 
        FROM orders 
        WHERE status = 'delivered'
        GROUP BY user_id 
        HAVING COUNT(*) > 1
    ) as repeat_customers
")->fetch_assoc()['count'];

// Cart Abandoners detailed data
$cart_abandoners_list = [];
$result = $conn->query("
    SELECT 
        u.id,
        u.name,
        u.email,
        o.order_number,
        o.total_amount,
        o.order_date,
        COUNT(oi.id) as cart_items_count
    FROM users u
    JOIN orders o ON u.id = o.user_id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    WHERE o.status = 'pending' 
    AND o.payment_status = 'pending'
    AND o.order_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY u.id, o.id
    ORDER BY o.order_date DESC
    LIMIT 20
");
while($row = $result->fetch_assoc()) {
    $cart_abandoners_list[] = $row;
}

// Cart abandonment rate calculation
$total_carts = $conn->query("
    SELECT 
        (SELECT COUNT(*) FROM orders WHERE status = 'pending' AND payment_status = 'pending') as pending_carts,
        (SELECT COUNT(*) FROM orders WHERE status = 'delivered') as completed_orders
")->fetch_assoc();

$total_cart_sessions = $total_carts['pending_carts'] + $total_carts['completed_orders'];
$abandonment_rate = $total_cart_sessions > 0 ? ($total_carts['pending_carts'] / $total_cart_sessions) * 100 : 0;
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h6 class="fw-semibold mb-0">Customer Analytics</h6>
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
            <li class="fw-medium">Analytics</li>
        </ul>
    </div>

    <!-- Quick Stats - 3 per row -->
    <div class="row mb-24">
        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border h-100 stats-card">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-primary display-6 fw-bold"><?= $total_customers ?></div>
                    <div class="stat-label text-muted mb-3">Total Customers</div>
                    <iconify-icon icon="fluent:people-24-regular" class="text-primary opacity-50" style="font-size: 3rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border h-100 stats-card">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-success display-6 fw-bold"><?= $active_customers ?></div>
                    <div class="stat-label text-muted mb-3">Active Customers</div>
                    <iconify-icon icon="fluent:person-checkmark-24-regular" class="text-success opacity-50" style="font-size: 3rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border h-100 stats-card">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-warning display-6 fw-bold"><?= $blocked_customers ?></div>
                    <div class="stat-label text-muted mb-3">Blocked Customers</div>
                    <iconify-icon icon="fluent:person-lock-24-regular" class="text-warning opacity-50" style="font-size: 3rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border h-100 stats-card">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-info display-6 fw-bold"><?= $customers_with_orders ?></div>
                    <div class="stat-label text-muted mb-3">Customers with Orders</div>
                    <iconify-icon icon="fluent:cart-24-regular" class="text-info opacity-50" style="font-size: 3rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border h-100 stats-card">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-danger display-6 fw-bold"><?= $cart_abandoners ?></div>
                    <div class="stat-label text-muted mb-3">Cart Abandoners</div>
                    <iconify-icon icon="fluent:cart-24-regular" class="text-danger opacity-50" style="font-size: 3rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border h-100 stats-card">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-orange display-6 fw-bold"><?= number_format($abandonment_rate, 1) ?>%</div>
                    <div class="stat-label text-muted mb-3">Abandonment Rate</div>
                    <iconify-icon icon="fluent:warning-24-regular" class="text-orange opacity-50" style="font-size: 3rem;"></iconify-icon>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="row gy-4 mb-24">
        <div class="col-xl-8">
            <div class="card h-100">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Customer Growth (Last 6 Months)</h6>
                </div>
                <div class="card-body pt-0">
                    <div id="customerGrowthChart" style="height:300px"></div>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card h-100">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Customer Status & Engagement</h6>
                </div>
                <div class="card-body pt-0">
                    <div id="statusDistributionChart" style="height:300px"></div>
                    
                    <!-- Additional Engagement Metrics -->
                    <div class="row mt-4 g-3">
                        <div class="col-12">
                            <div class="card bg-light border-0">
                                <div class="py-3">
                                    <div class="row text-center">
                                        <div class="col-4">
                                            <div class="fw-bold text-primary fs-5"><?= $new_customers_30d ?></div>
                                            <div class="text-muted small">New (30d)</div>
                                        </div>
                                        <div class="col-4">
                                            <div class="fw-bold text-success fs-5"><?= $active_customers_30d ?></div>
                                            <div class="text-muted small">Active (30d)</div>
                                        </div>
                                        <div class="col-4">
                                            <div class="fw-bold text-info fs-5"><?= $repeat_customers ?></div>
                                            <div class="text-muted small">Repeat Buyers</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Cart Abandoners Section -->
    <div class="row mb-24">
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-transparent border-bottom-0 py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-semibold mb-0 text-danger">Recent Cart Abandoners (Last 30 Days)</h6>
                    <span class="badge bg-danger"><?= $cart_abandoners ?> customers</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-3">Customer</th>
                                    <th>Email</th>
                                    <th class="text-center">Order Number</th>
                                    <th class="text-center">Cart Value</th>
                                    <th class="text-center">Items in Cart</th>
                                    <th class="text-center">Abandoned Date</th>
                                    <th class="text-center">Days Ago</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(!empty($cart_abandoners_list)): ?>
                                    <?php foreach($cart_abandoners_list as $abandoner): ?>
                                        <tr>
                                            <td class="ps-3">
                                                <div class="fw-semibold"><?= htmlspecialchars($abandoner['name']) ?></div>
                                            </td>
                                            <td>
                                                <div class="text-muted"><?= htmlspecialchars($abandoner['email']) ?></div>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-secondary"><?= $abandoner['order_number'] ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="fw-bold text-danger">$<?= number_format($abandoner['total_amount'], 2) ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-warning"><?= $abandoner['cart_items_count'] ?> items</span>
                                            </td>
                                            <td class="text-center">
                                                <span class="text-muted"><?= date('M j, Y', strtotime($abandoner['order_date'])) ?></span>
                                            </td>
                                            <td class="text-center">
                                                <?php 
                                                    $days_ago = floor((time() - strtotime($abandoner['order_date'])) / (60 * 60 * 24));
                                                    $badge_class = $days_ago <= 1 ? 'bg-danger' : ($days_ago <= 3 ? 'bg-warning' : 'bg-secondary');
                                                ?>
                                                <span class="badge <?= $badge_class ?>"><?= $days_ago ?> days</span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">
                                            <iconify-icon icon="mdi:cart-off" style="font-size: 3rem;"></iconify-icon>
                                            <div class="mt-2">No cart abandonment in the last 30 days</div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Top Customers -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Top Customers by Spending</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-3">Rank</th>
                                    <th>Customer</th>
                                    <th>Email</th>
                                    <th class="text-center">Orders</th>
                                    <th class="text-center">Total Spent</th>
                                    <th class="text-center">Avg. Order Value</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(!empty($top_customers)): ?>
                                    <?php foreach($top_customers as $index => $customer): ?>
                                        <tr>
                                            <td class="ps-3">
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="fw-bold text-primary">#<?= $index + 1 ?></span>
                                                    <?php if($index < 3): ?>
                                                        <iconify-icon icon="mdi:crown" class="text-warning"></iconify-icon>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="fw-semibold"><?= htmlspecialchars($customer['name']) ?></div>
                                            </td>
                                            <td>
                                                <div class="text-muted"><?= htmlspecialchars($customer['email']) ?></div>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-primary"><?= $customer['order_count'] ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="fw-bold text-success">$<?= number_format($customer['total_spent'], 2) ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="text-info">$<?= number_format($customer['total_spent'] / $customer['order_count'], 2) ?></span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">No customer data available</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Customer Growth Chart
    var growthData = <?= json_encode(array_values($growth_data)) ?>;
    var growthLabels = <?= json_encode(array_keys($growth_data)) ?>;
    
    var growthOptions = {
        chart: { 
            type: 'line', 
            height: 300,
            toolbar: { show: true }
        },
        series: [{ 
            name: 'New Customers', 
            data: growthData
        }],
        xaxis: { 
            categories: growthLabels
        },
        colors: ['#667eea'],
        stroke: { curve: 'smooth', width: 3 },
        markers: { size: 5 },
        grid: {
            borderColor: '#f1f1f1',
            strokeDashArray: 3
        }
    };
    
    var growthChart = new ApexCharts(document.querySelector("#customerGrowthChart"), growthOptions);
    growthChart.render();

    // Enhanced Status Distribution Chart
    var statusData = <?= json_encode(array_values($status_distribution)) ?>;
    var statusLabels = <?= json_encode(array_map('ucfirst', array_keys($status_distribution))) ?>;
    var totalCustomers = <?= $total_customers ?>;
    
    var statusOptions = {
        chart: { 
            type: 'donut', 
            height: 250,
            animations: { enabled: true }
        },
        series: statusData,
        labels: statusLabels,
        colors: ['#198754', '#dc3545', '#6c757d'],
        plotOptions: {
            pie: {
                donut: {
                    size: '70%',
                    labels: {
                        show: true,
                        name: { 
                            show: true,
                            fontSize: '13px',
                            fontWeight: 600,
                            color: '#6c757d'
                        },
                        value: { 
                            show: true,
                            fontSize: '20px',
                            fontWeight: 'bold',
                            color: '#495057',
                            formatter: function(val) {
                                return val;
                            }
                        },
                        total: {
                            show: true,
                            label: 'Total Customers',
                            fontSize: '13px',
                            fontWeight: 600,
                            color: '#6c757d',
                            formatter: function(w) {
                                return w.globals.seriesTotals.reduce((a, b) => a + b, 0);
                            }
                        }
                    }
                }
            }
        },
        dataLabels: {
            enabled: true,
            formatter: function(val, opts) {
                return opts.w.config.series[opts.seriesIndex] + ' (' + val.toFixed(1) + '%)';
            },
            style: {
                fontSize: '11px',
                fontWeight: '600',
                colors: ['#fff']
            },
            dropShadow: {
                enabled: true,
                top: 1,
                left: 1,
                blur: 1,
                opacity: 0.8
            }
        },
        legend: {
            position: 'bottom',
            horizontalAlign: 'center',
            fontSize: '12px',
            fontWeight: 500,
            markers: {
                width: 12,
                height: 12,
                radius: 6
            },
            itemMargin: {
                horizontal: 10,
                vertical: 5
            }
        },
        tooltip: {
            y: {
                formatter: function(val, opts) {
                    var percentage = ((val / totalCustomers) * 100).toFixed(1);
                    return val + ' customers (' + percentage + '%)';
                }
            }
        },
        responsive: [{
            breakpoint: 480,
            options: {
                chart: {
                    height: 300
                },
                legend: {
                    position: 'bottom'
                }
            }
        }]
    };
    
    var statusChart = new ApexCharts(document.querySelector("#statusDistributionChart"), statusOptions);
    statusChart.render();
});
</script>

<style>
.text-orange {
    color: #fd7e14 !important;
}

.stats-card {
    transition: transform 0.2s ease-in-out;
    border: 1px solid #e9ecef;
}

.stats-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.stat-number {
    font-size: 2.5rem;
    font-weight: 700;
    line-height: 1.2;
    margin-bottom: 0.5rem;
}

.stat-label {
    font-size: 1rem;
    font-weight: 500;
    color: #6c757d;
}

.display-6 {
    font-size: 2.5rem;
}

/* Enhanced chart styling */
.apexcharts-legend-series {
    margin: 4px 8px !important;
}

.apexcharts-datalabel {
    font-weight: 600 !important;
}

/* Engagement metrics styling */
.bg-light {
    background-color: #f8f9fa !important;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .stat-number {
        font-size: 2rem;
    }
    
    .stat-label {
        font-size: 0.9rem;
    }
    
    .display-6 {
        font-size: 2rem;
    }
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>