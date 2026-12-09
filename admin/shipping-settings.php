<?php
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php';

// Create shipping_methods table if it doesn't exist
$conn->query("CREATE TABLE IF NOT EXISTS shipping_methods (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    description TEXT,
    cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    free_shipping_threshold DECIMAL(10,2) DEFAULT NULL,
    estimated_days INT(11) NOT NULL,
    status ENUM('active','inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// Handle form submissions
if ($_POST) {
    if (isset($_POST['add_shipping_method'])) {
        try {
            $name = $conn->real_escape_string($_POST['name']);
            $description = $conn->real_escape_string($_POST['description']);
            $cost = floatval($_POST['cost']);
            $free_shipping_threshold = !empty($_POST['free_shipping_threshold']) ? floatval($_POST['free_shipping_threshold']) : null;
            $estimated_days = intval($_POST['estimated_days']);
            $status = $_POST['status'];
            
            $sql = "INSERT INTO shipping_methods (name, description, cost, free_shipping_threshold, estimated_days, status) 
                    VALUES ('$name', '$description', $cost, " . ($free_shipping_threshold ?: 'NULL') . ", $estimated_days, '$status')";
            
            if ($conn->query($sql)) {
                $success = "Shipping method added successfully!";
            } else {
                throw new Exception('Database error: ' . $conn->error);
            }
        } catch (Exception $e) {
            $error = "Error adding shipping method: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['update_shipping_method'])) {
        try {
            $id = intval($_POST['id']);
            $name = $conn->real_escape_string($_POST['name']);
            $description = $conn->real_escape_string($_POST['description']);
            $cost = floatval($_POST['cost']);
            $free_shipping_threshold = !empty($_POST['free_shipping_threshold']) ? floatval($_POST['free_shipping_threshold']) : null;
            $estimated_days = intval($_POST['estimated_days']);
            $status = $_POST['status'];
            
            $sql = "UPDATE shipping_methods SET 
                    name='$name', 
                    description='$description', 
                    cost=$cost, 
                    free_shipping_threshold=" . ($free_shipping_threshold ?: 'NULL') . ", 
                    estimated_days=$estimated_days, 
                    status='$status' 
                    WHERE id=$id";
            
            if ($conn->query($sql)) {
                $success = "Shipping method updated successfully!";
            } else {
                throw new Exception('Database error: ' . $conn->error);
            }
        } catch (Exception $e) {
            $error = "Error updating shipping method: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['delete_shipping_method'])) {
        try {
            $id = intval($_POST['id']);
            
            if ($conn->query("DELETE FROM shipping_methods WHERE id=$id")) {
                $success = "Shipping method deleted successfully!";
            } else {
                throw new Exception('Database error: ' . $conn->error);
            }
        } catch (Exception $e) {
            $error = "Error deleting shipping method: " . $e->getMessage();
        }
    }
}

// Get shipping methods
$shipping_methods = $conn->query("SELECT * FROM shipping_methods ORDER BY cost ASC");
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-16">
        <h4 class="fw-bold mb-0 text-primary" style="font-size: 1.5rem;">Shipping & Delivery Settings</h4>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addShippingMethodModal">
            <iconify-icon icon="mdi:plus" class="me-1"></iconify-icon>
            Add Shipping Method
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

    <!-- Shipping Methods Table -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Shipping Methods</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Method Name</th>
                            <th>Cost</th>
                            <th>Free Shipping Above</th>
                            <th>Estimated Days</th>
                            <th>Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($method = $shipping_methods->fetch_assoc()): ?>
                        <tr>
                            <td class="ps-3">
                                <div class="fw-bold"><?= htmlspecialchars($method['name']) ?></div>
                                <small class="text-muted"><?= htmlspecialchars($method['description']) ?></small>
                            </td>
                            <td>
                                <span class="fw-bold">$<?= number_format($method['cost'], 2) ?></span>
                            </td>
                            <td>
                                <?php if($method['free_shipping_threshold']): ?>
                                    <span class="text-success">$<?= number_format($method['free_shipping_threshold'], 2) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td><?= $method['estimated_days'] ?> days</td>
                            <td>
                                <span class="badge bg-<?= $method['status'] == 'active' ? 'success' : 'secondary' ?>">
                                    <?= ucfirst($method['status']) ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center gap-1">
                                    <button class="btn btn-sm btn-outline-primary edit-shipping-method" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#editShippingMethodModal"
                                            data-method='<?= htmlspecialchars(json_encode($method), ENT_QUOTES, 'UTF-8') ?>'>
                                        <iconify-icon icon="mdi:pencil"></iconify-icon>
                                    </button>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="id" value="<?= $method['id'] ?>">
                                        <button type="submit" name="delete_shipping_method" class="btn btn-sm btn-outline-danger" 
                                                onclick="return confirm('Are you sure you want to delete this shipping method?')">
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

<!-- Add Shipping Method Modal -->
<div class="modal fade" id="addShippingMethodModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Shipping Method</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Method Name *</label>
                        <input type="text" name="name" class="form-control" required 
                               placeholder="e.g., Standard Shipping">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="2" 
                                  placeholder="Description of this shipping method"></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Cost ($) *</label>
                            <input type="number" name="cost" class="form-control" 
                                   step="0.01" min="0" required placeholder="0.00">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Free Shipping Above ($)</label>
                            <input type="number" name="free_shipping_threshold" class="form-control" 
                                   step="0.01" min="0" placeholder="Optional">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Estimated Days *</label>
                            <input type="number" name="estimated_days" class="form-control" 
                                   min="1" required placeholder="3-5 days">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_shipping_method" class="btn btn-primary">Add Method</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Shipping Method Modal -->
<div class="modal fade" id="editShippingMethodModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Shipping Method</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="id" id="edit_method_id">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Method Name *</label>
                        <input type="text" name="name" class="form-control" required id="edit_method_name">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="2" id="edit_method_description"></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Cost ($) *</label>
                            <input type="number" name="cost" class="form-control" 
                                   step="0.01" min="0" required id="edit_method_cost">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Free Shipping Above ($)</label>
                            <input type="number" name="free_shipping_threshold" class="form-control" 
                                   step="0.01" min="0" id="edit_free_shipping_threshold">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Estimated Days *</label>
                            <input type="number" name="estimated_days" class="form-control" 
                                   min="1" required id="edit_estimated_days">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select" id="edit_method_status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_shipping_method" class="btn btn-primary">Update Method</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Edit shipping method handler
document.addEventListener('DOMContentLoaded', function() {
    const editButtons = document.querySelectorAll('.edit-shipping-method');
    
    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            const method = JSON.parse(this.getAttribute('data-method'));
            
            document.getElementById('edit_method_id').value = method.id;
            document.getElementById('edit_method_name').value = method.name;
            document.getElementById('edit_method_description').value = method.description || '';
            document.getElementById('edit_method_cost').value = method.cost;
            document.getElementById('edit_free_shipping_threshold').value = method.free_shipping_threshold || '';
            document.getElementById('edit_estimated_days').value = method.estimated_days;
            document.getElementById('edit_method_status').value = method.status;
        });
    });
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