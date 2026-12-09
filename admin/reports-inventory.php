<?php
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php';

// Inventory Status - FIXED query to include all products for inventory reporting
$inventory_status = $conn->query("
    SELECT 
        COUNT(*) as total_products,
        SUM(stock_quantity) as total_stock,
        SUM(CASE WHEN stock_quantity = 0 THEN 1 ELSE 0 END) as out_of_stock,
        SUM(CASE WHEN stock_quantity > 0 AND stock_quantity <= low_stock_threshold THEN 1 ELSE 0 END) as low_stock,
        SUM(CASE WHEN stock_quantity > low_stock_threshold THEN 1 ELSE 0 END) as in_stock
    FROM products
    WHERE status IN ('active', 'inactive')  -- Include both active and inactive for inventory reporting
")->fetch_assoc();

// Low Stock Products - FIXED query
$low_stock_products = $conn->query("
    SELECT 
        p.id,
        p.name,
        p.sku,
        c.name as category_name,
        p.stock_quantity,
        p.low_stock_threshold,
        p.price,
        p.status,
        (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image_url
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.stock_quantity > 0 
    AND p.stock_quantity <= p.low_stock_threshold 
    AND p.status IN ('active', 'inactive')
    ORDER BY p.stock_quantity ASC
");

// Out of Stock Products - FIXED query
$out_of_stock_products = $conn->query("
    SELECT 
        p.id,
        p.name,
        p.sku,
        c.name as category_name,
        p.stock_quantity,
        p.price,
        p.status,
        (SELECT image_url FROM product_images WHERE product_id = p.id AND is_primary = 1 LIMIT 1) as image_url
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.stock_quantity = 0 
    AND p.status IN ('active', 'inactive')
    ORDER BY p.name ASC
");

// Stock Value by Category - FIXED query
$stock_value = $conn->query("
    SELECT 
        c.name as category_name,
        COUNT(p.id) as product_count,
        SUM(p.stock_quantity) as total_stock,
        SUM(p.stock_quantity * p.price) as stock_value
    FROM categories c
    LEFT JOIN products p ON c.id = p.category_id AND p.status IN ('active', 'inactive')
    GROUP BY c.id, c.name
    ORDER BY stock_value DESC
");

// Debug: Check actual counts from database including inactive products
$debug_counts = $conn->query("
    SELECT 
        'Total Products (All Status)' as label, COUNT(*) as count FROM products WHERE status IN ('active', 'inactive')
    UNION ALL
    SELECT 'Out of Stock (0 quantity)' as label, COUNT(*) as count FROM products WHERE status IN ('active', 'inactive') AND stock_quantity = 0
    UNION ALL
    SELECT 'Low Stock (>0 but <= threshold)' as label, COUNT(*) as count FROM products WHERE status IN ('active', 'inactive') AND stock_quantity > 0 AND stock_quantity <= low_stock_threshold
    UNION ALL
    SELECT 'In Stock (> threshold)' as label, COUNT(*) as count FROM products WHERE status IN ('active', 'inactive') AND stock_quantity > low_stock_threshold
")->fetch_all(MYSQLI_ASSOC);

// Check specifically for product ID 1
$product_1_check = $conn->query("
    SELECT id, name, stock_quantity, status, low_stock_threshold 
    FROM products 
    WHERE id = 1
")->fetch_assoc();
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-16">
        <h4 class="fw-bold mb-0 text-primary" style="font-size: 1.5rem;">Inventory Reports</h4>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-primary btn-sm" onclick="exportInventoryReport()">
                <iconify-icon icon="mdi:export" class="me-1"></iconify-icon>
                Export
            </button>
            <a href="reports-analytics.php" class="btn btn-outline-secondary btn-sm">
                <iconify-icon icon="mdi:arrow-left" class="me-1"></iconify-icon>
                Back to Analytics
            </a>
        </div>
    </div>

 

    <!-- Inventory Overview -->
    <div class="row mb-16">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-primary" style="font-size: 1.4rem; font-weight: 600;"><?= $inventory_status['total_products'] ?></div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Total Products</div>
                    <iconify-icon icon="mdi:package-variant" class="text-primary opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-success" style="font-size: 1.4rem; font-weight: 600;"><?= $inventory_status['total_stock'] ?></div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Total Stock Units</div>
                    <iconify-icon icon="mdi:warehouse" class="text-success opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-warning" style="font-size: 1.4rem; font-weight: 600;"><?= $inventory_status['low_stock'] ?></div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Low Stock Items</div>
                    <iconify-icon icon="mdi:alert-circle" class="text-warning opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-danger" style="font-size: 1.4rem; font-weight: 600;"><?= $inventory_status['out_of_stock'] ?></div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Out of Stock</div>
                    <iconify-icon icon="mdi:close-circle" class="text-danger opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
    </div>

    <div class="row gy-3">
        <!-- Low Stock Alerts -->
        <div class="col-lg-6">
            <div class="card h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-header bg-transparent border-bottom-0 py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-semibold mb-0 text-warning" style="font-size: 0.9rem;">Low Stock Alerts</h6>
                    <span class="badge bg-warning" style="font-size: 0.7rem;"><?= $inventory_status['low_stock'] ?> items</span>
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
                                <?php 
                                $low_stock_count = 0;
                                while($product = $low_stock_products->fetch_assoc()): 
                                    $low_stock_count++;
                                ?>
                                <tr>
                                    <td class="ps-3">
                                        <div class="d-flex align-items-center">
                                            <?php if($product['image_url']): ?>
                                            <img src="../uploads/products/<?= $product['image_url'] ?>" class="product-image me-2" alt="<?= htmlspecialchars($product['name']) ?>" style="width: 40px; height: 40px; border-radius: 6px; object-fit: cover;">
                                            <?php else: ?>
                                            <div class="product-image me-2 bg-light d-flex align-items-center justify-content-center" style="width: 40px; height: 40px; border-radius: 6px;">
                                                <iconify-icon icon="mdi:image-off" class="text-muted"></iconify-icon>
                                            </div>
                                            <?php endif; ?>
                                            <div>
                                                <div class="fw-medium" style="font-size: 0.8rem;"><?= htmlspecialchars($product['name']) ?></div>
                                                <small class="text-muted" style="font-size: 0.7rem;"><?= $product['sku'] ?></small>
                                                <?php if($product['status'] == 'inactive'): ?>
                                                <span class="badge bg-secondary ms-1" style="font-size: 0.6rem;">Inactive</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-warning" style="font-size: 0.7rem;"><?= $product['stock_quantity'] ?> units</span>
                                    </td>
                                    <td class="text-end pe-3">
                                        <span class="text-muted" style="font-size: 0.7rem;"><?= $product['low_stock_threshold'] ?> units</span>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                                
                                <?php if($low_stock_count == 0): ?>
                                <tr>
                                    <td colspan="3" class="text-center py-4">
                                        <iconify-icon icon="mdi:check-circle" class="text-success" style="font-size: 2rem;"></iconify-icon>
                                        <div class="text-muted mt-2" style="font-size: 0.8rem;">No low stock items</div>
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Out of Stock -->
        <div class="col-lg-6">
            <div class="card h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-header bg-transparent border-bottom-0 py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-semibold mb-0 text-danger" style="font-size: 0.9rem;">Out of Stock</h6>
                    <span class="badge bg-danger" style="font-size: 0.7rem;"><?= $inventory_status['out_of_stock'] ?> items</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3" style="font-size: 0.8rem;">Product</th>
                                    <th style="font-size: 0.8rem;">Category</th>
                                    <th class="text-end pe-3" style="font-size: 0.8rem;">Price</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $out_of_stock_count = 0;
                                while($product = $out_of_stock_products->fetch_assoc()): 
                                    $out_of_stock_count++;
                                ?>
                                <tr>
                                    <td class="ps-3">
                                        <div class="fw-medium" style="font-size: 0.8rem;"><?= htmlspecialchars($product['name']) ?></div>
                                        <small class="text-muted" style="font-size: 0.7rem;"><?= $product['sku'] ?></small>
                                        <?php if($product['status'] == 'inactive'): ?>
                                        <span class="badge bg-secondary ms-1" style="font-size: 0.6rem;">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-size: 0.8rem;"><?= htmlspecialchars($product['category_name'] ?? 'Uncategorized') ?></td>
                                    <td class="text-end pe-3 fw-semibold" style="font-size: 0.8rem;">$<?= number_format($product['price'], 2) ?></td>
                                </tr>
                                <?php endwhile; ?>
                                
                                <?php if($out_of_stock_count == 0): ?>
                                <tr>
                                    <td colspan="3" class="text-center py-4">
                                        <iconify-icon icon="mdi:check-circle" class="text-success" style="font-size: 2rem;"></iconify-icon>
                                        <div class="text-muted mt-2" style="font-size: 0.8rem;">No out of stock items</div>
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Stock Value by Category -->
        <div class="col-12">
            <div class="card" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-header bg-transparent border-bottom-0 py-3">
                    <h6 class="fw-semibold mb-0" style="font-size: 0.9rem;">Stock Value by Category</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3" style="font-size: 0.8rem;">Category</th>
                                    <th class="text-center" style="font-size: 0.8rem;">Products</th>
                                    <th class="text-center" style="font-size: 0.8rem;">Total Stock</th>
                                    <th class="text-end pe-3" style="font-size: 0.8rem;">Stock Value</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $total_stock_value = 0;
                                while($category = $stock_value->fetch_assoc()): 
                                    $total_stock_value += $category['stock_value'] ?? 0;
                                ?>
                                <tr>
                                    <td class="ps-3 fw-medium" style="font-size: 0.8rem;"><?= htmlspecialchars($category['category_name']) ?></td>
                                    <td class="text-center">
                                        <span class="badge bg-primary" style="font-size: 0.7rem;"><?= $category['product_count'] ?></span>
                                    </td>
                                    <td class="text-center" style="font-size: 0.8rem;"><?= $category['total_stock'] ?> units</td>
                                    <td class="text-end pe-3 fw-bold text-success" style="font-size: 0.8rem;">$<?= number_format($category['stock_value'] ?? 0, 2) ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                            <tfoot class="table-light">
                                <tr>
                                    <td class="ps-3 fw-bold" style="font-size: 0.8rem;">Total</td>
                                    <td class="text-center fw-bold" style="font-size: 0.8rem;"><?= $inventory_status['total_products'] ?></td>
                                    <td class="text-center fw-bold" style="font-size: 0.8rem;"><?= $inventory_status['total_stock'] ?> units</td>
                                    <td class="text-end pe-3 fw-bold text-success" style="font-size: 0.8rem;">$<?= number_format($total_stock_value, 2) ?></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function exportInventoryReport() {
    // Create a temporary form to submit the export request
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'includes/export-inventory-report.php';
    
    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
}
</script>

<style>
.dashboard-main-body {
    font-family: 'Inter', sans-serif;
}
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
.text-muted {
    color: #64748b !important;
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>