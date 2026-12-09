<?php
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php';

// Set timezone to match your location
date_default_timezone_set('Asia/Kolkata');

// Handle form submissions
if ($_POST) {
    if (isset($_POST['add_flash_sale'])) {
        $title = $conn->real_escape_string($_POST['title']);
        $description = $conn->real_escape_string($_POST['description']);
        $discount_type = $_POST['discount_type'];
        $discount_value = $_POST['discount_value'];
        $products = isset($_POST['products']) ? json_encode($_POST['products']) : '[]';
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $status = $_POST['status'];
        
        $sql = "INSERT INTO flash_sales (title, description, discount_type, discount_value, products, start_date, end_date, status, created_by) 
                VALUES ('$title', '$description', '$discount_type', '$discount_value', '$products', '$start_date', '$end_date', '$status', '{$_SESSION['admin_id']}')";
        
        if ($conn->query($sql)) {
            $success = "Flash sale created successfully!";
        } else {
            $error = "Error creating flash sale: " . $conn->error;
        }
    }
    
    if (isset($_POST['update_flash_sale'])) {
        $id = $_POST['id'];
        $title = $conn->real_escape_string($_POST['title']);
        $description = $conn->real_escape_string($_POST['description']);
        $discount_type = $_POST['discount_type'];
        $discount_value = $_POST['discount_value'];
        $products = isset($_POST['products']) ? json_encode($_POST['products']) : '[]';
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $status = $_POST['status'];
        
        $sql = "UPDATE flash_sales SET title='$title', description='$description', discount_type='$discount_type', 
                discount_value='$discount_value', products='$products', start_date='$start_date', end_date='$end_date', 
                status='$status' WHERE id='$id'";
        
        if ($conn->query($sql)) {
            $success = "Flash sale updated successfully!";
        } else {
            $error = "Error updating flash sale: " . $conn->error;
        }
    }
    
    if (isset($_POST['delete_flash_sale'])) {
        $id = $_POST['id'];
        if ($conn->query("DELETE FROM flash_sales WHERE id='$id'")) {
            $success = "Flash sale deleted successfully!";
        } else {
            $error = "Error deleting flash sale: " . $conn->error;
        }
    }
}

// Get all flash sales
$flash_sales_result = $conn->query("SELECT fs.*, a.name as created_by_name 
                            FROM flash_sales fs 
                            LEFT JOIN admin_users a ON fs.created_by = a.id 
                            ORDER BY fs.created_at DESC");

$flash_sales_data = [];
while($sale = $flash_sales_result->fetch_assoc()) {
    $flash_sales_data[] = $sale;
}

// Get active products for selection
$products_result = $conn->query("SELECT id, name, price FROM products WHERE status='active'");
$all_products = [];
while($product = $products_result->fetch_assoc()) {
    $all_products[] = $product;
}
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-16">
        <h4 class="fw-bold mb-0 text-primary" style="font-size: 1.5rem;">Flash Sales Management</h4>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addFlashSaleModal">
            <iconify-icon icon="mdi:lightning-bolt" class="me-1"></iconify-icon>
            Create Flash Sale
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

    <!-- Flash Sales Statistics -->
    <div class="row mb-16">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-primary" style="font-size: 1.4rem; font-weight: 600;">
                        <?= count($flash_sales_data) ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Total Sales</div>
                    <iconify-icon icon="mdi:lightning-bolt-outline" class="text-primary opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-success" style="font-size: 1.4rem; font-weight: 600;">
                        <?php 
                        $current_time = time();
                        $active_count = 0;
                        foreach($flash_sales_data as $sale) {
                            $start_timestamp = strtotime($sale['start_date']);
                            $end_timestamp = strtotime($sale['end_date']);
                            if ($current_time >= $start_timestamp && $current_time <= $end_timestamp) {
                                $active_count++;
                            }
                        }
                        echo $active_count;
                        ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Active Now</div>
                    <iconify-icon icon="mdi:play-circle-outline" class="text-success opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-warning" style="font-size: 1.4rem; font-weight: 600;">
                        <?php 
                        $current_time = time();
                        $upcoming_count = 0;
                        foreach($flash_sales_data as $sale) {
                            $start_timestamp = strtotime($sale['start_date']);
                            if ($current_time < $start_timestamp) {
                                $upcoming_count++;
                            }
                        }
                        echo $upcoming_count;
                        ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Upcoming</div>
                    <iconify-icon icon="mdi:clock-outline" class="text-warning opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card border h-100" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="card-body text-center p-3">
                    <div class="stat-number text-info" style="font-size: 1.4rem; font-weight: 600;">
                        <?php 
                        $current_time = time();
                        $expired_count = 0;
                        foreach($flash_sales_data as $sale) {
                            $end_timestamp = strtotime($sale['end_date']);
                            if ($current_time > $end_timestamp) {
                                $expired_count++;
                            }
                        }
                        echo $expired_count;
                        ?>
                    </div>
                    <div class="stat-label text-muted" style="font-size: 0.8rem;">Expired</div>
                    <iconify-icon icon="mdi:timer-off-outline" class="text-info opacity-50" style="font-size: 1.5rem;"></iconify-icon>
                </div>
            </div>
        </div>
    </div>

    <!-- Flash Sales Table -->
    <div class="card" style="border: 1px solid #e2e8f0; border-radius: 10px;">
        <div class="card-header bg-transparent border-bottom-0 py-3">
            <h6 class="fw-semibold mb-0" style="font-size: 0.9rem;">All Flash Sales</h6>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3" style="font-size: 0.8rem;">Title</th>
                            <th style="font-size: 0.8rem;">Discount</th>
                            <th class="text-center" style="font-size: 0.8rem;">Products</th>
                            <th class="text-center" style="font-size: 0.8rem;">Duration</th>
                            <th class="text-center" style="font-size: 0.8rem;">Status</th>
                            <th class="text-center" style="font-size: 0.8rem;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $current_time = time();
                        foreach($flash_sales_data as $sale): 
                            $products_count = $sale['products'] && $sale['products'] != '[]' ? count(json_decode($sale['products'], true)) : 0;
                            
                            $start_timestamp = strtotime($sale['start_date']);
                            $end_timestamp = strtotime($sale['end_date']);
                            
                            if ($current_time < $start_timestamp) {
                                $status_class = 'warning';
                                $status_text = 'Upcoming';
                            } elseif ($current_time > $end_timestamp) {
                                $status_class = 'secondary';
                                $status_text = 'Expired';
                            } else {
                                $status_class = 'success';
                                $status_text = 'Active';
                            }
                        ?>
                        <tr>
                            <td class="ps-3">
                                <div class="fw-bold" style="font-size: 0.9rem;"><?= htmlspecialchars($sale['title']) ?></div>
                                <small class="text-muted" style="font-size: 0.7rem;"><?= htmlspecialchars($sale['description']) ?></small>
                            </td>
                            <td style="font-size: 0.8rem;">
                                <?php if($sale['discount_type'] == 'percentage'): ?>
                                    <span class="fw-bold text-danger"><?= $sale['discount_value'] ?>% OFF</span>
                                <?php else: ?>
                                    <span class="fw-bold text-danger">$<?= $sale['discount_value'] ?> OFF</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center" style="font-size: 0.8rem;">
                                <span class="badge bg-primary"><?= $products_count ?> products</span>
                            </td>
                            <td class="text-center" style="font-size: 0.8rem;">
                                <div><?= date('M j, g:i A', strtotime($sale['start_date'])) ?></div>
                                <div class="text-muted" style="font-size: 0.7rem;">to <?= date('M j, g:i A', strtotime($sale['end_date'])) ?></div>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-<?= $status_class ?>" style="font-size: 0.7rem;">
                                    <?= $status_text ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center gap-1">
                                    <button class="btn btn-sm btn-outline-primary edit-flash-sale" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#editFlashSaleModal"
                                            data-id="<?= $sale['id'] ?>"
                                            data-title="<?= htmlspecialchars($sale['title']) ?>"
                                            data-description="<?= htmlspecialchars($sale['description']) ?>"
                                            data-discount-type="<?= $sale['discount_type'] ?>"
                                            data-discount-value="<?= $sale['discount_value'] ?>"
                                            data-status="<?= $sale['status'] ?>"
                                            data-start-date="<?= date('Y-m-d\TH:i', strtotime($sale['start_date'])) ?>"
                                            data-end-date="<?= date('Y-m-d\TH:i', strtotime($sale['end_date'])) ?>"
                                            data-products='<?= $sale['products'] ?>'>
                                        <iconify-icon icon="mdi:pencil"></iconify-icon>
                                    </button>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="id" value="<?= $sale['id'] ?>">
                                        <button type="submit" name="delete_flash_sale" class="btn btn-sm btn-outline-danger" 
                                                onclick="return confirm('Are you sure you want to delete this flash sale?')">
                                            <iconify-icon icon="mdi:delete"></iconify-icon>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Flash Sale Modal -->
<div class="modal fade" id="addFlashSaleModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create Flash Sale</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Sale Title *</label>
                            <input type="text" name="title" class="form-control" required 
                                   placeholder="e.g., Cartoon Line Launch Sale">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Discount Type *</label>
                            <select name="discount_type" class="form-select" required>
                                <option value="percentage">Percentage</option>
                                <option value="fixed">Fixed Amount</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Discount Value *</label>
                            <input type="number" name="discount_value" class="form-control" 
                                   step="0.01" min="0.01" required placeholder="e.g., 20">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="upcoming">Upcoming</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Start Date & Time *</label>
                            <input type="datetime-local" name="start_date" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">End Date & Time *</label>
                            <input type="datetime-local" name="end_date" class="form-control" required>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3" 
                                      placeholder="Describe this flash sale..."></textarea>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Select Products</label>
                            <div class="border rounded p-3" style="max-height: 200px; overflow-y: auto;">
                                <?php foreach($all_products as $product): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="products[]" 
                                           value="<?= $product['id'] ?>" id="product_<?= $product['id'] ?>">
                                    <label class="form-check-label" for="product_<?= $product['id'] ?>">
                                        <?= htmlspecialchars($product['name']) ?> - $<?= $product['price'] ?>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_flash_sale" class="btn btn-primary">Create Flash Sale</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Flash Sale Modal -->
<div class="modal fade" id="editFlashSaleModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Flash Sale</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="id" id="edit_sale_id">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Sale Title *</label>
                            <input type="text" name="title" class="form-control" required id="edit_title">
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
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select" id="edit_status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="upcoming">Upcoming</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Start Date & Time *</label>
                            <input type="datetime-local" name="start_date" class="form-control" required id="edit_start_date">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">End Date & Time *</label>
                            <input type="datetime-local" name="end_date" class="form-control" required id="edit_end_date">
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3" id="edit_description"></textarea>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Select Products</label>
                            <div class="border rounded p-3" style="max-height: 200px; overflow-y: auto;" id="edit_products_container">
                                <?php foreach($all_products as $product): ?>
                                <div class="form-check">
                                    <input class="form-check-input product-checkbox" type="checkbox" name="products[]" 
                                           value="<?= $product['id'] ?>" id="edit_product_<?= $product['id'] ?>">
                                    <label class="form-check-label" for="edit_product_<?= $product['id'] ?>">
                                        <?= htmlspecialchars($product['name']) ?> - $<?= $product['price'] ?>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_flash_sale" class="btn btn-primary">Update Flash Sale</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const editButtons = document.querySelectorAll('.edit-flash-sale');
    const editModal = document.getElementById('editFlashSaleModal');
    
    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            // Get all data attributes
            const saleId = this.getAttribute('data-id');
            const title = this.getAttribute('data-title');
            const description = this.getAttribute('data-description');
            const discountType = this.getAttribute('data-discount-type');
            const discountValue = this.getAttribute('data-discount-value');
            const status = this.getAttribute('data-status');
            const startDate = this.getAttribute('data-start-date');
            const endDate = this.getAttribute('data-end-date');
            const productsJson = this.getAttribute('data-products');
            
            console.log('Loading sale data:', {
                saleId, title, discountType, discountValue, status, startDate, endDate
            });
            
            // Set form values
            document.getElementById('edit_sale_id').value = saleId;
            document.getElementById('edit_title').value = title;
            document.getElementById('edit_description').value = description;
            document.getElementById('edit_discount_type').value = discountType;
            document.getElementById('edit_discount_value').value = discountValue;
            document.getElementById('edit_status').value = status;
            document.getElementById('edit_start_date').value = startDate;
            document.getElementById('edit_end_date').value = endDate;
            
            // Handle products
            let selectedProducts = [];
            try {
                if (productsJson && productsJson !== '[]') {
                    selectedProducts = JSON.parse(productsJson);
                }
            } catch (e) {
                console.error('Error parsing products JSON:', e);
            }
            
            console.log('Selected products:', selectedProducts);
            
            // Reset all checkboxes
            const checkboxes = document.querySelectorAll('.product-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = false;
            });
            
            // Check selected products
            selectedProducts.forEach(productId => {
                const checkbox = document.getElementById('edit_product_' + productId);
                if (checkbox) {
                    checkbox.checked = true;
                }
            });
        });
    });
    
    // Debug modal show event
    if (editModal) {
        editModal.addEventListener('show.bs.modal', function() {
            console.log('Edit modal opened');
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