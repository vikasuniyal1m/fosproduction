<?php
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php';

// Set timezone to match your location
date_default_timezone_set('Asia/Kolkata');

// Handle form submissions
if ($_POST) {
    if (isset($_POST['add_coupon'])) {
        $code = $conn->real_escape_string(strtoupper(trim($_POST['code'])));
        $description = $conn->real_escape_string($_POST['description']);
        $discount_type = $_POST['discount_type'];
        $discount_value = $_POST['discount_value'];
        $min_order_amount = $_POST['min_order_amount'] ?? 0;
        $max_discount_amount = $_POST['max_discount_amount'] ?? 0;
        $usage_limit = $_POST['usage_limit'] ?: NULL;
        $valid_from = $_POST['valid_from'];
        $valid_until = $_POST['valid_until'];
        $status = $_POST['status'];
        
        // Check if coupon code already exists
        $check_sql = "SELECT id FROM coupons WHERE code = '$code'";
        $check_result = $conn->query($check_sql);
        
        if ($check_result->num_rows > 0) {
            $error = "Coupon code '$code' already exists. Please use a different code.";
        } else {
            // Insert new coupon
            $sql = "INSERT INTO coupons (code, description, discount_type, discount_value, min_order_amount, max_discount_amount, usage_limit, valid_from, valid_until, status) 
                     VALUES ('$code', '$description', '$discount_type', '$discount_value', '$min_order_amount', '$max_discount_amount', '$usage_limit', '$valid_from', '$valid_until', '$status')";
            
            if ($conn->query($sql)) {
                $success = "Coupon created successfully!";
            } else {
                $error = "Error creating coupon: " . $conn->error;
            }
        }
    }
    
    if (isset($_POST['update_coupon'])) {
        $id = $_POST['id'];
        $description = $conn->real_escape_string($_POST['description']);
        $discount_type = $_POST['discount_type'];
        $discount_value = $_POST['discount_value'];
        $min_order_amount = $_POST['min_order_amount'] ?? 0;
        $max_discount_amount = $_POST['max_discount_amount'] ?? 0;
        $usage_limit = $_POST['usage_limit'] ?: NULL;
        $valid_from = $_POST['valid_from'];
        $valid_until = $_POST['valid_until'];
        $status = $_POST['status'];
        
        $sql = "UPDATE coupons SET description='$description', discount_type='$discount_type', discount_value='$discount_value', 
                     min_order_amount='$min_order_amount', max_discount_amount='$max_discount_amount', usage_limit='$usage_limit',
                     valid_from='$valid_from', valid_until='$valid_until', status='$status' WHERE id='$id'";
        
        if ($conn->query($sql)) {
            $success = "Coupon updated successfully!";
        } else {
            $error = "Error updating coupon: " . $conn->error;
        }
    }
    
    if (isset($_POST['delete_coupon'])) {
        $id = $_POST['id'];
        if ($conn->query("DELETE FROM coupons WHERE id='$id'")) {
            $success = "Coupon deleted successfully!";
        } else {
            $error = "Error deleting coupon: " . $conn->error;
        }
    }
}

// Get all coupons
$coupons = $conn->query("SELECT * FROM coupons ORDER BY created_at DESC");
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-16">
        <h4 class="fw-bold mb-0 text-primary" style="font-size: 1.5rem;">Coupons Management</h4>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addCouponModal">
            <iconify-icon icon="mdi:plus" class="me-1"></iconify-icon>
            Add New Coupon
        </button>
    </div>

    <?php if(isset($success)): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?= $success ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if(isset($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <?= $error ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- Coupons Statistics -->
    <div class="row mb-16">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-primary" style="font-size: 1.4rem; font-weight: 600;">
                        <?= $coupons->num_rows ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Total Coupons</div>
                    <iconify-icon icon="mdi:tag-outline" class="text-primary opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-success" style="font-size: 1.4rem; font-weight: 600;">
                        <?php 
                        $current_time = date('Y-m-d H:i:s');
                        $active_count = $conn->query("SELECT COUNT(*) FROM coupons WHERE status='active' AND valid_until >= '$current_time'")->fetch_row()[0];
                        echo $active_count;
                        ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Active Coupons</div>
                    <iconify-icon icon="mdi:check-circle-outline" class="text-success opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-warning" style="font-size: 1.4rem; font-weight: 600;">
                        <?php 
                        $current_time = date('Y-m-d H:i:s');
                        $expired_count = $conn->query("SELECT COUNT(*) FROM coupons WHERE status='active' AND valid_until < '$current_time'")->fetch_row()[0];
                        echo $expired_count;
                        ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Expired Coupons</div>
                    <iconify-icon icon="mdi:clock-alert-outline" class="text-warning opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-info" style="font-size: 1.4rem; font-weight: 600;">
                        <?= $conn->query("SELECT COALESCE(SUM(used_count), 0) FROM coupons")->fetch_row()[0] ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Total Uses</div>
                    <iconify-icon icon="mdi:shopping-outline" class="text-info opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
    </div>

    <!-- Coupons Table -->
    <div class="card" style="border: 1px solid #e2e8f0; border-radius: 10px;">
        <div class="card-header bg-transparent border-bottom-0 py-3">
            <h6 class="fw-semibold mb-0" style="font-size: 0.9rem;">All Coupons</h6>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3" style="font-size: 0.8rem;">Code</th>
                            <th style="font-size: 0.8rem;">Description</th>
                            <th class="text-center" style="font-size: 0.8rem;">Discount</th>
                            <th class="text-center" style="font-size: 0.8rem;">Usage</th>
                            <th class="text-center" style="font-size: 0.8rem;">Validity</th>
                            <th class="text-center" style="font-size: 0.8rem;">Status</th>
                            <th class="text-center" style="font-size: 0.8rem;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $current_time = time();
                        while($coupon = $coupons->fetch_assoc()): 
                            $is_expired = strtotime($coupon['valid_until']) < $current_time;
                            $status_class = $coupon['status'] == 'active' && !$is_expired ? 'success' : 'danger';
                            $usage_display = $coupon['usage_limit'] ? $coupon['used_count'] . '/' . $coupon['usage_limit'] : $coupon['used_count'] . '/∞';
                        ?>
                        <tr>
                            <td class="ps-3">
                                <div class="fw-bold text-primary" style="font-size: 0.9rem;"><?= $coupon['code'] ?></div>
                            </td>
                            <td style="font-size: 0.8rem;"><?= $coupon['description'] ?></td>
                            <td class="text-center" style="font-size: 0.8rem;">
                                <?php if($coupon['discount_type'] == 'percentage'): ?>
                                    <span class="fw-bold text-danger"><?= $coupon['discount_value'] ?>% OFF</span>
                                <?php else: ?>
                                    <span class="fw-bold text-danger">$<?= $coupon['discount_value'] ?> OFF</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center" style="font-size: 0.8rem;">
                                <span class="badge bg-primary"><?= $usage_display ?></span>
                            </td>
                            <td class="text-center" style="font-size: 0.8rem;">
                                <div><?= date('M j, g:i A', strtotime($coupon['valid_from'])) ?></div>
                                <div class="text-muted" style="font-size: 0.7rem;">to <?= date('M j, g:i A', strtotime($coupon['valid_until'])) ?></div>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-<?= $status_class ?>" style="font-size: 0.7rem;">
                                    <?= $is_expired ? 'Expired' : ucfirst($coupon['status']) ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center gap-1">
                                    <button class="btn btn-sm btn-outline-primary edit-coupon" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#editCouponModal"
                                            data-coupon='<?= json_encode($coupon) ?>'>
                                        <iconify-icon icon="mdi:pencil"></iconify-icon>
                                    </button>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="id" value="<?= $coupon['id'] ?>">
                                        <button type="submit" name="delete_coupon" class="btn btn-sm btn-outline-danger" 
                                                onclick="return confirm('Are you sure you want to delete this coupon?')">
                                            <iconify-icon icon="mdi:delete"></iconify-icon>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Coupon Modal -->
<div class="modal fade" id="addCouponModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Coupon</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="addCouponForm">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Coupon Code *</label>
                            <input type="text" name="code" class="form-control" required 
                                   placeholder="e.g., NEWCARTOON20" id="coupon_code"
                                   oninput="this.value = this.value.toUpperCase()">
                            <div class="form-text">Code will be automatically converted to uppercase</div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Discount Type *</label>
                            <select name="discount_type" class="form-select" required id="discount_type">
                                <option value="percentage">Percentage</option>
                                <option value="fixed">Fixed Amount</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Discount Value *</label>
                            <input type="number" name="discount_value" class="form-control" 
                                   step="0.01" min="0.01" required id="discount_value">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Minimum Order Amount</label>
                            <input type="number" name="min_order_amount" class="form-control" 
                                   step="0.01" min="0" value="0" id="min_order_amount">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Max Discount Amount</label>
                            <input type="number" name="max_discount_amount" class="form-control" 
                                   step="0.01" min="0" value="0" id="max_discount_amount">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Usage Limit</label>
                            <input type="number" name="usage_limit" class="form-control" 
                                   min="1" placeholder="Leave empty for unlimited" id="usage_limit">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Valid From *</label>
                            <input type="datetime-local" name="valid_from" class="form-control" required id="valid_from">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Valid Until *</label>
                            <input type="datetime-local" name="valid_until" class="form-control" required id="valid_until">
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3" 
                                      placeholder="Describe the purpose of this coupon..." id="description"></textarea>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select" id="status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_coupon" class="btn btn-primary">Create Coupon</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Coupon Modal -->
<div class="modal fade" id="editCouponModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Coupon</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="id" id="edit_coupon_id">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Coupon Code</label>
                            <input type="text" class="form-control" id="edit_coupon_code" readonly>
                            <small class="text-muted">Coupon code cannot be changed</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Discount Type *</label>
                            <select name="discount_type" class="form-select" required id="edit_discount_type">
                                <option value="percentage">Percentage</option>
                                <option value="fixed">Fixed Amount</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Discount Value *</label>
                            <input type="number" name="discount_value" class="form-control" 
                                   step="0.01" min="0.01" required id="edit_discount_value">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Minimum Order Amount</label>
                            <input type="number" name="min_order_amount" class="form-control" 
                                   step="0.01" min="0" id="edit_min_order_amount">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Max Discount Amount</label>
                            <input type="number" name="max_discount_amount" class="form-control" 
                                   step="0.01" min="0" id="edit_max_discount_amount">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Usage Limit</label>
                            <input type="number" name="usage_limit" class="form-control" 
                                   min="1" id="edit_usage_limit" placeholder="Leave empty for unlimited">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Valid From *</label>
                            <input type="datetime-local" name="valid_from" class="form-control" required id="edit_valid_from">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Valid Until *</label>
                            <input type="datetime-local" name="valid_until" class="form-control" required id="edit_valid_until">
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3" 
                                      id="edit_description"></textarea>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select" id="edit_status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_coupon" class="btn btn-primary">Update Coupon</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const editButtons = document.querySelectorAll('.edit-coupon');
    
    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            const coupon = JSON.parse(this.getAttribute('data-coupon'));
            
            // Set form values
            document.getElementById('edit_coupon_id').value = coupon.id;
            document.getElementById('edit_coupon_code').value = coupon.code;
            document.getElementById('edit_description').value = coupon.description || '';
            document.getElementById('edit_discount_type').value = coupon.discount_type;
            document.getElementById('edit_discount_value').value = coupon.discount_value;
            document.getElementById('edit_min_order_amount').value = coupon.min_order_amount || '';
            document.getElementById('edit_max_discount_amount').value = coupon.max_discount_amount || '';
            document.getElementById('edit_usage_limit').value = coupon.usage_limit || '';
            document.getElementById('edit_status').value = coupon.status;
            
            // Format datetime for datetime-local input
            const formatDateTimeForInput = (datetime) => {
                if (!datetime) return '';
                const date = new Date(datetime);
                return date.toISOString().slice(0, 16);
            };
            
            document.getElementById('edit_valid_from').value = formatDateTimeForInput(coupon.valid_from);
            document.getElementById('edit_valid_until').value = formatDateTimeForInput(coupon.valid_until);
        });
    });

    // Auto-uppercase coupon code input
    const couponCodeInput = document.getElementById('coupon_code');
    if (couponCodeInput) {
        couponCodeInput.addEventListener('input', function() {
            this.value = this.value.toUpperCase();
        });
    }
});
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
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>