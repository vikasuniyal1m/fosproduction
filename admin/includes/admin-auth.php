<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
    
    // Security headers
    header("X-Frame-Options: DENY");
    header("X-Content-Type-Options: nosniff");
    header("X-XSS-Protection: 1; mode=block");
}

// Include database connection
include __DIR__ . '/db.php';

// Check if user is logged in
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    $_SESSION['redirect_url'] = $_SERVER['REQUEST_URI'];
    header("Location: login.php");
    exit;
}

// Session timeout (8 hours)
$session_timeout = 8 * 60 * 60; // 8 hours in seconds
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $session_timeout) {
    // Log logout activity if table exists
    if (isset($_SESSION['admin_id'])) {
        $table_check = $conn->query("SHOW TABLES LIKE 'admin_activity_log'");
        if ($table_check->num_rows > 0) {
            $activity = "Session expired - auto logout";
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
            $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity, ip_address, user_agent) VALUES (?, ?, ?, ?)");
            $log_stmt->bind_param("isss", $_SESSION['admin_id'], $activity, $ip_address, $user_agent);
            $log_stmt->execute();
        }
    }
    
    session_destroy();
    header("Location: login.php?expired=1");
    exit;
}

// Update last activity time
$_SESSION['last_activity'] = time();

// Verify user still exists and is active in database (every 10 minutes)
$verification_interval = 10 * 60; // 10 minutes
if (!isset($_SESSION['last_verification']) || (time() - $_SESSION['last_verification']) > $verification_interval) {
    $admin_id = $_SESSION['admin_id'];
    $stmt = $conn->prepare("SELECT status, role, vendor_id FROM admin_users WHERE id = ?");
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_data = $result->fetch_assoc();
    
    if (!$user_data) {
        // User no longer exists in database
        session_destroy();
        header("Location: login.php?error=account_not_found");
        exit;
    }
    
    if ($user_data['status'] !== 'active') {
        // User account is inactive
        session_destroy();
        header("Location: login.php?error=account_inactive");
        exit;
    }
    
    // Update session data if changed
    $_SESSION['admin_role'] = $user_data['role'];
    $_SESSION['vendor_id'] = $user_data['vendor_id'] ?? null;
    $_SESSION['last_verification'] = time();
    
    if (!isset($_SESSION['_admin_users_has_last_activity'])) {
        $column_check = $conn->query("SHOW COLUMNS FROM admin_users LIKE 'last_activity'");
        $_SESSION['_admin_users_has_last_activity'] = $column_check->num_rows > 0;
    }

    if ($_SESSION['_admin_users_has_last_activity']) {
        $update_stmt = $conn->prepare('UPDATE admin_users SET last_activity = NOW() WHERE id = ?');
        $update_stmt->bind_param('i', $admin_id);
        $update_stmt->execute();
        $update_stmt->close();
    }
}

// Role-based permission functions
function hasRole($requiredRole) {
    $userRole = $_SESSION['admin_role'] ?? '';
    
    // Role hierarchy
    $roleHierarchy = [
        'super_admin' => 5,
        'admin' => 4,
        'manager' => 3,
        'vendor' => 2,
        'support' => 1
    ];
    
    $userLevel = $roleHierarchy[$userRole] ?? 0;
    $requiredLevel = $roleHierarchy[$requiredRole] ?? 0;
    
    return $userLevel >= $requiredLevel;
}

function requireRole($requiredRole) {
    if (!hasRole($requiredRole)) {
        http_response_code(403);
        // Create a simple 403 page if it doesn't exist
        echo '<!DOCTYPE html>
        <html>
        <head>
            <title>Access Denied</title>
            <style>
                body { font-family: Arial, sans-serif; text-align: center; padding: 50px; }
                .error-container { max-width: 500px; margin: 0 auto; }
                .error-code { font-size: 72px; color: #dc3545; margin: 0; }
                .error-message { font-size: 24px; color: #6c757d; margin: 20px 0; }
            </style>
        </head>
        <body>
            <div class="error-container">
                <h1 class="error-code">403</h1>
                <h2 class="error-message">Access Denied</h2>
                <p>You do not have permission to access this page.</p>
                <p><a href="index.php">Return to Dashboard</a></p>
            </div>
        </body>
        </html>';
        exit;
    }
}

function isSuperAdmin() {
    return hasRole('super_admin');
}

function isAdmin() {
    return hasRole('admin');
}

function isManager() {
    return hasRole('manager');
}

function isVendor() {
    return hasRole('vendor');
}

function isSupport() {
    return hasRole('support');
}

// Check specific permissions from role_permissions table
function hasPermission($permission) {
    global $conn;
    
    $userRole = $_SESSION['admin_role'] ?? '';
    
    // Super admin has all permissions
    if ($userRole === 'super_admin') {
        return true;
    }
    
    // Check if role_permissions table exists
    $table_check = $conn->query("SHOW TABLES LIKE 'role_permissions'");
    if ($table_check->num_rows === 0) {
        // If table doesn't exist, use default role-based permissions
        return hasRole('admin'); // Default fallback
    }
    
    // Get permissions for user's role
    $stmt = $conn->prepare("SELECT permissions FROM role_permissions WHERE role = ?");
    $stmt->bind_param("s", $userRole);
    $stmt->execute();
    $result = $stmt->get_result();
    $role_data = $result->fetch_assoc();
    
    if (!$role_data) {
        return false;
    }
    
    $permissions = json_decode($role_data['permissions'], true);
    
    // Check if permission exists or if 'all' is granted
    return in_array('all', $permissions) || in_array($permission, $permissions);
}

function requirePermission($permission) {
    if (!hasPermission($permission)) {
        http_response_code(403);
        echo '<!DOCTYPE html>
        <html>
        <head>
            <title>Access Denied</title>
            <style>
                body { font-family: Arial, sans-serif; text-align: center; padding: 50px; }
                .error-container { max-width: 500px; margin: 0 auto; }
                .error-code { font-size: 72px; color: #dc3545; margin: 0; }
                .error-message { font-size: 24px; color: #6c757d; margin: 20px 0; }
            </style>
        </head>
        <body>
            <div class="error-container">
                <h1 class="error-code">403</h1>
                <h2 class="error-message">Permission Denied</h2>
                <p>You do not have the required permission to access this resource.</p>
                <p><a href="index.php">Return to Dashboard</a></p>
            </div>
        </body>
        </html>';
        exit;
    }
}

// Vendor-specific access control
function requireVendorAccess($vendor_id) {
    if (!isVendor()) return true; // Not a vendor, skip check
    
    $user_vendor_id = $_SESSION['vendor_id'] ?? null;
    if ($user_vendor_id != $vendor_id) {
        http_response_code(403);
        echo '<!DOCTYPE html>
        <html>
        <head>
            <title>Access Denied</title>
            <style>
                body { font-family: Arial, sans-serif; text-align: center; padding: 50px; }
                .error-container { max-width: 500px; margin: 0 auto; }
                .error-code { font-size: 72px; color: #dc3545; margin: 0; }
                .error-message { font-size: 24px; color: #6c757d; margin: 20px 0; }
            </style>
        </head>
        <body>
            <div class="error-container">
                <h1 class="error-code">403</h1>
                <h2 class="error-message">Vendor Access Restricted</h2>
                <p>You can only access your own vendor data.</p>
                <p><a href="index.php">Return to Dashboard</a></p>
            </div>
        </body>
        </html>';
        exit;
    }
}

// Get current user info
function getCurrentUser() {
    return [
        'id' => $_SESSION['admin_id'] ?? null,
        'name' => $_SESSION['admin_name'] ?? '',
        'email' => $_SESSION['admin_email'] ?? '',
        'role' => $_SESSION['admin_role'] ?? '',
        'vendor_id' => $_SESSION['vendor_id'] ?? null
    ];
}

// Log activity function
function logAdminActivity($activity, $admin_id = null) {
    global $conn;
    
    if ($admin_id === null) {
        $admin_id = $_SESSION['admin_id'] ?? null;
    }
    
    if ($admin_id) {
        if (!isset($_SESSION['_has_admin_activity_log'])) {
            $table_check = $conn->query("SHOW TABLES LIKE 'admin_activity_log'");
            $_SESSION['_has_admin_activity_log'] = $table_check->num_rows > 0;
        }

        if ($_SESSION['_has_admin_activity_log']) {
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
            $stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity, ip_address, user_agent) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("isss", $admin_id, $activity, $ip_address, $user_agent);
            $stmt->execute();
        }
    }
}

// CSRF Protection
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function csrf_token() {
    return $_SESSION['csrf_token'];
}

function verify_csrf_token($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Check password expiry
function checkPasswordExpiry() {
    global $conn;
    
    $admin_id = $_SESSION['admin_id'] ?? null;
    if (!$admin_id) return false;
    
    // Check if password_changed_at column exists
    $column_check = $conn->query("SHOW COLUMNS FROM admin_users LIKE 'password_changed_at'");
    if ($column_check->num_rows === 0) {
        return false; // Column doesn't exist, skip expiry check
    }
    
    // Get password expiry setting
    $table_check = $conn->query("SHOW TABLES LIKE 'settings'");
    $expiry_days = 90; // Default expiry days
    
    if ($table_check->num_rows > 0) {
        $expiry_result = $conn->query("SELECT key_value FROM settings WHERE key_name = 'password_expiry_days'");
        if ($expiry_result->num_rows > 0) {
            $expiry_setting = $expiry_result->fetch_assoc();
            $expiry_days = intval($expiry_setting['key_value']);
        }
    }
    
    // Check when password was last changed
    $stmt = $conn->prepare("SELECT password_changed_at FROM admin_users WHERE id = ?");
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    if ($user && $user['password_changed_at']) {
        $password_changed = strtotime($user['password_changed_at']);
        $expiry_date = $password_changed + ($expiry_days * 24 * 60 * 60);
        
        if (time() > $expiry_date) {
            $_SESSION['password_expired'] = true;
            return true;
        }
    }
    
    return false;
}

// Log meaningful POST actions only (skip AJAX handlers under /includes/)
$request_script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$is_include_endpoint = strpos($request_script, '/includes/') !== false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$is_include_endpoint && !empty($_POST['action'])) {
    logAdminActivity('POST action: ' . $_POST['action']);
}

// Check if password needs to be changed
if (!isset($_SESSION['password_expired']) && checkPasswordExpiry()) {
    $_SESSION['password_expired'] = true;
}

// Redirect if password is expired (except for change password pages)
$current_page = basename($_SERVER['PHP_SELF']);
$allowed_pages = ['change-password.php', 'security-settings.php', 'logout.php', 'login.php'];
if (isset($_SESSION['password_expired']) && !in_array($current_page, $allowed_pages)) {
    header("Location: security-settings.php#change-password");
    exit;
}
?>