<?php
// Start session and include files at the very top
include './includes/admin-auth.php';
include './includes/db.php';

// Check permissions - Only admin and super_admin can access security settings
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
        if (isset($_POST['update_security_settings'])) {
            try {
                // Use null coalescing operator to provide default values
                $password_min_length = intval($_POST['password_min_length'] ?? 8);
                $password_require_numbers = isset($_POST['password_require_numbers']) ? 1 : 0;
                $password_require_special_chars = isset($_POST['password_require_special_chars']) ? 1 : 0;
                $password_require_uppercase = isset($_POST['password_require_uppercase']) ? 1 : 0;
                $max_login_attempts = intval($_POST['max_login_attempts'] ?? 5);
                $lockout_duration = intval($_POST['lockout_duration'] ?? 30);
                $session_timeout = intval($_POST['session_timeout'] ?? 60);
                $enable_2fa = isset($_POST['enable_2fa']) ? 1 : 0;
                $password_expiry_days = intval($_POST['password_expiry_days'] ?? 90);
                
                // Validate inputs
                if ($password_min_length < 6 || $password_min_length > 20) {
                    throw new Exception('Password length must be between 6 and 20 characters');
                }
                
                if ($max_login_attempts < 3 || $max_login_attempts > 10) {
                    throw new Exception('Login attempts must be between 3 and 10');
                }
                
                if ($lockout_duration < 5 || $lockout_duration > 1440) {
                    throw new Exception('Lockout duration must be between 5 and 1440 minutes');
                }
                
                if ($session_timeout < 15 || $session_timeout > 480) {
                    throw new Exception('Session timeout must be between 15 and 480 minutes');
                }
                
                if ($password_expiry_days < 1 || $password_expiry_days > 365) {
                    throw new Exception('Password expiry must be between 1 and 365 days');
                }
                
                // Update settings in database
                $security_settings = [
                    'password_min_length' => $password_min_length,
                    'password_require_numbers' => $password_require_numbers,
                    'password_require_special_chars' => $password_require_special_chars,
                    'password_require_uppercase' => $password_require_uppercase,
                    'max_login_attempts' => $max_login_attempts,
                    'lockout_duration' => $lockout_duration,
                    'session_timeout' => $session_timeout,
                    'enable_2fa' => $enable_2fa,
                    'password_expiry_days' => $password_expiry_days
                ];
                
                // Check if updated_by column exists
                $column_check = $conn->query("SHOW COLUMNS FROM settings LIKE 'updated_by'");
                $has_updated_by = $column_check->num_rows > 0;
                
                foreach ($security_settings as $key => $value) {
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
                logAdminActivity("Updated security settings");
                
                $success = "Security settings updated successfully!";
            } catch (Exception $e) {
                $error = "Error updating security settings: " . $e->getMessage();
            }
        }
        
        if (isset($_POST['change_admin_password'])) {
            try {
                $current_password = $_POST['current_password'] ?? '';
                $new_password = $_POST['new_password'] ?? '';
                $confirm_password = $_POST['confirm_password'] ?? '';
                
                // Verify current password
                $admin_id = $_SESSION['admin_id'];
                $stmt = $conn->prepare("SELECT password, password_changed_at FROM admin_users WHERE id = ?");
                $stmt->bind_param("i", $admin_id);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if (!$result || $result->num_rows === 0) {
                    throw new Exception('Admin user not found');
                }
                
                $admin = $result->fetch_assoc();
                
                if (!password_verify($current_password, $admin['password'])) {
                    throw new Exception('Current password is incorrect');
                }
                
                if ($new_password !== $confirm_password) {
                    throw new Exception('New passwords do not match');
                }
                
                // Check if new password is same as current
                if (password_verify($new_password, $admin['password'])) {
                    throw new Exception('New password cannot be the same as current password');
                }
                
                // Get password requirements from settings or use defaults
                $password_min_length = isset($settings['password_min_length']) ? intval($settings['password_min_length']) : 8;
                $password_require_numbers = isset($settings['password_require_numbers']) ? boolval($settings['password_require_numbers']) : true;
                $password_require_special_chars = isset($settings['password_require_special_chars']) ? boolval($settings['password_require_special_chars']) : true;
                $password_require_uppercase = isset($settings['password_require_uppercase']) ? boolval($settings['password_require_uppercase']) : true;
                
                // Validate new password against requirements
                if (strlen($new_password) < $password_min_length) {
                    throw new Exception("New password must be at least $password_min_length characters long");
                }
                
                if ($password_require_numbers && !preg_match('/[0-9]/', $new_password)) {
                    throw new Exception("New password must contain at least one number");
                }
                
                if ($password_require_special_chars && !preg_match('/[!@#$%^&*(),.?":{}|<>]/', $new_password)) {
                    throw new Exception("New password must contain at least one special character");
                }
                
                if ($password_require_uppercase && !preg_match('/[A-Z]/', $new_password)) {
                    throw new Exception("New password must contain at least one uppercase letter");
                }
                
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                
                // Check if password_changed_at column exists
                $column_check = $conn->query("SHOW COLUMNS FROM admin_users LIKE 'password_changed_at'");
                if ($column_check->num_rows > 0) {
                    $stmt = $conn->prepare("UPDATE admin_users SET password = ?, password_changed_at = NOW() WHERE id = ?");
                } else {
                    $stmt = $conn->prepare("UPDATE admin_users SET password = ? WHERE id = ?");
                }
                $stmt->bind_param("si", $hashed_password, $admin_id);
                $stmt->execute();
                
                // Clear password expired flag if it was set
                if (isset($_SESSION['password_expired'])) {
                    unset($_SESSION['password_expired']);
                }
                
                // Log the activity
                logAdminActivity("Changed admin password");
                
                $success = "Password changed successfully!";
            } catch (Exception $e) {
                $error = "Error changing password: " . $e->getMessage();
            }
        }
        
        if (isset($_POST['update_role_permissions'])) {
            try {
                $role = $_POST['role'] ?? '';
                $permissions = $_POST['permissions'] ?? [];
                
                if (!in_array($role, ['super_admin', 'admin', 'manager', 'vendor', 'support'])) {
                    throw new Exception('Invalid role specified');
                }
                
                // Only super_admin can modify super_admin permissions
                if ($role === 'super_admin' && !isSuperAdmin()) {
                    throw new Exception('Only super administrators can modify super admin permissions');
                }
                
                // Update role permissions
                $permissions_json = json_encode($permissions);
                
                // Check if updated_by column exists in role_permissions table
                $column_check = $conn->query("SHOW COLUMNS FROM role_permissions LIKE 'updated_by'");
                $has_updated_by = $column_check->num_rows > 0;
                
                if ($has_updated_by) {
                    $stmt = $conn->prepare("INSERT INTO role_permissions (role, permissions, updated_by) VALUES (?, ?, ?) 
                                         ON DUPLICATE KEY UPDATE permissions = ?, updated_by = ?, updated_at = NOW()");
                    $stmt->bind_param("ssiss", $role, $permissions_json, $_SESSION['admin_id'], $permissions_json, $_SESSION['admin_id']);
                } else {
                    $stmt = $conn->prepare("INSERT INTO role_permissions (role, permissions) VALUES (?, ?) 
                                         ON DUPLICATE KEY UPDATE permissions = ?, updated_at = NOW()");
                    $stmt->bind_param("sss", $role, $permissions_json, $permissions_json);
                }
                $stmt->execute();
                
                // Log the activity
                logAdminActivity("Updated permissions for role: $role");
                
                $success = "Role permissions updated successfully!";
            } catch (Exception $e) {
                $error = "Error updating role permissions: " . $e->getMessage();
            }
        }
    }
}

// Get current security settings
$settings_result = $conn->query("SELECT key_name, key_value FROM settings");
$settings = [];
while ($row = $settings_result->fetch_assoc()) {
    $settings[$row['key_name']] = $row['key_value'];
}

// Get role permissions
$role_permissions = [];
$permissions_result = $conn->query("SELECT role, permissions FROM role_permissions");
while ($row = $permissions_result->fetch_assoc()) {
    $role_permissions[$row['role']] = json_decode($row['permissions'], true);
}

// Default security settings
$default_security_settings = [
    'password_min_length' => '8',
    'password_require_numbers' => '1',
    'password_require_special_chars' => '1',
    'password_require_uppercase' => '1',
    'max_login_attempts' => '5',
    'lockout_duration' => '30',
    'session_timeout' => '60',
    'enable_2fa' => '0',
    'password_expiry_days' => '90'
];

// Default role permissions
$default_role_permissions = [
    'super_admin' => ['all'],
    'admin' => ['users_manage', 'products_manage', 'orders_manage', 'settings_manage', 'reports_view'],
    'manager' => ['products_manage', 'orders_manage', 'reports_view'],
    'vendor' => ['products_manage_own', 'orders_manage_own'],
    'support' => ['orders_view', 'customers_view']
];

// Initialize settings with defaults if they don't exist
foreach ($default_security_settings as $key => $value) {
    if (!isset($settings[$key])) {
        $settings[$key] = $value;
    }
}

// Initialize role permissions with defaults if they don't exist
foreach ($default_role_permissions as $role => $perms) {
    if (!isset($role_permissions[$role])) {
        $role_permissions[$role] = $perms;
    }
}

// Check if password is expired
$password_expired = isset($_SESSION['password_expired']) && $_SESSION['password_expired'];
?>

<!-- HTML CONTENT STARTS HERE -->
<div class="dashboard-main-body">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-16">
        <h4 class="fw-bold mb-0 text-primary" style="font-size: 1.5rem;">Security & Role Management</h4>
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

    <?php if($password_expired): ?>
    <div class="alert alert-warning alert-dismissible fade show">
        <strong>Password Expired:</strong> Your password has expired. Please change it now to continue using the system.
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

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
                        <a href="#password-policy" class="list-group-item list-group-item-action <?= !$password_expired ? 'active' : '' ?>" data-bs-toggle="tab">
                            <iconify-icon icon="mdi:lock-outline" class="me-2"></iconify-icon>
                            Password Policy
                        </a>
                        <a href="#login-security" class="list-group-item list-group-item-action" data-bs-toggle="tab">
                            <iconify-icon icon="mdi:shield-account-outline" class="me-2"></iconify-icon>
                            Login Security
                        </a>
                        <?php if (hasRole('admin')): ?>
                        <a href="#role-management" class="list-group-item list-group-item-action" data-bs-toggle="tab">
                            <iconify-icon icon="mdi:account-group" class="me-2"></iconify-icon>
                            Role Management
                        </a>
                        <?php endif; ?>
                        <a href="#change-password" class="list-group-item list-group-item-action <?= $password_expired ? 'active' : '' ?>" data-bs-toggle="tab">
                            <iconify-icon icon="mdi:key-change" class="me-2"></iconify-icon>
                            Change Password
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="col-lg-9">
            <div class="tab-content">
                <!-- Password Policy Tab -->
                <div class="tab-pane fade <?= !$password_expired ? 'show active' : '' ?>" id="password-policy">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Password Policy</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Minimum Password Length</label>
                                        <input type="number" name="password_min_length" class="form-control" 
                                               value="<?= htmlspecialchars($settings['password_min_length']) ?>" min="6" max="20" required>
                                        <small class="text-muted">Minimum number of characters required for passwords</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Password Expiry (days)</label>
                                        <input type="number" name="password_expiry_days" class="form-control" 
                                               value="<?= htmlspecialchars($settings['password_expiry_days']) ?>" min="1" max="365" required>
                                        <small class="text-muted">Number of days before password expires</small>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="password_require_numbers" 
                                                   id="password_require_numbers" value="1" <?= $settings['password_require_numbers'] ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="password_require_numbers">
                                                Require numbers in passwords
                                            </label>
                                        </div>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="password_require_special_chars" 
                                                   id="password_require_special_chars" value="1" <?= $settings['password_require_special_chars'] ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="password_require_special_chars">
                                                Require special characters in passwords
                                            </label>
                                        </div>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="password_require_uppercase" 
                                                   id="password_require_uppercase" value="1" <?= $settings['password_require_uppercase'] ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="password_require_uppercase">
                                                Require uppercase letters in passwords
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-end">
                                    <button type="submit" name="update_security_settings" class="btn btn-primary">
                                        <iconify-icon icon="mdi:content-save" class="me-1"></iconify-icon>
                                        Save Password Policy
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Login Security Tab -->
                <div class="tab-pane fade" id="login-security">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Login Security</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Maximum Login Attempts</label>
                                        <input type="number" name="max_login_attempts" class="form-control" 
                                               value="<?= htmlspecialchars($settings['max_login_attempts']) ?>" min="3" max="10" required>
                                        <small class="text-muted">Number of failed login attempts before account lockout</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Lockout Duration (minutes)</label>
                                        <input type="number" name="lockout_duration" class="form-control" 
                                               value="<?= htmlspecialchars($settings['lockout_duration']) ?>" min="5" max="1440" required>
                                        <small class="text-muted">How long to lock account after too many failed attempts</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Session Timeout (minutes)</label>
                                        <input type="number" name="session_timeout" class="form-control" 
                                               value="<?= htmlspecialchars($settings['session_timeout']) ?>" min="15" max="480" required>
                                        <small class="text-muted">Automatic logout after inactivity</small>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="enable_2fa" 
                                                   id="enable_2fa" value="1" <?= $settings['enable_2fa'] ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="enable_2fa">
                                                Enable Two-Factor Authentication (2FA)
                                            </label>
                                        </div>
                                        <small class="text-muted">Require 2FA for all admin users</small>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-end">
                                    <button type="submit" name="update_security_settings" class="btn btn-primary">
                                        <iconify-icon icon="mdi:content-save" class="me-1"></iconify-icon>
                                        Save Security Settings
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Role Management Tab (Only for admins) -->
                <?php if (hasRole('admin')): ?>
                <div class="tab-pane fade" id="role-management">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Role Permissions Management</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <label class="form-label">Select Role</label>
                                        <select name="role" class="form-select" id="roleSelect" onchange="loadRolePermissions(this.value)">
                                            <option value="admin" <?= ($_POST['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrator</option>
                                            <option value="manager" <?= ($_POST['role'] ?? '') === 'manager' ? 'selected' : '' ?>>Manager</option>
                                            <option value="vendor" <?= ($_POST['role'] ?? '') === 'vendor' ? 'selected' : '' ?>>Vendor</option>
                                            <option value="support" <?= ($_POST['role'] ?? '') === 'support' ? 'selected' : '' ?>>Support Staff</option>
                                            <?php if (isSuperAdmin()): ?>
                                            <option value="super_admin" <?= ($_POST['role'] ?? '') === 'super_admin' ? 'selected' : '' ?>>Super Administrator</option>
                                            <?php endif; ?>
                                        </select>
                                    </div>
                                </div>

                                <div id="permissionsSection">
                                    <h6 class="mb-3">Permissions</h6>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="users_manage" id="perm_users">
                                                <label class="form-check-label" for="perm_users">
                                                    Manage Users
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="products_manage" id="perm_products">
                                                <label class="form-check-label" for="perm_products">
                                                    Manage Products
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="orders_manage" id="perm_orders">
                                                <label class="form-check-label" for="perm_orders">
                                                    Manage Orders
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="settings_manage" id="perm_settings">
                                                <label class="form-check-label" for="perm_settings">
                                                    Manage Settings
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="reports_view" id="perm_reports">
                                                <label class="form-check-label" for="perm_reports">
                                                    View Reports
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="products_manage_own" id="perm_products_own">
                                                <label class="form-check-label" for="perm_products_own">
                                                    Manage Own Products (Vendor)
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="orders_manage_own" id="perm_orders_own">
                                                <label class="form-check-label" for="perm_orders_own">
                                                    Manage Own Orders (Vendor)
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="customers_view" id="perm_customers">
                                                <label class="form-check-label" for="perm_customers">
                                                    View Customers
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="orders_view" id="perm_orders_view">
                                                <label class="form-check-label" for="perm_orders_view">
                                                    View Orders
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-end">
                                    <button type="submit" name="update_role_permissions" class="btn btn-primary">
                                        <iconify-icon icon="mdi:account-key" class="me-1"></iconify-icon>
                                        Update Role Permissions
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Change Password Tab -->
                <div class="tab-pane fade <?= $password_expired ? 'show active' : '' ?>" id="change-password">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Change Admin Password</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Current Password *</label>
                                        <input type="password" name="current_password" class="form-control" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">New Password *</label>
                                        <input type="password" name="new_password" class="form-control" required minlength="<?= $settings['password_min_length'] ?>">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Confirm New Password *</label>
                                        <input type="password" name="confirm_password" class="form-control" required minlength="<?= $settings['password_min_length'] ?>">
                                    </div>
                                </div>
                                <div class="alert alert-info">
                                    <small>
                                        <strong>Password Requirements:</strong><br>
                                        • Minimum <?= htmlspecialchars($settings['password_min_length']) ?> characters<br>
                                        <?php if($settings['password_require_numbers']): ?>• Must contain numbers<br><?php endif; ?>
                                        <?php if($settings['password_require_special_chars']): ?>• Must contain special characters<br><?php endif; ?>
                                        <?php if($settings['password_require_uppercase']): ?>• Must contain uppercase letters<br><?php endif; ?>
                                    </small>
                                </div>
                                <div class="d-flex justify-content-end">
                                    <button type="submit" name="change_admin_password" class="btn btn-primary">
                                        <iconify-icon icon="mdi:key-change" class="me-1"></iconify-icon>
                                        Change Password
                                    </button>
                                </div>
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

    // Load initial role permissions
    const initialRole = document.getElementById('roleSelect')?.value;
    if (initialRole) {
        loadRolePermissions(initialRole);
    }
});

// Load role permissions function
function loadRolePermissions(role) {
    // This would typically make an AJAX call to get permissions for the role
    // For now, we'll use the default permissions structure
    const defaultPermissions = {
        'super_admin': ['users_manage', 'products_manage', 'orders_manage', 'settings_manage', 'reports_view', 'products_manage_own', 'orders_manage_own', 'customers_view', 'orders_view'],
        'admin': ['users_manage', 'products_manage', 'orders_manage', 'settings_manage', 'reports_view', 'customers_view'],
        'manager': ['products_manage', 'orders_manage', 'reports_view', 'customers_view'],
        'vendor': ['products_manage_own', 'orders_manage_own'],
        'support': ['orders_view', 'customers_view']
    };

    // Reset all checkboxes
    document.querySelectorAll('.permission-checkbox').forEach(checkbox => {
        checkbox.checked = false;
    });

    // Set permissions for selected role
    if (defaultPermissions[role]) {
        defaultPermissions[role].forEach(permission => {
            const checkbox = document.querySelector(`.permission-checkbox[value="${permission}"]`);
            if (checkbox) {
                checkbox.checked = true;
            }
        });
    }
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