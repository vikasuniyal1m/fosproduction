<?php
// Start session and include files at the very top
include './includes/admin-auth.php';
include './includes/db.php';

// Check permissions - Only admin and super_admin can access settings
if (!hasRole('admin')) {
    header("Location: unauthorized.php");
    exit;
}

// Now include the layout top
include './partials/layouts/layoutTop.php';

// Handle form submissions
if ($_POST) {
    // CSRF protection
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error = "Security token validation failed. Please try again.";
    } else {
        if (isset($_POST['update_general_settings'])) {
            try {
                $site_name = $conn->real_escape_string($_POST['site_name']);
                $site_email = $conn->real_escape_string($_POST['site_email']);
                $site_phone = $conn->real_escape_string($_POST['site_phone']);
                $site_address = $conn->real_escape_string($_POST['site_address']);
                $currency = $conn->real_escape_string($_POST['currency']);
                $currency_symbol = $conn->real_escape_string($_POST['currency_symbol']);
                
                // Update settings in database
                $settings = [
                    'site_name' => $site_name,
                    'site_email' => $site_email,
                    'site_phone' => $site_phone,
                    'site_address' => $site_address,
                    'currency' => $currency,
                    'currency_symbol' => $currency_symbol
                ];
                
                // Check if updated_by column exists
                $column_check = $conn->query("SHOW COLUMNS FROM settings LIKE 'updated_by'");
                $has_updated_by = $column_check->num_rows > 0;
                
                foreach ($settings as $key => $value) {
                    if ($has_updated_by) {
                        // With updated_by column
                        $stmt = $conn->prepare("INSERT INTO settings (key_name, key_value, updated_by) VALUES (?, ?, ?) 
                                             ON DUPLICATE KEY UPDATE key_value = ?, updated_by = ?, updated_at = NOW()");
                        $stmt->bind_param("ssiss", $key, $value, $_SESSION['admin_id'], $value, $_SESSION['admin_id']);
                    } else {
                        // Without updated_by column
                        $stmt = $conn->prepare("INSERT INTO settings (key_name, key_value) VALUES (?, ?) 
                                             ON DUPLICATE KEY UPDATE key_value = ?, updated_at = NOW()");
                        $stmt->bind_param("sss", $key, $value, $value);
                    }
                    $stmt->execute();
                }
                
                // Log the activity
                logAdminActivity("Updated general settings");
                
                $success = "General settings updated successfully!";
            } catch (Exception $e) {
                $error = "Error updating settings: " . $e->getMessage();
            }
        }
        
        if (isset($_POST['update_tax_settings'])) {
            try {
                $tax_rate = floatval($_POST['tax_rate']);
                $tax_type = $conn->real_escape_string($_POST['tax_type']);
                $tax_inclusive = isset($_POST['tax_inclusive']) ? 1 : 0;
                
                // Check if updated_by column exists
                $column_check = $conn->query("SHOW COLUMNS FROM settings LIKE 'updated_by'");
                $has_updated_by = $column_check->num_rows > 0;
                
                if ($has_updated_by) {
                    $conn->query("INSERT INTO settings (key_name, key_value, updated_by) VALUES ('tax_rate', '$tax_rate', '{$_SESSION['admin_id']}') 
                                 ON DUPLICATE KEY UPDATE key_value = '$tax_rate', updated_by = '{$_SESSION['admin_id']}', updated_at = NOW()");
                    $conn->query("INSERT INTO settings (key_name, key_value, updated_by) VALUES ('tax_type', '$tax_type', '{$_SESSION['admin_id']}') 
                                 ON DUPLICATE KEY UPDATE key_value = '$tax_type', updated_by = '{$_SESSION['admin_id']}', updated_at = NOW()");
                    $conn->query("INSERT INTO settings (key_name, key_value, updated_by) VALUES ('tax_inclusive', '$tax_inclusive', '{$_SESSION['admin_id']}') 
                                 ON DUPLICATE KEY UPDATE key_value = '$tax_inclusive', updated_by = '{$_SESSION['admin_id']}', updated_at = NOW()");
                } else {
                    $conn->query("INSERT INTO settings (key_name, key_value) VALUES ('tax_rate', '$tax_rate') 
                                 ON DUPLICATE KEY UPDATE key_value = '$tax_rate', updated_at = NOW()");
                    $conn->query("INSERT INTO settings (key_name, key_value) VALUES ('tax_type', '$tax_type') 
                                 ON DUPLICATE KEY UPDATE key_value = '$tax_type', updated_at = NOW()");
                    $conn->query("INSERT INTO settings (key_name, key_value) VALUES ('tax_inclusive', '$tax_inclusive') 
                                 ON DUPLICATE KEY UPDATE key_value = '$tax_inclusive', updated_at = NOW()");
                }
                
                // Log the activity
                logAdminActivity("Updated tax settings");
                
                $success = "Tax settings updated successfully!";
            } catch (Exception $e) {
                $error = "Error updating tax settings: " . $e->getMessage();
            }
        }
    }
}

// Get current settings
$settings_result = $conn->query("SELECT key_name, key_value FROM settings");
$settings = [];
while ($row = $settings_result->fetch_assoc()) {
    $settings[$row['key_name']] = $row['key_value'];
}

// Default values
$default_settings = [
    'site_name' => 'Ecommerce Store',
    'site_email' => 'admin@store.com',
    'site_phone' => '+1234567890',
    'site_address' => 'Your Store Address',
    'currency' => 'USD',
    'currency_symbol' => '$',
    'tax_rate' => '0',
    'tax_type' => 'percentage',
    'tax_inclusive' => '0'
];

foreach ($default_settings as $key => $value) {
    if (!isset($settings[$key])) {
        $settings[$key] = $value;
    }
}
?>

<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-16">
        <h4 class="fw-bold mb-0 text-primary" style="font-size: 1.5rem;">Settings & Configuration</h4>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-<?php 
                echo match($_SESSION['admin_role']) {
                    'super_admin' => 'danger',
                    'admin' => 'warning',
                    'manager' => 'info',
                    'vendor' => 'success',
                    'support' => 'secondary',
                    default => 'light'
                };
            ?>">
                <?= ucfirst(str_replace('_', ' ', $_SESSION['admin_role'])) ?>
            </span>
        </div>
    </div>

    <?php if(isset($success)): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?= htmlspecialchars($success) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if(isset($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="row">
        <!-- Sidebar Navigation -->
        <div class="col-lg-3 mb-4">
            <div class="card">
                <div class="card-body p-0">
                    <div class="list-group list-group-flush">
                        <a href="#general" class="list-group-item list-group-item-action active" data-bs-toggle="tab">
                            <iconify-icon icon="mdi:cog-outline" class="me-2"></iconify-icon>
                            General Settings
                        </a>
                        <a href="#tax" class="list-group-item list-group-item-action" data-bs-toggle="tab">
                            <iconify-icon icon="mdi:percent-outline" class="me-2"></iconify-icon>
                            Tax Configuration
                        </a>
                        <?php if (hasRole('admin')): ?>
                        <a href="shipping-settings.php" class="list-group-item list-group-item-action">
                            <iconify-icon icon="mdi:truck-delivery-outline" class="me-2"></iconify-icon>
                            Shipping & Delivery
                        </a>
                        <a href="delivery-partners.php" class="list-group-item list-group-item-action">
                           <iconify-icon icon="mdi:truck-delivery-outline" class="menu-icon"></iconify-icon>
                            Delivery Partners
                        </a>
                        <a href="security-settings.php" class="list-group-item list-group-item-action">
                            <iconify-icon icon="mdi:security" class="me-2"></iconify-icon>
                            Security
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="col-lg-9">
            <div class="tab-content">
                <!-- General Settings Tab -->
                <div class="tab-pane fade show active" id="general">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">General Settings</h5>
                            <?php if (!hasRole('admin')): ?>
                            <small class="text-muted">Read-only access</small>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Site Name *</label>
                                        <input type="text" name="site_name" class="form-control" 
                                               value="<?= htmlspecialchars($settings['site_name']) ?>" 
                                               <?= !hasRole('admin') ? 'readonly' : '' ?> required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Site Email *</label>
                                        <input type="email" name="site_email" class="form-control" 
                                               value="<?= htmlspecialchars($settings['site_email']) ?>" 
                                               <?= !hasRole('admin') ? 'readonly' : '' ?> required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Phone Number</label>
                                        <input type="text" name="site_phone" class="form-control" 
                                               value="<?= htmlspecialchars($settings['site_phone']) ?>"
                                               <?= !hasRole('admin') ? 'readonly' : '' ?>>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Currency</label>
                                        <select name="currency" class="form-select" <?= !hasRole('admin') ? 'disabled' : '' ?>>
                                            <option value="USD" <?= $settings['currency'] == 'USD' ? 'selected' : '' ?>>US Dollar (USD)</option>
                                            <option value="EUR" <?= $settings['currency'] == 'EUR' ? 'selected' : '' ?>>Euro (EUR)</option>
                                            <option value="GBP" <?= $settings['currency'] == 'GBP' ? 'selected' : '' ?>>British Pound (GBP)</option>
                                            <option value="INR" <?= $settings['currency'] == 'INR' ? 'selected' : '' ?>>Indian Rupee (INR)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Currency Symbol</label>
                                        <input type="text" name="currency_symbol" class="form-control" 
                                               value="<?= htmlspecialchars($settings['currency_symbol']) ?>" maxlength="3"
                                               <?= !hasRole('admin') ? 'readonly' : '' ?>>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label class="form-label">Store Address</label>
                                        <textarea name="site_address" class="form-control" rows="3" 
                                                  <?= !hasRole('admin') ? 'readonly' : '' ?>><?= htmlspecialchars($settings['site_address']) ?></textarea>
                                    </div>
                                </div>
                                <?php if (hasRole('admin')): ?>
                                <div class="d-flex justify-content-end">
                                    <button type="submit" name="update_general_settings" class="btn btn-primary">
                                        <iconify-icon icon="mdi:content-save" class="me-1"></iconify-icon>
                                        Save Settings
                                    </button>
                                </div>
                                <?php else: ?>
                                <div class="alert alert-info">
                                    <iconify-icon icon="mdi:information" class="me-1"></iconify-icon>
                                    You have read-only access to settings. Contact an administrator to make changes.
                                </div>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Tax Settings Tab -->
                <div class="tab-pane fade" id="tax">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Tax Configuration</h5>
                            <?php if (!hasRole('admin')): ?>
                            <small class="text-muted">Read-only access</small>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Tax Rate (%) *</label>
                                        <input type="number" name="tax_rate" class="form-control" 
                                               value="<?= $settings['tax_rate'] ?>" step="0.01" min="0" max="100" 
                                               <?= !hasRole('admin') ? 'readonly' : '' ?> required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Tax Type</label>
                                        <select name="tax_type" class="form-select" <?= !hasRole('admin') ? 'disabled' : '' ?>>
                                            <option value="percentage" <?= $settings['tax_type'] == 'percentage' ? 'selected' : '' ?>>Percentage</option>
                                            <option value="fixed" <?= $settings['tax_type'] == 'fixed' ? 'selected' : '' ?>>Fixed Amount</option>
                                        </select>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="tax_inclusive" 
                                                   id="tax_inclusive" value="1" <?= $settings['tax_inclusive'] ? 'checked' : '' ?>
                                                   <?= !hasRole('admin') ? 'disabled' : '' ?>>
                                            <label class="form-check-label" for="tax_inclusive">
                                                Prices include tax (Tax Inclusive Pricing)
                                            </label>
                                        </div>
                                        <small class="text-muted">If enabled, product prices will include tax. Otherwise, tax will be added at checkout.</small>
                                    </div>
                                </div>
                                <?php if (hasRole('admin')): ?>
                                <div class="d-flex justify-content-end">
                                    <button type="submit" name="update_tax_settings" class="btn btn-primary">
                                        <iconify-icon icon="mdi:content-save" class="me-1"></iconify-icon>
                                        Save Tax Settings
                                    </button>
                                </div>
                                <?php else: ?>
                                <div class="alert alert-info">
                                    <iconify-icon icon="mdi:information" class="me-1"></iconify-icon>
                                    You have read-only access to tax settings. Contact an administrator to make changes.
                                </div>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Tab functionality
document.addEventListener('DOMContentLoaded', function() {
    // Handle tab clicks
    const tabLinks = document.querySelectorAll('[data-bs-toggle="tab"]');
    tabLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            if (this.getAttribute('href').startsWith('#')) {
                e.preventDefault();
                const target = this.getAttribute('href').substring(1);
                
                // Update active states
                tabLinks.forEach(l => l.classList.remove('active'));
                this.classList.add('active');
                
                // Show target tab
                document.querySelectorAll('.tab-pane').forEach(pane => {
                    pane.classList.remove('show', 'active');
                });
                document.getElementById(target).classList.add('show', 'active');
            }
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
.list-group-item {
    border: none;
    padding: 0.75rem 1rem;
    color: #475569;
}
.list-group-item.active {
    background-color: #3b82f6;
    border-color: #3b82f6;
    color: white;
}
.list-group-item:hover {
    background-color: #f8fafc;
}
.badge {
    font-size: 0.75rem;
}
</style>

<?php include './partials/layouts/layoutBottom.php'; ?>