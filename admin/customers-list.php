<?php 
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php'; 
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-24">
        <h6 class="fw-semibold mb-0">Customers Management</h6>
        <ul class="d-flex align-items-center gap-2">
            <li class="fw-medium">
                <a href="index.php" class="d-flex align-items-center gap-1 hover-text-primary">
                    <iconify-icon icon="solar:home-smile-angle-outline" class="icon text-lg"></iconify-icon>
                    Dashboard
                </a>
            </li>
            <li>-</li>
            <li class="fw-medium">Customers</li>
        </ul>
    </div>

    <!-- Quick Stats -->
    <div class="row mb-24">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-primary">
                        <?php 
                        $total_customers = $conn->query("SELECT COUNT(*) FROM users")->fetch_row()[0];
                        echo $total_customers;
                        ?>
                    </div>
                    <div class="stat-label text-muted">Total Customers</div>
                    <iconify-icon icon="fluent:people-24-regular" class="text-primary opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-success">
                        <?php 
                        $active_customers = $conn->query("SELECT COUNT(*) FROM users WHERE status='active'")->fetch_row()[0];
                        echo $active_customers;
                        ?>
                    </div>
                    <div class="stat-label text-muted">Active Customers</div>
                    <iconify-icon icon="fluent:person-checkmark-24-regular" class="text-success opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-warning">
                        <?php 
                        $inactive_customers = $conn->query("SELECT COUNT(*) FROM users WHERE status='inactive'")->fetch_row()[0];
                        echo $inactive_customers;
                        ?>
                    </div>
                    <div class="stat-label text-muted">Inactive Customers</div>
                    <iconify-icon icon="fluent:person-cancel-24-regular" class="text-warning opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border h-100">
                <div class="card-body text-center p-4">
                    <div class="stat-number text-info">
                        <?php 
                        $total_orders = $conn->query("SELECT COUNT(DISTINCT user_id) FROM orders")->fetch_row()[0];
                        echo $total_orders;
                        ?>
                    </div>
                    <div class="stat-label text-muted">Customers with Orders</div>
                    <iconify-icon icon="fluent:cart-24-regular" class="text-info opacity-50" style="font-size: 2rem;"></iconify-icon>
                </div>
            </div>
        </div>
    </div>

    <div class="card h-100 p-0 radius-12">
        <div class="card-header border-bottom bg-base py-16 px-24 d-flex align-items-center flex-wrap gap-3 justify-content-between">
            <div class="d-flex align-items-center flex-wrap gap-3">
                <span class="text-md fw-medium text-secondary-light mb-0">Show</span>
                <select id="rows-show" class="form-select form-select-sm w-auto ps-12 py-6 radius-12 h-40-px">
                    <?php for($i=1;$i<=10;$i++): ?>
                        <option value="<?= $i ?>" <?= $i==10?'selected':'' ?>><?= $i ?></option>
                    <?php endfor; ?>
                    <option value="25">25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>

                <div class="navbar-search position-relative">
                    <input type="text" id="customer-search" class="bg-base h-40-px w-auto ps-40" placeholder="Search customers...">
                    <iconify-icon icon="mdi:magnify" class="icon position-absolute" style="left: 10px; top: 50%; transform: translateY(-50%);"></iconify-icon>
                </div>

                <select id="status-filter" class="form-select form-select-sm w-auto ps-12 py-6 radius-12 h-40-px">
                    <option value="">All Status</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>

                <select id="order-filter" class="form-select form-select-sm w-auto ps-12 py-6 radius-12 h-40-px">
                    <option value="">All Customers</option>
                    <option value="with_orders">With Orders</option>
                    <option value="no_orders">No Orders</option>
                </select>
            </div>
            <div class="d-flex gap-2">
                <a href="customer-analytics.php" class="btn btn-primary text-sm btn-sm px-12 py-12 radius-8 d-flex align-items-center gap-2">
                    <iconify-icon icon="mdi:chart-box" class="icon text-xl line-height-1"></iconify-icon>
                    Customer Analytics
                </a>
            </div>
        </div>

        <div class="card-body p-24">
            <div class="table-responsive scroll-sm">
                <table class="table bordered-table sm-table mb-0">
                    <thead>
                        <tr>
                            <th>S.L</th>
                            <th>Join Date</th>
                            <th>Customer</th>
                            <th>Contact</th>
                            <th class="text-center">Orders</th>
                            <th class="text-center">Total Spent</th>
                            <th class="text-center">Last Order</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="customers-table-body">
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
.btn-activate { background-color: #198754; border-color: #198754; color: white; }
.btn-deactivate { background-color: #dc3545; border-color: #dc3545; color: white; }
.customer-name-link {
    color: #333;
    text-decoration: none;
    transition: color 0.2s ease;
    cursor: pointer;
}
.customer-name-link:hover {
    color: #667eea;
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>

<script>
$(document).ready(function(){
    let currentPage = 1;
    
    function loadCustomers(page = 1) {
        currentPage = page;
        let query = $("#customer-search").val();
        let status = $("#status-filter").val();
        let orderFilter = $("#order-filter").val();
        let limit = $("#rows-show").val();

        $.post("customers-search.php", {
            search: query, 
            status: status, 
            order_filter: orderFilter,
            limit: limit,
            page: page
        }, function(data){
            $("#customers-table-body").html(data.html);
            $("#pagination-info").html(data.pagination_info);
            $("#pagination").html(data.pagination);
        }, "json");
    }

    $("#customer-search").on("keyup", function() {
        loadCustomers(1);
    });
    
    $("#status-filter, #rows-show, #order-filter").on("change", function() {
        loadCustomers(1);
    });

    $(document).on("click", ".page-link", function(e) {
        e.preventDefault();
        let page = $(this).data("page");
        if(page) {
            loadCustomers(page);
        }
    });

    // Activate customer
    $(document).on("click", ".activate-customer", function(){
        let id = $(this).data("id");
        let customerName = $(this).data("name");
        
        if(confirm(`Are you sure you want to activate ${customerName}?`)){
            $.post("customers-action.php", {id: id, action: 'activate'}, function(res){
                if(res.success) {
                    showNotification(res.message, 'success');
                    loadCustomers(currentPage);
                } else {
                    showNotification(res.message, 'danger');
                }
            }, "json");
        }
    });

    // Deactivate customer
    $(document).on("click", ".deactivate-customer", function(){
        let id = $(this).data("id");
        let customerName = $(this).data("name");
        
        if(confirm(`Are you sure you want to deactivate ${customerName}?`)){
            $.post("customers-action.php", {id: id, action: 'deactivate'}, function(res){
                if(res.success) {
                    showNotification(res.message, 'success');
                    loadCustomers(currentPage);
                } else {
                    showNotification(res.message, 'danger');
                }
            }, "json");
        }
    });

    // View customer profile (click on customer name)
    $(document).on("click", ".customer-name-link", function(){
        let customerId = $(this).data("id");
        window.location.href = `customer-profile.php?id=${customerId}`;
    });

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

    loadCustomers(1);
});
</script>