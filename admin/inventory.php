<?php 
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php'; 
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h6 class="fw-semibold mb-0">Inventory Management</h6>
        <ul class="d-flex align-items-center gap-2">
            <li class="fw-medium">
                <a href="index.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    <iconify-icon icon="solar:home-smile-angle-outline" class="icon text-lg"></iconify-icon>
                    Dashboard
                </a>
            </li>
            <li>-</li>
            <li class="fw-medium">
                <a href="products-list.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    Products
                </a>
            </li>
            <li>-</li>
            <li class="fw-medium">Inventory</li>
        </ul>
    </div>

    <!-- Inventory Stats -->
    <div class="row mb-24">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-primary">
                        <?php 
                        $total_products = $conn->query("SELECT COUNT(*) FROM products")->fetch_row()[0];
                        echo $total_products;
                        ?>
                    </div>
                    <div class="stat-label text-muted">Total Products</div>
                    <iconify-icon icon="fluent:box-24-regular" class="text-primary opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-success">
                        <?php 
                        $in_stock = $conn->query("SELECT COUNT(*) FROM products WHERE stock_quantity > 10")->fetch_row()[0];
                        echo $in_stock;
                        ?>
                    </div>
                    <div class="stat-label text-muted">In Stock</div>
                    <iconify-icon icon="fluent:checkmark-circle-24-regular" class="text-success opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-warning">
                        <?php 
                        $low_stock = $conn->query("SELECT COUNT(*) FROM products WHERE stock_quantity BETWEEN 1 AND 10")->fetch_row()[0];
                        echo $low_stock;
                        ?>
                    </div>
                    <div class="stat-label text-muted">Low Stock</div>
                    <iconify-icon icon="fluent:warning-24-regular" class="text-warning opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-danger">
                        <?php 
                        $out_of_stock = $conn->query("SELECT COUNT(*) FROM products WHERE stock_quantity = 0")->fetch_row()[0];
                        echo $out_of_stock;
                        ?>
                    </div>
                    <div class="stat-label text-muted">Out of Stock</div>
                    <iconify-icon icon="fluent:circle-off-24-regular" class="text-danger opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header border-bottom bg-base py-16 px-24 d-flex align-items-center flex-wrap gap-3 justify-content-between">
            <div class="d-flex align-items-center flex-wrap gap-3">
                <span class="text-md fw-medium text-secondary-light mb-0">Show</span>
                <select id="rows-show" class="form-select form-select-sm w-auto ps-12 py-6 radius-12 h-40-px">
                    <option value="10">10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>

                <div class="navbar-search position-relative">
                    <input type="text" id="inventory-search" class="bg-base h-40-px w-auto ps-40" placeholder="Search products...">
                    <iconify-icon icon="mdi:magnify" class="icon position-absolute" style="left: 10px; top: 50%; transform: translateY(-50%);"></iconify-icon>
                </div>

                <select id="stock-filter" class="form-select form-select-sm w-auto ps-12 py-6 radius-12 h-40-px">
                    <option value="">All Stock Status</option>
                    <option value="in_stock">In Stock</option>
                    <option value="low_stock">Low Stock</option>
                    <option value="out_of_stock">Out of Stock</option>
                </select>

                <select id="category-filter" class="form-select form-select-sm w-auto ps-12 py-6 radius-12 h-40-px">
                    <option value="">All Categories</option>
                    <?php
                    $categories = $conn->query("SELECT id, name FROM categories WHERE status='active'");
                    while($cat = $categories->fetch_assoc()): ?>
                        <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-outline-primary text-sm btn-sm px-12 py-12 radius-8 d-flex align-items-center gap-2" onclick="exportInventory()">
                    <iconify-icon icon="mdi:file-export" class="icon text-xl line-height-1"></iconify-icon>
                    Export
                </button>
                <button class="btn btn-primary text-sm btn-sm px-12 py-12 radius-8 d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#bulkUpdateModal">
                    <iconify-icon icon="mdi:update" class="icon text-xl line-height-1"></iconify-icon>
                    Bulk Update
                </button>
            </div>
        </div>

        <div class="card-body p-24">
            <div class="table-responsive scroll-sm">
                <table class="table bordered-table sm-table mb-0">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>SKU</th>
                            <th>Category</th>
                            <th class="text-center">Current Stock</th>
                            <th class="text-center">Stock Status</th>
                            <th class="text-center">Low Stock Alert</th>
                            <th class="text-center">Last Updated</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="inventory-table-body">
                        <!-- AJAX loaded rows -->
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <div class="d-flex justify-content-between align-items-center mt-24">
                <div class="text-muted" id="pagination-info">Showing 0 to 0 of 0 entries</div>
                <nav>
                    <ul class="pagination pagination-sm mb-0" id="pagination">
                        <!-- Pagination will be loaded via AJAX -->
                    </ul>
                </nav>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Update Modal -->
<div class="modal fade" id="bulkUpdateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Bulk Stock Update</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="bulkUpdateForm">
                    <div class="mb-3">
                        <label class="form-label">Update Type</label>
                        <select class="form-select" id="updateType" name="updateType" required>
                            <option value="set">Set Stock to Specific Value</option>
                            <option value="increase">Increase Stock by Amount</option>
                            <option value="decrease">Decrease Stock by Amount</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Stock Value</label>
                        <input type="number" class="form-control" id="stockValue" name="stockValue" min="0" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Apply to Products</label>
                        <select class="form-select" id="applyTo" name="applyTo" required>
                            <option value="all">All Products</option>
                            <option value="category">Specific Category</option>
                            <option value="low_stock">Low Stock Products Only</option>
                            <option value="out_of_stock">Out of Stock Products Only</option>
                        </select>
                    </div>
                    <div class="mb-3" id="categorySelectContainer" style="display: none;">
                        <label class="form-label">Select Category</label>
                        <select class="form-select" id="bulkCategory" name="category">
                            <option value="">Select Category</option>
                            <?php
                            $categories = $conn->query("SELECT id, name FROM categories WHERE status='active'");
                            while($cat = $categories->fetch_assoc()): ?>
                                <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="applyBulkUpdate()">Apply Update</button>
            </div>
        </div>
    </div>
</div>

<!-- Stock Update Modal -->
<div class="modal fade" id="stockUpdateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Update Stock</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="stockUpdateForm">
                    <input type="hidden" id="updateProductId" name="product_id">
                    <div class="mb-3">
                        <label class="form-label">Product</label>
                        <input type="text" class="form-control" id="updateProductName" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Current Stock</label>
                        <input type="number" class="form-control" id="currentStock" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New Stock Quantity</label>
                        <input type="number" class="form-control" id="newStock" name="new_stock" min="0" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reason for Update</label>
                        <textarea class="form-control" id="updateReason" name="reason" rows="3" placeholder="Enter reason for stock update..."></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="updateStock()">Update Stock</button>
            </div>
        </div>
    </div>
</div>

<style>
.stock-status {
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 500;
}
.stock-in { background-color: #d1e7dd; color: #0f5132; }
.stock-low { background-color: #fff3cd; color: #856404; }
.stock-out { background-color: #f8d7da; color: #721c24; }
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>

<script>
$(document).ready(function(){
    let currentPage = 1;
    
    function loadInventory(page = 1) {
        currentPage = page;
        let query = $("#inventory-search").val();
        let stock = $("#stock-filter").val();
        let category = $("#category-filter").val();
        let limit = $("#rows-show").val();

        $.ajax({
            url: "includes/inventory-search.php",
            method: "POST",
            data: {
                search: query, 
                stock: stock, 
                category: category,
                limit: limit,
                page: page
            },
            dataType: "json",
            success: function(data){
                $("#inventory-table-body").html(data.html);
                $("#pagination-info").html(data.pagination_info);
                $("#pagination").html(data.pagination);
            },
            error: function(xhr, status, error) {
                console.error("Error loading inventory:", error);
                showNotification('Error loading inventory data', 'error');
            }
        });
    }

    // Search and filter events
    $("#inventory-search").on("keyup", function() {
        loadInventory(1);
    });
    
    $("#stock-filter, #rows-show, #category-filter").on("change", function() {
        loadInventory(1);
    });

    // Pagination
    $(document).on("click", ".page-link", function(e) {
        e.preventDefault();
        let page = $(this).data("page");
        if(page) {
            loadInventory(page);
        }
    });

    // Show/hide category select in bulk update
    $("#applyTo").on("change", function(){
        if($(this).val() === 'category') {
            $("#categorySelectContainer").show();
        } else {
            $("#categorySelectContainer").hide();
        }
    });

    // Open stock update modal - FIXED
    $(document).on("click", ".update-stock", function(){
        let productId = $(this).data("id");
        let productName = $(this).data("name");
        let currentStock = $(this).data("stock");
        
        $("#updateProductId").val(productId);
        $("#updateProductName").val(productName);
        $("#currentStock").val(currentStock);
        $("#newStock").val(currentStock);
        $("#stockUpdateModal").modal('show');
    });

    // Export inventory - FIXED
    function exportInventory() {
        let query = $("#inventory-search").val();
        let stock = $("#stock-filter").val();
        let category = $("#category-filter").val();
        
        // Simple URL construction
        let url = 'includes/inventory-export.php?';
        if (query) url += 'search=' + encodeURIComponent(query) + '&';
        if (stock) url += 'stock=' + stock + '&';
        if (category) url += 'category=' + category;
        
        // Remove trailing & if exists
        url = url.replace(/&$/, '');
        
        console.log('Export URL:', url);
        window.location.href = url;
    }

    // Apply bulk update - FIXED
    function applyBulkUpdate() {
        // Get form values
        let updateType = $("#updateType").val();
        let stockValue = $("#stockValue").val();
        let applyTo = $("#applyTo").val();
        let category = $("#bulkCategory").val();

        // Basic validation
        if (!stockValue || stockValue < 0) {
            showNotification('Please enter a valid stock value', 'error');
            return;
        }

        // Show loading
        let applyBtn = $('#bulkUpdateModal .btn-primary');
        let originalText = applyBtn.html();
        applyBtn.prop('disabled', true).html('<iconify-icon icon="eos-icons:loading" class="me-1"></iconify-icon> Updating...');

        // Send AJAX request
        $.ajax({
            url: "includes/bulk-stock-update.php",
            method: "POST",
            data: {
                updateType: updateType,
                stockValue: stockValue,
                applyTo: applyTo,
                category: category
            },
            dataType: "json",
            success: function(response) {
                if (response.success) {
                    showNotification(response.message, 'success');
                    $('#bulkUpdateModal').modal('hide');
                    // Reset form
                    $("#bulkUpdateForm")[0].reset();
                    $("#categorySelectContainer").hide();
                    loadInventory(1);
                } else {
                    showNotification(response.message, 'error');
                }
            },
            error: function(xhr, status, error) {
                console.error("Bulk update error:", error);
                showNotification('Error applying bulk update', 'error');
            },
            complete: function() {
                applyBtn.prop('disabled', false).html(originalText);
            }
        });
    }

    // Update individual stock - FIXED
    function updateStock() {
        let productId = $("#updateProductId").val();
        let newStock = $("#newStock").val();
        let reason = $("#updateReason").val();

        // Basic validation
        if (!newStock || newStock < 0) {
            showNotification('Please enter a valid stock quantity', 'error');
            return;
        }

        // Show loading
        let updateBtn = $('#stockUpdateModal .btn-primary');
        let originalText = updateBtn.html();
        updateBtn.prop('disabled', true).html('<iconify-icon icon="eos-icons:loading" class="me-1"></iconify-icon> Updating...');

        // Send AJAX request
        $.ajax({
            url: "includes/update-stock.php",
            method: "POST",
            data: {
                product_id: productId,
                new_stock: newStock,
                reason: reason
            },
            dataType: "json",
            success: function(response) {
                if (response.success) {
                    showNotification(response.message, 'success');
                    $('#stockUpdateModal').modal('hide');
                    // Reset form
                    $("#stockUpdateForm")[0].reset();
                    loadInventory(currentPage);
                } else {
                    showNotification(response.message, 'error');
                }
            },
            error: function(xhr, status, error) {
                console.error("Stock update error:", error);
                showNotification('Error updating stock', 'error');
            },
            complete: function() {
                updateBtn.prop('disabled', false).html(originalText);
            }
        });
    }

    function showNotification(message, type) {
        // Remove existing notifications
        $('.alert-notification').remove();
        
        const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
        const icon = type === 'success' ? 'mdi:check-circle' : 'mdi:alert-circle';
        
        const notification = $(`
            <div class="alert ${alertClass} alert-notification alert-dismissible fade show position-fixed" style="top: 20px; right: 20px; z-index: 9999; min-width: 300px;">
                <div class="d-flex align-items-center">
                    <iconify-icon icon="${icon}" class="me-2"></iconify-icon>
                    ${message}
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `);
        
        $('body').append(notification);
        
        setTimeout(() => {
            notification.alert('close');
        }, 5000);
    }

    // Make functions global so HTML onclick works
    window.exportInventory = exportInventory;
    window.applyBulkUpdate = applyBulkUpdate;
    window.updateStock = updateStock;

    // Initial load
    loadInventory(1);
});
</script>