<?php
include './includes/admin-auth.php';
include './includes/db.php';
include './partials/layouts/layoutTop.php';

// Create delivery_partners table if it doesn't exist
$conn->query("CREATE TABLE IF NOT EXISTS delivery_partners (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    contact_person VARCHAR(255),
    email VARCHAR(255),
    phone VARCHAR(20),
    api_key VARCHAR(255),
    api_secret VARCHAR(255),
    status ENUM('active','inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// Handle form submissions
if ($_POST) {
    if (isset($_POST['add_delivery_partner'])) {
        try {
            $name = $conn->real_escape_string($_POST['name']);
            $contact_person = $conn->real_escape_string($_POST['contact_person']);
            $email = $conn->real_escape_string($_POST['email']);
            $phone = $conn->real_escape_string($_POST['phone']);
            $api_key = $conn->real_escape_string($_POST['api_key']);
            $api_secret = $conn->real_escape_string($_POST['api_secret']);
            $status = $_POST['status'];
            
            $sql = "INSERT INTO delivery_partners (name, contact_person, email, phone, api_key, api_secret, status) 
                    VALUES ('$name', '$contact_person', '$email', '$phone', '$api_key', '$api_secret', '$status')";
            
            if ($conn->query($sql)) {
                $success = "Delivery partner added successfully!";
            } else {
                throw new Exception('Database error: ' . $conn->error);
            }
        } catch (Exception $e) {
            $error = "Error adding delivery partner: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['update_delivery_partner'])) {
        try {
            $id = intval($_POST['id']);
            $name = $conn->real_escape_string($_POST['name']);
            $contact_person = $conn->real_escape_string($_POST['contact_person']);
            $email = $conn->real_escape_string($_POST['email']);
            $phone = $conn->real_escape_string($_POST['phone']);
            $api_key = $conn->real_escape_string($_POST['api_key']);
            $api_secret = $conn->real_escape_string($_POST['api_secret']);
            $status = $_POST['status'];
            
            $sql = "UPDATE delivery_partners SET 
                    name='$name', 
                    contact_person='$contact_person', 
                    email='$email', 
                    phone='$phone', 
                    api_key='$api_key', 
                    api_secret='$api_secret', 
                    status='$status' 
                    WHERE id=$id";
            
            if ($conn->query($sql)) {
                $success = "Delivery partner updated successfully!";
            } else {
                throw new Exception('Database error: ' . $conn->error);
            }
        } catch (Exception $e) {
            $error = "Error updating delivery partner: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['delete_delivery_partner'])) {
        try {
            $id = intval($_POST['id']);
            
            if ($conn->query("DELETE FROM delivery_partners WHERE id=$id")) {
                $success = "Delivery partner deleted successfully!";
            } else {
                throw new Exception('Database error: ' . $conn->error);
            }
        } catch (Exception $e) {
            $error = "Error deleting delivery partner: " . $e->getMessage();
        }
    }
}

// Get delivery partners
$delivery_partners = $conn->query("SELECT * FROM delivery_partners ORDER BY name ASC");
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-16">
        <h4 class="fw-bold mb-0 text-primary" style="font-size: 1.5rem;">Delivery Partners</h4>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addDeliveryPartnerModal">
            <iconify-icon icon="mdi:plus" class="me-1"></iconify-icon>
            Add Delivery Partner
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

    <!-- Delivery Partners Table -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Delivery Partners</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Partner Name</th>
                            <th>Contact Person</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($partner = $delivery_partners->fetch_assoc()): ?>
                        <tr>
                            <td class="ps-3">
                                <div class="fw-bold"><?= htmlspecialchars($partner['name']) ?></div>
                            </td>
                            <td><?= htmlspecialchars($partner['contact_person']) ?></td>
                            <td><?= htmlspecialchars($partner['email']) ?></td>
                            <td><?= htmlspecialchars($partner['phone']) ?></td>
                            <td>
                                <span class="badge bg-<?= $partner['status'] == 'active' ? 'success' : 'secondary' ?>">
                                    <?= ucfirst($partner['status']) ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center gap-1">
                                    <button class="btn btn-sm btn-outline-primary edit-delivery-partner" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#editDeliveryPartnerModal"
                                            data-partner='<?= htmlspecialchars(json_encode($partner), ENT_QUOTES, 'UTF-8') ?>'>
                                        <iconify-icon icon="mdi:pencil"></iconify-icon>
                                    </button>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="id" value="<?= $partner['id'] ?>">
                                        <button type="submit" name="delete_delivery_partner" class="btn btn-sm btn-outline-danger" 
                                                onclick="return confirm('Are you sure you want to delete this delivery partner?')">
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

<!-- Add Delivery Partner Modal -->
<div class="modal fade" id="addDeliveryPartnerModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Delivery Partner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Partner Name *</label>
                        <input type="text" name="name" class="form-control" required 
                               placeholder="e.g., FedEx, UPS, DHL">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Contact Person</label>
                        <input type="text" name="contact_person" class="form-control" 
                               placeholder="Contact person name">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" 
                               placeholder="contact@company.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone</label>
                        <input type="text" name="phone" class="form-control" 
                               placeholder="+1234567890">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">API Key</label>
                        <input type="text" name="api_key" class="form-control" 
                               placeholder="API key for integration">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">API Secret</label>
                        <input type="password" name="api_secret" class="form-control" 
                               placeholder="API secret key">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_delivery_partner" class="btn btn-primary">Add Partner</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Delivery Partner Modal -->
<div class="modal fade" id="editDeliveryPartnerModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Delivery Partner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="id" id="edit_partner_id">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Partner Name *</label>
                        <input type="text" name="name" class="form-control" required id="edit_partner_name">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Contact Person</label>
                        <input type="text" name="contact_person" class="form-control" id="edit_contact_person">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" id="edit_partner_email">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone</label>
                        <input type="text" name="phone" class="form-control" id="edit_partner_phone">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">API Key</label>
                        <input type="text" name="api_key" class="form-control" id="edit_api_key">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">API Secret</label>
                        <input type="password" name="api_secret" class="form-control" id="edit_api_secret" placeholder="Leave blank to keep current">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select" id="edit_partner_status">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_delivery_partner" class="btn btn-primary">Update Partner</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Edit delivery partner handler
document.addEventListener('DOMContentLoaded', function() {
    const editButtons = document.querySelectorAll('.edit-delivery-partner');
    
    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            const partner = JSON.parse(this.getAttribute('data-partner'));
            
            document.getElementById('edit_partner_id').value = partner.id;
            document.getElementById('edit_partner_name').value = partner.name;
            document.getElementById('edit_contact_person').value = partner.contact_person || '';
            document.getElementById('edit_partner_email').value = partner.email || '';
            document.getElementById('edit_partner_phone').value = partner.phone || '';
            document.getElementById('edit_api_key').value = partner.api_key || '';
            document.getElementById('edit_partner_status').value = partner.status;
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