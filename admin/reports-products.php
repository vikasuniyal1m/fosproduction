<?php
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php';

// Date range - using your 2024 data
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '2024-01-01';
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '2024-05-10';
$category_filter = isset($_GET['category']) ? $_GET['category'] : '';

// Product Performance Report - FIXED query
$where_conditions = [];
$join_conditions = "LEFT JOIN order_items oi ON p.id = oi.product_id 
                   LEFT JOIN orders o ON oi.order_id = o.id AND o.status = 'delivered' 
                   AND o.order_date BETWEEN '$start_date' AND '$end_date 23:59:59'";

if (!empty($category_filter)) {
    $where_conditions[] = "p.category_id = '$category_filter'";
}

$where_sql = count($where_conditions) > 0 ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

$product_performance = $conn->query("
    SELECT 
        p.id,
        p.name,
        p.sku,
        c.name as category_name,
        COALESCE(SUM(oi.quantity), 0) as total_sold,
        COALESCE(SUM(oi.quantity * oi.price), 0) as total_revenue,
        COALESCE(AVG(oi.price), 0) as avg_price,
        COUNT(DISTINCT o.id) as orders_count,
        p.stock_quantity,
        p.low_stock_threshold
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    $join_conditions
    $where_sql
    GROUP BY p.id
    ORDER BY total_revenue DESC
");

// Get categories for filter
$categories = $conn->query("SELECT id, name FROM categories WHERE status='active' ORDER BY name");
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-16">
        <h4 class="fw-bold mb-0 text-primary" style="font-size: 1.5rem;">Product Performance Report</h4>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-primary btn-sm" onclick="exportProductReport()">
                <iconify-icon icon="mdi:export" class="me-1"></iconify-icon>
                Export
            </button>
            <a href="reports-analytics.php" class="btn btn-outline-secondary btn-sm">
                <iconify-icon icon="mdi:arrow-left" class="me-1"></iconify-icon>
                Back to Analytics
            </a>
        </div>
    </div>

    <!-- Filters -->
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
                <div class="col-md-3">
                    <label class="form-label small text-muted" style="font-size: 0.8rem;">Category</label>
                    <select name="category" class="form-select form-select-sm">
                        <option value="">All Categories</option>
                        <?php while($cat = $categories->fetch_assoc()): ?>
                            <option value="<?= $cat['id'] ?>" <?= $category_filter == $cat['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cat['name']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary btn-sm w-100">
                        <iconify-icon icon="mdi:filter" class="me-1"></iconify-icon>
                        Apply Filters
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Show active filters -->
    <?php if(!empty($category_filter) || $start_date != '2024-01-01' || $end_date != '2024-05-10'): ?>
    <div class="alert alert-info alert-dismissible fade show mb-3" role="alert" style="font-size: 0.8rem;">
        <strong>Active Filters:</strong>
        <?php 
            $filter_text = [];
            if($start_date != '2024-01-01' || $end_date != '2024-05-10') {
                $filter_text[] = "Date: $start_date to $end_date";
            }
            if(!empty($category_filter)) {
                $category_name = '';
                $categories->data_seek(0); // Reset pointer
                while($cat = $categories->fetch_assoc()) {
                    if($cat['id'] == $category_filter) {
                        $category_name = $cat['name'];
                        break;
                    }
                }
                $filter_text[] = "Category: " . htmlspecialchars($category_name);
            }
            echo implode(' | ', $filter_text);
        ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    <?php endif; ?>

    <!-- Product Performance Table -->
    <div class="card" style="border: 1px solid #e2e8f0; border-radius: 10px;">
        <div class="card-header bg-transparent border-bottom-0 py-3 d-flex justify-content-between align-items-center">
            <h6 class="fw-semibold mb-0" style="font-size: 0.9rem;">Product Performance</h6>
            <span class="badge bg-primary" style="font-size: 0.7rem;">
                <?php 
                    $count_query = $conn->query("SELECT COUNT(*) as total FROM products");
                    $total_products = $count_query->fetch_assoc()['total'];
                    echo $total_products . " Products";
                ?>
            </span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3" style="font-size: 0.8rem;">Product</th>
                            <th style="font-size: 0.8rem;">Category</th>
                            <th class="text-center" style="font-size: 0.8rem;">Units Sold</th>
                            <th class="text-center" style="font-size: 0.8rem;">Revenue</th>
                            <th class="text-center" style="font-size: 0.8rem;">Avg Price</th>
                            <th class="text-center" style="font-size: 0.8rem;">Orders</th>
                            <th class="text-center" style="font-size: 0.8rem;">Stock Status</th>
                            <th class="text-center" style="font-size: 0.8rem;">Performance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $total_sold = 0;
                        $total_revenue = 0;
                        $total_orders = 0;
                        
                        while($product = $product_performance->fetch_assoc()): 
                            $performance_ratio = $product['orders_count'] > 0 ? $product['total_sold'] / $product['orders_count'] : 0;
                            $stock_status = $product['stock_quantity'] == 0 ? 'danger' : ($product['stock_quantity'] <= $product['low_stock_threshold'] ? 'warning' : 'success');
                            
                            $total_sold += $product['total_sold'];
                            $total_revenue += $product['total_revenue'];
                            $total_orders += $product['orders_count'];
                        ?>
                        <tr>
                            <td class="ps-3">
                                <div class="fw-medium" style="font-size: 0.8rem;"><?= htmlspecialchars($product['name']) ?></div>
                                <small class="text-muted" style="font-size: 0.7rem;"><?= $product['sku'] ?></small>
                            </td>
                            <td style="font-size: 0.8rem;"><?= htmlspecialchars($product['category_name'] ?? 'Uncategorized') ?></td>
                            <td class="text-center">
                                <span class="badge bg-primary" style="font-size: 0.7rem;"><?= $product['total_sold'] ?></span>
                            </td>
                            <td class="text-center fw-semibold" style="font-size: 0.8rem; color: #059669;">$<?= number_format($product['total_revenue'] ?? 0, 2) ?></td>
                            <td class="text-center" style="font-size: 0.8rem;">$<?= number_format($product['avg_price'] ?? 0, 2) ?></td>
                            <td class="text-center" style="font-size: 0.8rem;"><?= $product['orders_count'] ?></td>
                            <td class="text-center">
                                <span class="badge bg-<?= $stock_status ?>" style="font-size: 0.7rem;">
                                    <?= $product['stock_quantity'] ?> units
                                </span>
                            </td>
                            <td class="text-center">
                                <?php if($performance_ratio > 2): ?>
                                    <span class="badge bg-success" style="font-size: 0.7rem;">High</span>
                                <?php elseif($performance_ratio > 1): ?>
                                    <span class="badge bg-warning" style="font-size: 0.7rem;">Medium</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary" style="font-size: 0.7rem;">Low</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                    <!-- Summary Row -->
                    <tfoot class="table-light">
                        <tr>
                            <td colspan="2" class="ps-3 fw-bold" style="font-size: 0.8rem;">Total</td>
                            <td class="text-center fw-bold" style="font-size: 0.8rem;"><?= $total_sold ?></td>
                            <td class="text-center fw-bold" style="font-size: 0.8rem; color: #059669;">$<?= number_format($total_revenue, 2) ?></td>
                            <td class="text-center fw-bold" style="font-size: 0.8rem;">-</td>
                            <td class="text-center fw-bold" style="font-size: 0.8rem;"><?= $total_orders ?></td>
                            <td colspan="2" class="text-center" style="font-size: 0.8rem;"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function exportProductReport() {
    const startDate = document.querySelector('input[name="start_date"]').value;
    const endDate = document.querySelector('input[name="end_date"]').value;
    const category = document.querySelector('select[name="category"]').value;
    window.open(`includes/export-product-report.php?start_date=${startDate}&end_date=${endDate}&category=${category}`, '_blank');
}

// Quick date range buttons
function setQuickDateRange(range) {
    let startDate, endDate;
    const today = new Date();
    
    switch(range) {
        case 'last7':
            startDate = new Date(today);
            startDate.setDate(today.getDate() - 7);
            break;
        case 'last30':
            startDate = new Date(today);
            startDate.setDate(today.getDate() - 30);
            break;
        case 'this_month':
            startDate = new Date(today.getFullYear(), today.getMonth(), 1);
            endDate = new Date(today.getFullYear(), today.getMonth() + 1, 0);
            break;
    }
    
    document.querySelector('input[name="start_date"]').value = startDate.toISOString().split('T')[0];
    if(endDate) {
        document.querySelector('input[name="end_date"]').value = endDate.toISOString().split('T')[0];
    }
}
</script>

<style>
.card {
    background: #ffffff;
    box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
}
.table th {
    border-top: none;
    font-weight: 600;
    font-size: 0.8rem;
    background-color: #f8fafc;
    color: #475569;
}
.table td {
    font-size: 0.8rem;
}
.badge {
    font-size: 0.7rem;
    padding: 0.25em 0.6em;
}
.alert {
    font-size: 0.8rem;
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>