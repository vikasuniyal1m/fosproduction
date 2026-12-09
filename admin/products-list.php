<?php 
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php'; 
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h6 class="fw-semibold mb-0">Products Management</h6>
        <ul class="d-flex align-items-center gap-2">
            <li class="fw-medium">
                <a href="index.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    <iconify-icon icon="solar:home-smile-angle-outline" class="icon text-lg"></iconify-icon>
                    Dashboard
                </a>
            </li>
            <li>-</li>
            <li class="fw-medium">Products</li>
        </ul>
    </div>

    <!-- Quick Stats -->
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
                        $active_products = $conn->query("SELECT COUNT(*) FROM products WHERE status='active'")->fetch_row()[0];
                        echo $active_products;
                        ?>
                    </div>
                    <div class="stat-label text-muted">Active Products</div>
                    <iconify-icon icon="fluent:checkmark-circle-24-regular" class="text-success opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-warning">
                        <?php 
                        $low_stock = $conn->query("SELECT COUNT(*) FROM products WHERE stock_quantity IS NOT NULL AND stock_quantity > 0 AND stock_quantity < 10")->fetch_row()[0];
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
                    <div class="stat-number text-info">
                        <?php 
                        $digital_products = $conn->query("SELECT COUNT(*) FROM products WHERE is_digital = 1")->fetch_row()[0];
                        echo $digital_products;
                        ?>
                    </div>
                    <div class="stat-label text-muted">Digital Products</div>
                    <iconify-icon icon="mdi:file-download" class="text-info opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
    </div>

    <div class="card h-100 p-0 radius-12">
        <div class="card-header border-bottom bg-base py-16 px-24 d-flex align-items-center flex-wrap gap-3 justify-content-between">
            <div class="d-flex align-items-center flex-wrap gap-3">
                <span class="text-md fw-medium text-secondary-light mb-0">Show</span>
                <select id="rows-show" class="form-select form-select-sm w-auto ps-12 py-6 radius-12 h-40-px">
                    <option value="10">10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                </select>

                <div class="navbar-search position-relative">
                    <input type="text" id="product-search" class="bg-base h-40-px w-auto ps-40" placeholder="Search products...">
                    <iconify-icon icon="mdi:magnify" class="icon position-absolute" style="left: 10px; top: 50%; transform: translateY(-50%);"></iconify-icon>
                </div>

                <select id="status-filter" class="form-select form-select-sm w-auto ps-12 py-6 radius-12 h-40-px">
                    <option value="">All Status</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                    <option value="draft">Draft</option>
                </select>

                <select id="category-filter" class="form-select form-select-sm w-auto ps-12 py-6 radius-12 h-40-px">
                    <option value="">All Categories</option>
                    <?php
                    $categories = $conn->query("SELECT id, name FROM categories WHERE status='active'");
                    while($cat = $categories->fetch_assoc()): ?>
                        <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                    <?php endwhile; ?>
                </select>

                <select id="stock-filter" class="form-select form-select-sm w-auto ps-12 py-6 radius-12 h-40-px">
                    <option value="">All Stock</option>
                    <option value="in_stock">In Stock</option>
                    <option value="low_stock">Low Stock</option>
                    <option value="out_of_stock">Out of Stock</option>
                </select>

                <select id="product-type-filter" class="form-select form-select-sm w-auto ps-12 py-6 radius-12 h-40-px">
                    <option value="">All Types</option>
                    <option value="physical">Physical</option>
                    <option value="digital">Digital</option>
                </select>
            </div>
            <div class="d-flex gap-2">
                <a href="bulk-import.php" class="btn btn-info text-sm btn-sm px-12 py-12 radius-8 d-flex align-items-center gap-2">
                    <iconify-icon icon="mdi:file-import" class="icon text-xl line-height-1"></iconify-icon>
                    Import
                </a>
                <a href="add-product.php" class="btn btn-primary text-sm btn-sm px-12 py-12 radius-8 d-flex align-items-center gap-2">
                    <iconify-icon icon="ic:baseline-plus" class="icon text-xl line-height-1"></iconify-icon>
                    Add Product
                </a>
            </div>
        </div>

        <div class="card-body p-24">
            <div class="table-responsive scroll-sm">
                <table class="table bordered-table sm-table mb-0">
                    <thead>
                        <tr>
                            <th>S.L</th>
                            <th>Product</th>
                            <th>Category</th>
                            <th class="text-center">Price</th>
                            <th class="text-center">Stock</th>
                            <th class="text-center">Type</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Featured</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="products-table-body">
                        <!-- Products will be loaded via AJAX -->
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

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Delete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete this product? This action cannot be undone.</p>
                <p class="text-danger"><strong>Warning:</strong> All product data, images, and variants will be permanently deleted.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDelete">Delete Product</button>
            </div>
        </div>
    </div>
</div>

<style>
.product-image {
    width: 50px;
    height: 50px;
    border-radius: 8px;
    object-fit: cover;
}
.status-badge {
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 500;
}
.status-active { background-color: #d1e7dd; color: #0f5132; }
.status-inactive { background-color: #f8d7da; color: #721c24; }
.status-draft { background-color: #fff3cd; color: #856404; }
.stock-badge {
    padding: 4px 8px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 500;
}
.stock-in { background-color: #d1e7dd; color: #0f5132; }
.stock-unlimited { background-color: #cff4fc; color: #055160; }
.stock-low { background-color: #fff3cd; color: #856404; }
.stock-out { background-color: #f8d7da; color: #721c24; }
.featured-badge {
    background: linear-gradient(135deg, #ffd700, #ffed4e);
    color: #856404;
}
.type-badge {
    padding: 4px 8px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 500;
}
.type-physical { background-color: #cfe2ff; color: #084298; }
.type-digital { background-color: #d1e7dd; color: #0f5132; }
.alert-notification {
    min-width: 300px;
    animation: slideInRight 0.3s ease-out;
    z-index: 9999;
}
@keyframes slideInRight {
    from {
        transform: translateX(100%);
        opacity: 0;
    }
    to {
        transform: translateX(0);
        opacity: 1;
    }
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>

<script>
$(document).ready(function(){
    let currentPage = 1;
    let deleteProductId = null;
    
    // Load products function
    function loadProducts(page = 1) {
        currentPage = page;
        let query = $("#product-search").val();
        let status = $("#status-filter").val();
        let category = $("#category-filter").val();
        let stock = $("#stock-filter").val();
        let productType = $("#product-type-filter").val();
        let limit = $("#rows-show").val();

        $.ajax({
            url: "includes/products-search.php",
            method: "POST",
            data: {
                search: query, 
                status: status, 
                category: category,
                stock: stock,
                product_type: productType,
                limit: limit,
                page: page
            },
            dataType: "json",
            success: function(data){
                $("#products-table-body").html(data.html);
                $("#pagination-info").html(data.pagination_info);
                $("#pagination").html(data.pagination);
            },
            error: function(xhr, status, error) {
                console.error("Error loading products:", error);
                showNotification('Error loading products', 'error');
            }
        });
    }

    // Search and filter events
    $("#product-search").on("keyup", function() {
        loadProducts(1);
    });
    
    $("#status-filter, #rows-show, #category-filter, #stock-filter, #product-type-filter").on("change", function() {
        loadProducts(1);
    });

    // Pagination
    $(document).on("click", ".page-link", function(e) {
        e.preventDefault();
        let page = $(this).data("page");
        if(page) {
            loadProducts(page);
        }
    });

    // Toggle product status
    $(document).on("click", ".toggle-status", function(){
        let id = $(this).data("id");
        let currentStatus = $(this).data("status");
        let newStatus = currentStatus === 'active' ? 'inactive' : 'active';
        
        $.post("includes/products-action.php", {
            id: id, 
            action: 'toggle_status', 
            status: newStatus
        }, function(response){
            if(response.success) {
                showNotification(response.message, 'success');
                loadProducts(currentPage);
            } else {
                showNotification(response.message, 'error');
            }
        }, "json");
    });

    // Toggle featured status
    $(document).on("click", ".toggle-featured", function(){
        let id = $(this).data("id");
        let currentFeatured = $(this).data("featured");
        let newFeatured = currentFeatured ? 0 : 1;
        
        $.post("includes/products-action.php", {
            id: id, 
            action: 'toggle_featured', 
            featured: newFeatured
        }, function(response){
            if(response.success) {
                showNotification(response.message, 'success');
                loadProducts(currentPage);
            } else {
                showNotification(response.message, 'error');
            }
        }, "json");
    });

    // Delete product
    $(document).on("click", ".delete-product", function(){
        deleteProductId = $(this).data("id");
        $("#deleteModal").modal('show');
    });

    $("#confirmDelete").on("click", function(){
        if(deleteProductId) {
            $.post("includes/products-action.php", {
                id: deleteProductId, 
                action: 'delete'
            }, function(response){
                if(response.success) {
                    showNotification(response.message, 'success');
                    loadProducts(currentPage);
                } else {
                    showNotification(response.message, 'error');
                }
                $("#deleteModal").modal('hide');
                deleteProductId = null;
            }, "json");
        }
    });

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

    // Initial load
    loadProducts(1);
});
</script>