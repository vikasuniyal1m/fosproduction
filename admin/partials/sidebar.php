<?php
// sidebar.php - Add session_start() here since it's included in all pages
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>

<style>
    h4 {
    font-size: 28px !important;
    
}
</style>
<aside class="sidebar">
    <button type="button" class="sidebar-close-btn">
        <iconify-icon icon="radix-icons:cross-2"></iconify-icon>
    </button>
    <div>
        <a href="index.php" class="sidebar-logo">
            <img src="assets/images/logo.png" alt="site logo" class="light-logo">
            <img src="assets/images/logo-light.png" alt="site logo" class="dark-logo">
            <img src="assets/images/logo-icon.png" alt="site logo" class="logo-icon">
        </a>
    </div>
    <div class="sidebar-menu-area">
        <ul class="sidebar-menu" id="sidebar-menu">
            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="solar:home-smile-angle-outline" class="menu-icon"></iconify-icon>
                    <span>Dashboard</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="index.php"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Analytics Dashboard</a>
                    </li>
                </ul>
            </li>
            
            <li class="sidebar-menu-group-title">Store Management</li>
            
            <li class="dropdown active">
                <a href="javascript:void(0)">
                    <iconify-icon icon="fluent:box-24-regular" class="menu-icon"></iconify-icon>
                    <span>Products</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="products-list.php"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Products List</a>
                    </li>
                    <li>
                        <a href="add-product.php"><i class="ri-circle-fill circle-icon text-success-main w-auto"></i> Add Product</a>
                    </li>
                    <li>
                        <a href="categories.php"><i class="ri-circle-fill circle-icon text-info-main w-auto"></i> Categories</a>
                    </li>
                    <li>
                        <a href="bulk-import.php"><i class="ri-circle-fill circle-icon text-warning-main w-auto"></i> Bulk Import</a>
                    </li>
                    <li>
    <a href="inventory.php"><i class="ri-circle-fill circle-icon text-warning-main w-auto"></i> Inventory</a>
</li>
                </ul>
            </li>

            
            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="fluent:receipt-24-regular" class="menu-icon"></iconify-icon>
                    <span>Orders</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="orders.php"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Orders List</a>
                    </li>
                   
                </ul>
            </li>
            
            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="fluent:people-24-regular" class="menu-icon"></iconify-icon>
                    <span>Customers</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="customers-list.php"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Customers List</a>
                    </li>
                    <!--<li>-->
                    <!--    <a href="customer-groups.php"><i class="ri-circle-fill circle-icon text-info-main w-auto"></i> Customer Groups</a>-->
                    <!--</li>-->
                </ul>
            </li>
            
            <li class="sidebar-menu-group-title">Marketing</li>
            
            <li class="dropdown">
    <a href="javascript:void(0)">
        <iconify-icon icon="fluent:tag-24-regular" class="menu-icon"></iconify-icon>
        <span>Coupons & Discounts</span>
    </a>
    <ul class="sidebar-submenu">
        <li>
            <a href="coupons.php"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> All Coupons</a>
        </li>
        <li>
            <a href="flash-sales.php"><i class="ri-circle-fill circle-icon text-warning-600 w-auto"></i> Flash Sales</a>
        </li>
    </ul>
</li>

<li class="dropdown">
    <a href="javascript:void(0)">
        <iconify-icon icon="fluent:megaphone-24-regular" class="menu-icon"></iconify-icon>
        <span>Marketing</span>
    </a>
    <ul class="sidebar-submenu">
        <li>
            <a href="banners.php"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Banner Management</a>
        </li>
        <li>
            <a href="notifications.php"><i class="ri-circle-fill circle-icon text-success-main w-auto"></i> Push Notifications</a>
        </li>
    </ul>
</li>
            
            <li class="sidebar-menu-group-title">Content</li>
            
            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="fluent:star-24-regular" class="menu-icon"></iconify-icon>
                    <span>Reviews & Ratings</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="reviews-list.php"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> All Reviews</a>
                    </li>
                    <li>
                        <a href="pending-reviews.php"><i class="ri-circle-fill circle-icon text-warning-main w-auto"></i> Pending Reviews</a>
                    </li>
                </ul>
            </li>
            
            <li class="sidebar-menu-group-title">Analytics</li>
            
           <li class="dropdown">
    <a href="javascript:void(0)">
        <iconify-icon icon="solar:pie-chart-outline" class="menu-icon"></iconify-icon>
        <span>Reports & Analytics</span>
    </a>
    <ul class="sidebar-submenu">
        <li>
            <a href="reports-analytics.php"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Analytics Dashboard</a>
        </li>
      
        <li>
            <a href="reports-products.php"><i class="ri-circle-fill circle-icon text-warning-main w-auto"></i> Product Performance</a>
        </li>
        <li>
            <a href="reports-customers.php"><i class="ri-circle-fill circle-icon text-info-main w-auto"></i> Customer Analytics</a>
        </li>
        <li>
            <a href="reports-inventory.php"><i class="ri-circle-fill circle-icon text-danger-main w-auto"></i> Inventory Reports</a>
        </li>
    </ul>
</li>
            
            <li class="sidebar-menu-group-title">System</li>
            
           <li>
    <a href="settings.php">
        <iconify-icon icon="icon-park-outline:setting-two" class="menu-icon"></iconify-icon>
        <span>System Settings</span>
    </a>
</li>
<li>
    <a href="shipping-settings.php">
        <iconify-icon icon="mdi:truck-delivery-outline" class="menu-icon"></iconify-icon>
        <span>Shipping Settings</span>
    </a>
</li>
<li>
    <a href="delivery-partners.php">
      <iconify-icon icon="mdi:truck-delivery-outline" class="menu-icon"></iconify-icon>
        <span>Delivery Partners</span>
    </a>
</li>
<li>
    <a href="security-settings.php">
        <iconify-icon icon="mdi:security" class="menu-icon"></iconify-icon>
        <span>Security Settings</span>
    </a>
</li>
            
         
        </ul>
    </div>
</aside>