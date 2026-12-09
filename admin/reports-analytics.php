<?php
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php';

// Date range for reports (default: last 30 days from your data)
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '2024-04-01';
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '2024-05-10';

// Sales & Revenue Data - FIXED for 2024 data
$sales_data = $conn->query("
    SELECT 
        SUM(total_amount) as total_revenue,
        COUNT(*) as total_orders,
        AVG(total_amount) as avg_order_value,
        COUNT(DISTINCT user_id) as unique_customers
    FROM orders 
    WHERE status = 'delivered' 
    AND order_date BETWEEN '$start_date' AND '$end_date 23:59:59'
")->fetch_assoc();

// Revenue by Category - FIXED query
$revenue_by_category = $conn->query("
    SELECT 
        c.name as category_name,
        COALESCE(SUM(oi.quantity * oi.price), 0) as revenue,
        COUNT(DISTINCT o.id) as orders_count
    FROM categories c
    LEFT JOIN products p ON c.id = p.category_id
    LEFT JOIN order_items oi ON p.id = oi.product_id
    LEFT JOIN orders o ON oi.order_id = o.id AND o.status = 'delivered'
    AND o.order_date BETWEEN '$start_date' AND '$end_date 23:59:59'
    GROUP BY c.id
    ORDER BY revenue DESC
");

// Calculate total revenue and percentages for categories
$category_data = [];
$total_category_revenue = 0;

while($cat = $revenue_by_category->fetch_assoc()) {
    $category_data[] = $cat;
    $total_category_revenue += $cat['revenue'];
}

// Add percentages to category data
foreach($category_data as &$cat) {
    $cat['percentage'] = $total_category_revenue > 0 ? round(($cat['revenue'] / $total_category_revenue) * 100, 1) : 0;
}

// Reset pointer for later use
$revenue_by_category->data_seek(0);

// Top Selling Products - FIXED query
$top_products = $conn->query("
    SELECT 
        p.name,
        p.sku,
        SUM(oi.quantity) as total_sold,
        SUM(oi.quantity * oi.price) as revenue
    FROM products p
    JOIN order_items oi ON p.id = oi.product_id
    JOIN orders o ON oi.order_id = o.id AND o.status = 'delivered'
    WHERE o.order_date BETWEEN '$start_date' AND '$end_date 23:59:59'
    GROUP BY p.id
    ORDER BY total_sold DESC
    LIMIT 10
");

// Low Stock Alerts - FIXED: Using your actual low stock data
$low_stock_products = $conn->query("
    SELECT 
        name,
        sku,
        stock_quantity,
        low_stock_threshold,
        price
    FROM products 
    WHERE stock_quantity <= low_stock_threshold 
    AND status = 'active'
    ORDER BY stock_quantity ASC
    LIMIT 20
");

// Customer Analytics
$customer_analytics = $conn->query("
    SELECT 
        COUNT(*) as total_customers,
        COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as new_customers_30d,
        (SELECT COUNT(DISTINCT user_id) FROM orders WHERE status = 'delivered') as purchasing_customers
    FROM users
")->fetch_assoc();

// Sales Trend (Last 6 months from your 2024 data)
$sales_trend = $conn->query("
    SELECT 
        DATE_FORMAT(order_date,'%Y-%m') as month,
        SUM(total_amount) as revenue,
        COUNT(*) as orders
    FROM orders 
    WHERE status = 'delivered'
    AND order_date BETWEEN '2024-01-01' AND '2024-05-31'
    GROUP BY DATE_FORMAT(order_date,'%Y-%m')
    ORDER BY month ASC
");

$monthly_labels = [];
$monthly_revenue = [];
$monthly_orders = [];

while($row = $sales_trend->fetch_assoc()) {
    $monthly_labels[] = date('M Y', strtotime($row['month'] . '-01'));
    $monthly_revenue[] = (float)$row['revenue'];
    $monthly_orders[] = (int)$row['orders'];
}

// Cart Abandonment Rate (using your actual pending orders)
$cart_analytics = $conn->query("
    SELECT 
        (SELECT COUNT(*) FROM orders WHERE status = 'pending' AND payment_status = 'pending') as pending_carts,
        (SELECT COUNT(*) FROM orders WHERE status = 'delivered') as completed_orders
")->fetch_assoc();

$total_carts = $cart_analytics['pending_carts'] + $cart_analytics['completed_orders'];
$abandonment_rate = $total_carts > 0 ? ($cart_analytics['pending_carts'] / $total_carts) * 100 : 0;
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-16">
        <h4 class="fw-bold mb-0 text-primary" style="font-size: 1.5rem;">Reports & Analytics</h4>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-primary btn-sm" onclick="exportReports()">
                <iconify-icon icon="mdi:export" class="me-1"></iconify-icon>
                Export
            </button>
        </div>
    </div>

    <!-- Date Range Filter -->
    <div class="card mb-16" style="border: 1px solid #e2e8f0; border-radius: 10px;">
        <div class="card-body py-3">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small text-muted" style="font-size: 0.8rem;">Start Date</label>
                    <input type="date" name="start_date" class="form-control form-control-sm" value="<?= $start_date ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small text-muted" style="font-size: 0.8rem;">End Date</label>
                    <input type="date" name="end_date" class="form-control form-control-sm" value="<?= $end_date ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary btn-sm w-100">
                        <iconify-icon icon="mdi:filter" class="me-1"></iconify-icon>
                        Apply
                    </button>
                </div>
                <div class="col-md-4">
                    <div class="d-flex gap-2">
                        <button type="button" onclick="setDateRange('april')" class="btn btn-outline-secondary btn-sm">April 2024</button>
                        <button type="button" onclick="setDateRange('may')" class="btn btn-outline-secondary btn-sm">May 2024</button>
                        <button type="button" onclick="setDateRange('all')" class="btn btn-outline-secondary btn-sm">All Data</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Key Metrics -->
    <div class="row mb-16">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-primary" style="font-size: 1.4rem; font-weight: 600;">$<?= number_format($sales_data['total_revenue'] ?? 0, 2) ?></div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Total Revenue</div>
                    <iconify-icon icon="mdi:currency-usd" class="text-primary opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-success" style="font-size: 1.4rem; font-weight: 600;"><?= $sales_data['total_orders'] ?? 0 ?></div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Total Orders</div>
                    <iconify-icon icon="mdi:shopping" class="text-success opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-info" style="font-size: 1.4rem; font-weight: 600;">$<?= number_format($sales_data['avg_order_value'] ?? 0, 2) ?></div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Avg Order Value</div>
                    <iconify-icon icon="mdi:chart-box" class="text-info opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-warning" style="font-size: 1.4rem; font-weight: 600;"><?= number_format($abandonment_rate, 1) ?>%</div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Cart Abandonment</div>
                    <iconify-icon icon="mdi:cart-remove" class="text-warning opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
    </div>

    <div class="row gy-3">
        <!-- Sales Trend Chart -->
        <div class="col-lg-7">
            <div class="card h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0" style="font-size: 0.9rem;">Sales Trend (Jan-May 2024)</h6>
                </div>
                <div class="card-body pt-0">
                    <div id="salesTrendChart" style="height: 320px;"></div>
                </div>
            </div>
        </div>

        <!-- Revenue by Category - Bigger & Cleaner -->
        <div class="col-lg-5">
            <div class="card h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0" style="font-size: 0.9rem;">Revenue by Category</h6>
                </div>
                <div class="card-body pt-0">
                    <div id="revenueByCategoryChart" style="height: 320px;"></div>
                </div>
            </div>
        </div>

        <!-- Top Selling Products -->
        <div class="col-lg-6">
            <div class="card h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-header bg-transparent border-bottom-0 py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-semibold mb-0" style="font-size: 0.9rem;">Top Selling Products</h6>
                    <a href="reports-products.php" class="btn btn-sm btn-outline-primary" style="font-size: 0.75rem;">View All</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3" style="font-size: 0.8rem;">Product</th>
                                    <th style="font-size: 0.8rem;">Sold</th>
                                    <th class="text-end pe-3" style="font-size: 0.8rem;">Revenue</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($product = $top_products->fetch_assoc()): ?>
                                <tr>
                                    <td class="ps-3">
                                        <div class="fw-medium" style="font-size: 0.8rem;"><?= htmlspecialchars($product['name']) ?></div>
                                        <small class="text-muted" style="font-size: 0.7rem;"><?= $product['sku'] ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-primary" style="font-size: 0.7rem;"><?= $product['total_sold'] ?> units</span>
                                    </td>
                                    <td class="text-end pe-3 fw-semibold" style="font-size: 0.8rem;">$<?= number_format($product['revenue'], 2) ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Low Stock Alerts -->
        <div class="col-lg-6">
            <div class="card h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-header bg-transparent border-bottom-0 py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-semibold mb-0" style="font-size: 0.9rem;">Low Stock Alerts</h6>
                    <a href="reports-inventory.php" class="btn btn-sm btn-outline-primary" style="font-size: 0.75rem;">View All</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3" style="font-size: 0.8rem;">Product</th>
                                    <th style="font-size: 0.8rem;">Current Stock</th>
                                    <th class="text-end pe-3" style="font-size: 0.8rem;">Alert Level</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($product = $low_stock_products->fetch_assoc()): ?>
                                <tr>
                                    <td class="ps-3">
                                        <div class="fw-medium" style="font-size: 0.8rem;"><?= htmlspecialchars($product['name']) ?></div>
                                        <small class="text-muted" style="font-size: 0.7rem;"><?= $product['sku'] ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?= $product['stock_quantity'] == 0 ? 'danger' : 'warning' ?>" style="font-size: 0.7rem;">
                                            <?= $product['stock_quantity'] ?> units
                                        </span>
                                    </td>
                                    <td class="text-end pe-3">
                                        <span class="text-muted" style="font-size: 0.7rem;"><?= $product['low_stock_threshold'] ?> units</span>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Customer Analytics -->
        <div class="col-lg-4">
            <div class="card h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0" style="font-size: 0.9rem;">Customer Analytics</h6>
                </div>
                <div class="card-body">
                    <div class="text-center mb-3">
                        <div class="text-primary fw-bold" style="font-size: 1.8rem;"><?= $customer_analytics['total_customers'] ?></div>
                        <div class="text-muted" style="font-size: 0.8rem;">Total Customers</div>
                    </div>
                    <div class="row text-center">
                        <div class="col-6">
                            <div class="fw-semibold text-success" style="font-size: 0.9rem;"><?= $customer_analytics['new_customers_30d'] ?></div>
                            <small class="text-muted" style="font-size: 0.7rem;">New (30d)</small>
                        </div>
                        <div class="col-6">
                            <div class="fw-semibold text-info" style="font-size: 0.9rem;"><?= $customer_analytics['purchasing_customers'] ?></div>
                            <small class="text-muted" style="font-size: 0.7rem;">Purchased</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Cart Analytics -->
        <div class="col-lg-4">
            <div class="card h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0" style="font-size: 0.9rem;">Cart Analytics</h6>
                </div>
                <div class="card-body">
                    <div class="text-center mb-3">
                        <div class="text-<?= $abandonment_rate > 50 ? 'danger' : 'warning' ?> fw-bold" style="font-size: 1.8rem;"><?= number_format($abandonment_rate, 1) ?>%</div>
                        <div class="text-muted" style="font-size: 0.8rem;">Abandonment Rate</div>
                    </div>
                    <div class="row text-center">
                        <div class="col-6">
                            <div class="fw-semibold text-warning" style="font-size: 0.9rem;"><?= $cart_analytics['pending_carts'] ?></div>
                            <small class="text-muted" style="font-size: 0.7rem;">Pending Carts</small>
                        </div>
                        <div class="col-6">
                            <div class="fw-semibold text-success" style="font-size: 0.9rem;"><?= $cart_analytics['completed_orders'] ?></div>
                            <small class="text-muted" style="font-size: 0.7rem;">Completed</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="col-lg-4">
            <div class="card h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0" style="font-size: 0.9rem;">Quick Actions</h6>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="reports-products.php" class="btn btn-outline-primary text-start py-2" style="font-size: 0.8rem;">
                            <iconify-icon icon="mdi:chart-box" class="me-2"></iconify-icon>
                            Product Performance
                        </a>
                        <a href="reports-customers.php" class="btn btn-outline-success text-start py-2" style="font-size: 0.8rem;">
                            <iconify-icon icon="mdi:account-group" class="me-2"></iconify-icon>
                            Customer Analytics
                        </a>
                        <a href="reports-inventory.php" class="btn btn-outline-warning text-start py-2" style="font-size: 0.8rem;">
                            <iconify-icon icon="mdi:package-variant" class="me-2"></iconify-icon>
                            Inventory Reports
                        </a>
                        <!--<a href="reports-sales.php" class="btn btn-outline-info text-start py-2" style="font-size: 0.8rem;">-->
                        <!--    <iconify-icon icon="mdi:chart-line" class="me-2"></iconify-icon>-->
                        <!--    Sales Reports-->
                        <!--</a>-->
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
<script>
// Initialize charts
document.addEventListener('DOMContentLoaded', function() {
    // Sales Trend Chart
    const salesTrendChart = new ApexCharts(document.querySelector("#salesTrendChart"), {
        chart: { 
            type: 'line', 
            height: 320,
            toolbar: { show: true },
            fontFamily: 'inherit'
        },
        series: [{
            name: 'Revenue',
            data: <?= json_encode($monthly_revenue) ?>
        }, {
            name: 'Orders',
            data: <?= json_encode($monthly_orders) ?>
        }],
        xaxis: { 
            categories: <?= json_encode($monthly_labels) ?>,
            labels: { style: { fontSize: '12px', colors: '#64748b' } }
        },
        yaxis: [{
            title: { text: 'Revenue ($)', style: { fontSize: '12px', color: '#64748b' } },
            labels: { style: { fontSize: '11px', colors: '#64748b' } }
        }, {
            opposite: true,
            title: { text: 'Orders', style: { fontSize: '12px', color: '#64748b' } },
            labels: { style: { fontSize: '11px', colors: '#64748b' } }
        }],
        colors: ['#3b82f6', '#10b981'],
        stroke: { curve: 'smooth', width: 3 },
        markers: { size: 5 },
        grid: {
            borderColor: '#f1f5f9',
            strokeDashArray: 4,
        },
        legend: {
            fontSize: '13px',
            labels: { colors: '#64748b' }
        }
    });
    salesTrendChart.render();

    // Bigger & Cleaner Revenue by Category Chart
    const categoryData = [
        <?php foreach($category_data as $cat): ?>
        {
            category: '<?= addslashes($cat['category_name']) ?>',
            revenue: <?= $cat['revenue'] ?? 0 ?>,
            orders: <?= $cat['orders_count'] ?? 0 ?>,
            percentage: <?= $cat['percentage'] ?>
        },
        <?php endforeach; ?>
    ];

    const revenueByCategoryChart = new ApexCharts(document.querySelector("#revenueByCategoryChart"), {
        chart: { 
            type: 'pie',
            height: 320,
            fontFamily: 'inherit'
        },
        series: categoryData.map(item => item.revenue),
        labels: categoryData.map(item => item.category),
        colors: ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4', '#84cc16', '#f97316', '#ec4899', '#14b8a6'],
        dataLabels: {
            enabled: true,
            formatter: function(val, { seriesIndex }) {
                return categoryData[seriesIndex].percentage + '%';
            },
            style: {
                fontSize: '13px',
                fontWeight: '700',
                colors: ['#fff']
            },
            dropShadow: {
                enabled: true,
                top: 2,
                left: 2,
                blur: 3,
                opacity: 0.8
            },
            offset: 0
        },
        legend: {
            position: 'bottom',
            horizontalAlign: 'center',
            fontSize: '12px',
            fontFamily: 'inherit',
            labels: {
                colors: '#374151',
                useSeriesColors: false
            },
            formatter: function(seriesName, opts) {
                const data = categoryData[opts.seriesIndex];
                return seriesName + ' - ' + data.percentage + '%';
            },
            itemMargin: {
                horizontal: 10,
                vertical: 5
            }
        },
        tooltip: {
            y: {
                formatter: function(value, { seriesIndex }) {
                    const data = categoryData[seriesIndex];
                    return `$${value.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}\n${data.percentage}% of total revenue\n${data.orders} orders`;
                }
            }
        },
        plotOptions: {
            pie: {
                expandOnClick: true,
                dataLabels: {
                    offset: 0,
                    minAngleToShowLabel: 5
                },
                donut: {
                    size: '0%'
                }
            }
        },
        responsive: [{
            breakpoint: 768,
            options: {
                chart: {
                    height: 300
                },
                legend: {
                    position: 'bottom',
                    fontSize: '11px',
                    itemMargin: {
                        horizontal: 8,
                        vertical: 3
                    }
                },
                dataLabels: {
                    style: {
                        fontSize: '11px'
                    }
                }
            }
        }]
    });
    revenueByCategoryChart.render();
});

// Date range functions
function setDateRange(range) {
    let startDate, endDate;

    switch(range) {
        case 'april':
            startDate = '2024-04-01';
            endDate = '2024-04-30';
            break;
        case 'may':
            startDate = '2024-05-01';
            endDate = '2024-05-10';
            break;
        case 'all':
            startDate = '2024-01-01';
            endDate = '2024-05-10';
            break;
    }

    document.querySelector('input[name="start_date"]').value = startDate;
    document.querySelector('input[name="end_date"]').value = endDate;
    document.querySelector('form').submit();
}

function exportReports() {
    const startDate = document.querySelector('input[name="start_date"]').value;
    const endDate = document.querySelector('input[name="end_date"]').value;
    window.open(`includes/export-reports.php?start_date=${startDate}&end_date=${endDate}`, '_blank');
}
</script>

<style>
.dashboard-main-body {
    font-family: 'Inter', sans-serif;
}
.card {
    background: #ffffff;
    box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
    border: 1px solid #e2e8f0;
}
.table th {
    border-top: none;
    font-weight: 600;
    font-size: 0.8rem;
    background-color: #f8fafc;
    color: #475569;
    padding: 0.75rem 0.5rem;
}
.table td {
    padding: 0.75rem 0.5rem;
    vertical-align: middle;
    font-size: 0.8rem;
}
.badge {
    font-size: 0.7rem;
    padding: 0.25em 0.6em;
    font-weight: 500;
}
.btn-sm {
    font-size: 0.75rem;
    padding: 0.375rem 0.75rem;
}
.form-control-sm {
    font-size: 0.8rem;
}
.text-muted {
    color: #64748b !important;
}

/* Improved chart styling */
.apexcharts-legend-text {
    font-family: 'Inter', sans-serif !important;
    font-size: 12px !important;
    font-weight: 500 !important;
}
.apexcharts-tooltip {
    font-family: 'Inter', sans-serif !important;
    font-size: 13px !important;
    white-space: pre-line !important;
    border: 1px solid #e2e8f0 !important;
    border-radius: 8px !important;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1) !important;
}
.apexcharts-pie-label {
    font-family: 'Inter', sans-serif !important;
    font-weight: 700 !important;
}

/* Make charts more prominent */
#salesTrendChart, #revenueByCategoryChart {
    border-radius: 8px;
}

/* Card header improvements */
.card-header h6 {
    color: #1e293b;
    font-weight: 600;
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>