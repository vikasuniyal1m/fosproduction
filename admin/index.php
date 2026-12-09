<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Include admin authentication
include './includes/admin-auth.php';

include './includes/db.php';
include './partials/layouts/layoutTop.php';

// -----------------------------
// 1. Quick Stats
// -----------------------------
$quickStats = [];
$quickStats['total_products'] = $conn->query("SELECT COUNT(*) FROM products")->fetch_row()[0];
$quickStats['total_orders'] = $conn->query("SELECT COUNT(*) FROM orders")->fetch_row()[0];
$quickStats['total_customers'] = $conn->query("SELECT COUNT(*) FROM users")->fetch_row()[0];
$quickStats['total_revenue'] = $conn->query("SELECT SUM(total_amount) FROM orders WHERE status='delivered'")->fetch_row()[0] ?? 0;
$quickStats['pending_orders'] = $conn->query("SELECT COUNT(*) FROM orders WHERE status='pending'")->fetch_row()[0];
$quickStats['low_stock'] = $conn->query("SELECT COUNT(*) FROM products WHERE stock_quantity < 10")->fetch_row()[0];

// -----------------------------
// 2. Order Status Distribution
// -----------------------------
$orderStatus = [];
$result = $conn->query("
    SELECT status, COUNT(*) as count 
    FROM orders 
    GROUP BY status
");
while($row = $result->fetch_assoc()) {
    $orderStatus[$row['status']] = $row['count'];
}

// -----------------------------
// 3. Top Selling Products
// -----------------------------
$topProducts = [];
$result = $conn->query("
    SELECT p.name, SUM(oi.quantity) as total_sold
    FROM products p
    JOIN order_items oi ON p.id = oi.product_id
    GROUP BY p.id
    ORDER BY total_sold DESC
    LIMIT 5
");
while($row = $result->fetch_assoc()) {
    $topProducts[$row['name']] = $row['total_sold'];
}

// -----------------------------
// 4. Revenue by Category
// -----------------------------
$revenueByCategory = [];
$result = $conn->query("
    SELECT c.name, SUM(oi.quantity * oi.price) as revenue
    FROM categories c
    JOIN products p ON c.id = p.category_id
    JOIN order_items oi ON p.id = oi.product_id
    JOIN orders o ON oi.order_id = o.id
    WHERE o.status = 'delivered'
    GROUP BY c.id
");
while($row = $result->fetch_assoc()) {
    $revenueByCategory[$row['name']] = $row['revenue'];
}

// -----------------------------
// 5. Sales Growth for Chart (last 6 months)
// -----------------------------
$salesGrowth = [];
$result = $conn->query("
    SELECT DATE_FORMAT(order_date,'%Y-%m') as month, 
           SUM(total_amount) as revenue 
    FROM orders 
    WHERE order_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    AND status = 'delivered'
    GROUP BY DATE_FORMAT(order_date,'%Y-%m')
    ORDER BY month ASC
");
while($row = $result->fetch_assoc()) {
    $salesGrowth[date('M Y', strtotime($row['month'] . '-01'))] = (float)$row['revenue'];
}

// If no data, create sample data for demo
if(empty($salesGrowth)) {
    $salesGrowth = [
        'Jan 2024' => 1500,
        'Feb 2024' => 2800,
        'Mar 2024' => 4200,
        'Apr 2024' => 3500,
        'May 2024' => 5000,
        'Jun 2024' => 6500
    ];
}

// -----------------------------
// 6. Recent Orders
// -----------------------------
$recentOrders = $conn->query("
    SELECT o.id, u.name as customer_name, o.total_amount, o.status, o.order_date
    FROM orders o
    JOIN users u ON o.user_id = u.id
    ORDER BY o.order_date DESC
    LIMIT 5
");

// -----------------------------
// 7. Low Stock Products
// -----------------------------
$lowStockProducts = [];
$result = $conn->query("
    SELECT name, stock_quantity
    FROM products
    WHERE stock_quantity < 10
    ORDER BY stock_quantity ASC
    LIMIT 5
");
while($row = $result->fetch_assoc()) {
    $lowStockProducts[$row['name']] = $row['stock_quantity'];
}

// -----------------------------
// 8. Customer Growth for Chart (last 6 months)
// -----------------------------
$customerGrowth = [];
$result = $conn->query("
    SELECT DATE_FORMAT(created_at,'%Y-%m') as month, 
           COUNT(*) as customers 
    FROM users 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at,'%Y-%m')
    ORDER BY month ASC
");
while($row = $result->fetch_assoc()) {
    $customerGrowth[date('M Y', strtotime($row['month'] . '-01'))] = (int)$row['customers'];
}

// If no data, create sample data for demo
if(empty($customerGrowth)) {
    $customerGrowth = [
        'Jan 2024' => 15,
        'Feb 2024' => 28,
        'Mar 2024' => 42,
        'Apr 2024' => 35,
        'May 2024' => 50,
        'Jun 2024' => 65
    ];
}
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h4 class="fw-bold mb-0 text-primary">E-Commerce Dashboard</h4>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-primary btn-sm" onclick="refreshDashboard()">
                <iconify-icon icon="mdi:refresh" class="me-1"></iconify-icon>
                Refresh
            </button>
            <div class="dropdown">
                <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                    <iconify-icon icon="mdi:filter" class="me-1"></iconify-icon>
                    Filter
                </button>
                <ul class="dropdown-menu">
                    <li><a class="dropdown-item" href="#" onclick="filterData('7days')">Last 7 Days</a></li>
                    <li><a class="dropdown-item" href="#" onclick="filterData('30days')">Last 30 Days</a></li>
                    <li><a class="dropdown-item" href="#" onclick="filterData('6months')">Last 6 Months</a></li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Overview Stats -->
    <div class="row mb-24">
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Store Overview</h6>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-6 col-md-4 col-lg-2 mb-3">
                            <div class="p-3 rounded bg-light">
                                <h4 class="text-primary mb-1">$<?= number_format($quickStats['total_revenue'], 2) ?></h4>
                                <small class="text-muted">Total Revenue</small>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2 mb-3">
                            <div class="p-3 rounded bg-light">
                                <h4 class="text-success mb-1"><?= $quickStats['total_orders'] ?></h4>
                                <small class="text-muted">Total Orders</small>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2 mb-3">
                            <div class="p-3 rounded bg-light">
                                <h4 class="text-info mb-1"><?= $quickStats['total_customers'] ?></h4>
                                <small class="text-muted">Total Customers</small>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2 mb-3">
                            <div class="p-3 rounded bg-light">
                                <h4 class="text-warning mb-1"><?= $quickStats['total_products'] ?></h4>
                                <small class="text-muted">Total Products</small>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2 mb-3">
                            <div class="p-3 rounded bg-light">
                                <h4 class="text-danger mb-1"><?= $quickStats['pending_orders'] ?></h4>
                                <small class="text-muted">Pending Orders</small>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2 mb-3">
                            <div class="p-3 rounded bg-light">
                                <h4 class="text-secondary mb-1"><?= $quickStats['low_stock'] ?></h4>
                                <small class="text-muted">Low Stock Items</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Three Column Cards -->
    <div class="row row-cols-1 row-cols-lg-2 row-cols-xxl-3 gy-4 mb-24">
        <!-- Top Selling Products -->
        <div class="col">
            <div class="card border h-100">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0 d-flex align-items-center">
                        <iconify-icon icon="mdi:trending-up" class="text-primary me-2"></iconify-icon>
                        Top Selling Products
                    </h6>
                </div>
                <div class="card-body p-3">
                    <ul class="list-group list-group-flush">
                        <?php foreach($topProducts as $product => $sold): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center border-0 px-0 py-2">
                            <span class="text-muted d-flex align-items-center">
                                <iconify-icon icon="mdi:circle-small" class="text-primary me-2"></iconify-icon>
                                <?= htmlspecialchars($product) ?>
                            </span>
                            <span class="badge bg-light text-primary border rounded-pill"><?= $sold ?> sold</span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Order Status Distribution -->
        <div class="col">
            <div class="card border h-100">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0 d-flex align-items-center">
                        <iconify-icon icon="mdi:chart-pie" class="text-success me-2"></iconify-icon>
                        Order Status Distribution
                    </h6>
                </div>
                <div class="card-body p-3">
                    <ul class="list-group list-group-flush">
                        <?php foreach($orderStatus as $status => $count): 
                            $color = $status == 'delivered' ? 'success' : 
                                    ($status == 'pending' ? 'warning' : 
                                    ($status == 'processing' ? 'info' : 
                                    ($status == 'shipped' ? 'primary' : 'danger')));
                        ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center border-0 px-0 py-2">
                            <span class="text-muted d-flex align-items-center">
                                <iconify-icon icon="mdi:circle-small" class="text-<?= $color ?> me-2"></iconify-icon>
                                <?= htmlspecialchars(ucfirst($status)) ?>
                            </span>
                            <span class="badge bg-light text-<?= $color ?> border rounded-pill"><?= $count ?></span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Revenue by Category -->
        <div class="col">
            <div class="card border h-100">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0 d-flex align-items-center">
                        <iconify-icon icon="mdi:currency-usd" class="text-info me-2"></iconify-icon>
                        Revenue by Category
                    </h6>
                </div>
                <div class="card-body p-3">
                    <ul class="list-group list-group-flush">
                        <?php foreach($revenueByCategory as $category => $revenue): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center border-0 px-0 py-2">
                            <span class="text-muted d-flex align-items-center">
                                <iconify-icon icon="mdi:circle-small" class="text-info me-2"></iconify-icon>
                                <?= htmlspecialchars($category) ?>
                            </span>
                            <span class="badge bg-light text-info border rounded-pill">$<?= number_format($revenue, 2) ?></span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts -->
    <div class="row gy-4 mb-24">
        <div class="col-xxl-6">
            <div class="card h-100">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Sales Growth Chart</h6>
                </div>
                <div class="card-body pt-0">
                    <div id="salesGrowthChart" style="height:300px"></div>
                </div>
            </div>
        </div>
        <div class="col-xxl-6">
            <div class="card h-100">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Customer Growth Chart</h6>
                </div>
                <div class="card-body pt-0">
                    <div id="customerGrowthChart" style="height:300px"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Additional Stats -->
    <div class="row gy-4">
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Recent Orders</h6>
                </div>
                <div class="card-body p-3">
                    <div class="activity-feed">
                        <?php if($recentOrders && $recentOrders->num_rows > 0): ?>
                            <?php while($order = $recentOrders->fetch_assoc()): ?>
                                <div class="activity-item d-flex align-items-start mb-3">
                                    <div class="activity-icon me-3">
                                        <?php if($order['status'] == 'delivered'): ?>
                                            <iconify-icon icon="mdi:package-variant-closed" class="text-success"></iconify-icon>
                                        <?php elseif($order['status'] == 'pending'): ?>
                                            <iconify-icon icon="mdi:clock-outline" class="text-warning"></iconify-icon>
                                        <?php else: ?>
                                            <iconify-icon icon="mdi:truck-delivery" class="text-primary"></iconify-icon>
                                        <?php endif; ?>
                                    </div>
                                    <div class="activity-content flex-grow-1">
                                        <p class="mb-1 small">Order #<?= $order['id'] ?> - <?= htmlspecialchars($order['customer_name']) ?> - $<?= number_format($order['total_amount'], 2) ?></p>
                                        <small class="text-muted"><?= date('M j, g:i A', strtotime($order['order_date'])) ?> • 
                                            <span class="badge bg-<?= 
                                                $order['status'] == 'pending' ? 'warning' : 
                                                ($order['status'] == 'delivered' ? 'success' : 
                                                ($order['status'] == 'cancelled' ? 'danger' : 'info')) 
                                            ?>">
                                                <?= ucfirst($order['status']) ?>
                                            </span>
                                        </small>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <p class="text-muted text-center">No recent orders</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0">Low Stock Alert</h6>
                </div>
                <div class="card-body p-3">
                    <ul class="list-group list-group-flush">
                        <?php if(!empty($lowStockProducts)): ?>
                            <?php foreach($lowStockProducts as $product => $stock): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center border-0 px-0 py-2">
                                    <span class="text-muted d-flex align-items-center">
                                        <iconify-icon icon="mdi:alert" class="text-danger me-2"></iconify-icon>
                                        <?= htmlspecialchars($product) ?>
                                    </span>
                                    <span class="badge bg-light text-danger border rounded-pill"><?= $stock ?> left</span>
                                </li>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <li class="list-group-item text-center text-muted border-0 px-0 py-2">
                                All products have sufficient stock
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
<script>
// Initialize charts when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    initializeCharts();
});

function initializeCharts() {
    // Sales Growth Chart
    var salesGrowthData = <?= json_encode(array_values($salesGrowth)) ?>;
    var salesGrowthLabels = <?= json_encode(array_keys($salesGrowth)) ?>;
    
    var salesGrowthOptions = {
        chart: { 
            type: 'line', 
            height: 300,
            toolbar: { show: true },
            zoom: { enabled: true },
            animations: { enabled: true }
        },
        series: [{ 
            name: 'Revenue', 
            data: salesGrowthData
        }],
        xaxis: { 
            categories: salesGrowthLabels,
            labels: { style: { colors: '#6c757d' } }
        },
        yaxis: {
            labels: { 
                style: { colors: '#6c757d' },
                formatter: function(value) {
                    return '$' + value;
                }
            },
            min: 0
        },
        colors: ['#6495ED'],
        stroke: { curve: 'smooth', width: 3 },
        markers: { size: 5 },
        fill: {
            type: 'gradient',
            gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.7,
                opacityTo: 0.1,
                stops: [0, 90, 100]
            }
        },
        grid: { 
            borderColor: '#f8f9fa',
            padding: { top: 0, right: 0, bottom: 0, left: 0 }
        },
        tooltip: {
            theme: 'light',
            y: {
                formatter: function(val) {
                    return '$' + val
                }
            }
        }
    };
    
    var salesGrowthChart = new ApexCharts(document.querySelector("#salesGrowthChart"), salesGrowthOptions);
    salesGrowthChart.render();

    // Customer Growth Chart
    var customerGrowthData = <?= json_encode(array_values($customerGrowth)) ?>;
    var customerGrowthLabels = <?= json_encode(array_keys($customerGrowth)) ?>;
    
    var customerGrowthOptions = {
        chart: { 
            type: 'bar', 
            height: 300,
            toolbar: { show: true },
            zoom: { enabled: true },
            animations: { enabled: true }
        },
        series: [{ 
            name: 'New Customers', 
            data: customerGrowthData
        }],
        xaxis: { 
            categories: customerGrowthLabels,
            labels: { style: { colors: '#6c757d' } }
        },
        yaxis: {
            labels: { style: { colors: '#6c757d' } },
            min: 0
        },
        colors: ['#90EE90'],
        grid: { 
            borderColor: '#f8f9fa',
            padding: { top: 0, right: 0, bottom: 0, left: 0 }
        },
        plotOptions: {
            bar: {
                borderRadius: 4,
                columnWidth: '55%',
                dataLabels: { position: 'top' }
            }
        },
        dataLabels: {
            enabled: false
        },
        tooltip: {
            theme: 'light'
        }
    };
    
    var customerGrowthChart = new ApexCharts(document.querySelector("#customerGrowthChart"), customerGrowthOptions);
    customerGrowthChart.render();
}

// Interactive functions
function refreshDashboard() {
    const btn = event.target.closest('button');
    const originalText = btn.innerHTML;
    btn.innerHTML = '<iconify-icon icon="mdi:loading" class="spin me-1"></iconify-icon> Refreshing...';
    btn.disabled = true;
    
    // Simulate refresh
    setTimeout(() => {
        location.reload();
    }, 1000);
}

function filterData(range) {
    const filterText = range === '7days' ? 'Last 7 Days' : 
                      range === '30days' ? 'Last 30 Days' : 'Last 6 Months';
    
    // Show loading state
    const charts = document.querySelectorAll('#salesGrowthChart, #customerGrowthChart');
    charts.forEach(chart => {
        chart.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary"></div><p class="mt-2 text-muted">Loading data...</p></div>';
    });
    
    // Simulate filter change
    setTimeout(() => {
        initializeCharts();
        showNotification(`Data filtered to ${filterText}`, 'success');
    }, 1500);
}

function showNotification(message, type) {
    // Create notification element
    const notification = document.createElement('div');
    notification.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
    notification.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
    notification.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    document.body.appendChild(notification);
    
    // Auto remove after 3 seconds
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

.card {
    border: 1px solid #e0e0e0;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 2px 4px rgba(0,0,0,0.04);
    transition: all 0.3s ease;
}

.card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
}

.stat-card {
    transition: transform 0.2s ease;
}

.stat-card.hover-lift:hover {
    transform: translateY(-5px);
}

.stat-icon {
    transition: all 0.3s ease;
}

.list-group-item {
    background: transparent;
    padding: 0.75rem 0;
    transition: background-color 0.2s ease;
}

.list-group-item:hover {
    background-color: #f8f9fa;
}

.badge.bg-light {
    background-color: #f8f9fa !important;
    border: 1px solid #dee2e6;
    font-weight: 500;
    transition: all 0.2s ease;
}

.badge.bg-light:hover {
    transform: scale(1.05);
}

.text-muted {
    color: #6c757d !important;
}

.fw-semibold {
    font-weight: 600;
}

.mb-16 {
    margin-bottom: 1rem;
}

.mb-24 {
    margin-bottom: 1.5rem;
}

.p-20 {
    padding: 1.25rem;
}

.spin {
    animation: spin 1s linear infinite;
}

@keyframes spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.activity-item {
    border-left: 2px solid #e9ecef;
    padding-left: 1rem;
    transition: border-color 0.3s ease;
}

.activity-item:hover {
    border-left-color: #6495ED;
}

.emoji-display {
    filter: grayscale(0.3);
    transition: filter 0.3s ease;
}

.emoji-display:hover {
    filter: grayscale(0);
    transform: scale(1.2);
}

/* Consistent spacing */
.row {
    margin-bottom: 1.5rem;
}

.row:last-child {
    margin-bottom: 0;
}

.gy-4 {
    --bs-gutter-y: 1.5rem;
}

/* E-commerce specific styles */
.ecommerce-stats-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 12px;
    padding: 1.5rem;
    position: relative;
    overflow: hidden;
}

.ecommerce-stats-card .stat-number {
    font-size: 2rem;
    font-weight: bold;
    margin-bottom: 0.5rem;
}

.ecommerce-stats-card .stat-label {
    font-size: 0.875rem;
    opacity: 0.9;
}

.ecommerce-stats-card iconify-icon {
    position: absolute;
    right: 1rem;
    bottom: 1rem;
    font-size: 2rem;
    opacity: 0.5;
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>