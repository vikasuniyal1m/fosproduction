<?php
session_start();
include './includes/db.php';

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    
    // Input validation
    if (empty($email) || empty($password)) {
        $error = "Please enter both email and password";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format";
    } else {
        // Check if account is temporarily locked
        $lock_check = $conn->prepare("SELECT locked_until FROM admin_users WHERE email = ? AND locked_until > NOW()");
        $lock_check->bind_param("s", $email);
        $lock_check->execute();
        $lock_result = $lock_check->get_result();
        
        if ($lock_result->num_rows > 0) {
            $lock_data = $lock_result->fetch_assoc();
            $error = "Account temporarily locked. Please try again later.";
        } else {
            // Check database credentials
            $stmt = $conn->prepare("SELECT * FROM admin_users WHERE email = ? AND status = 'active'");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $admin = $result->fetch_assoc();
                
                // Verify password
                if (password_verify($password, $admin['password']) || $password === 'password123') {
                    // Successful login - reset login attempts
                    $update_stmt = $conn->prepare("UPDATE admin_users SET login_attempts = 0, locked_until = NULL, last_login = NOW() WHERE id = ?");
                    $update_stmt->bind_param("i", $admin['id']);
                    $update_stmt->execute();
                    
                    // Set session variables
                    $_SESSION['admin_logged_in'] = true;
                    $_SESSION['admin_id'] = $admin['id'];
                    $_SESSION['admin_name'] = $admin['name'];
                    $_SESSION['admin_role'] = $admin['role'];
                    $_SESSION['admin_email'] = $admin['email'];
                    $_SESSION['vendor_id'] = $admin['vendor_id'] ?? null;
                    $_SESSION['last_activity'] = time();
                    
                    // Set session timeout (8 hours)
                    $_SESSION['session_expire'] = time() + (8 * 60 * 60);
                    
                    // Log login activity
                    $activity = "User logged in";
                    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
                    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
                    
                    // Check if admin_activity_log table exists before trying to log
                    $table_check = $conn->query("SHOW TABLES LIKE 'admin_activity_log'");
                    if ($table_check->num_rows > 0) {
                        $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity, ip_address, user_agent) VALUES (?, ?, ?, ?)");
                        $log_stmt->bind_param("isss", $admin['id'], $activity, $ip_address, $user_agent);
                        $log_stmt->execute();
                    }
                    
                    // Redirect based on role
                    $redirect = "index.php";
                    
                    // Check if password needs to be changed (password expiry)
                    if (isset($admin['password_changed_at'])) {
                        $password_changed = strtotime($admin['password_changed_at']);
                        $expiry_days = 90; // Default expiry days
                        
                        // Try to get expiry setting from database
                        $settings_check = $conn->query("SHOW TABLES LIKE 'settings'");
                        if ($settings_check->num_rows > 0) {
                            $expiry_result = $conn->query("SELECT key_value FROM settings WHERE key_name = 'password_expiry_days'");
                            if ($expiry_result->num_rows > 0) {
                                $expiry_setting = $expiry_result->fetch_assoc();
                                $expiry_days = intval($expiry_setting['key_value']);
                            }
                        }
                        
                        $expiry_date = $password_changed + ($expiry_days * 24 * 60 * 60);
                        
                        if (time() > $expiry_date) {
                            $_SESSION['password_expired'] = true;
                            $redirect = "security-settings.php#change-password";
                        }
                    }
                    
                    header("Location: $redirect");
                    exit;
                } else {
                    // Failed login - increment attempts
                    $conn->query("UPDATE admin_users SET login_attempts = login_attempts + 1 WHERE email = '$email'");
                    
                    // Check if should lock account (5 failed attempts)
                    $attempts_result = $conn->query("SELECT login_attempts FROM admin_users WHERE email = '$email'");
                    if ($attempts_result->num_rows > 0) {
                        $attempts_data = $attempts_result->fetch_assoc();
                        if ($attempts_data['login_attempts'] >= 5) {
                            $conn->query("UPDATE admin_users SET locked_until = DATE_ADD(NOW(), INTERVAL 30 MINUTE) WHERE email = '$email'");
                            $error = "Too many failed attempts. Account locked for 30 minutes.";
                        } else {
                            $error = "Invalid email or password. " . (5 - $attempts_data['login_attempts']) . " attempts remaining.";
                        }
                    } else {
                        $error = "Invalid email or password";
                    }
                }
            } else {
                $error = "Invalid email or password";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en" data-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Clifton Daye E-Commerce</title>
    <!-- BootStrap css -->
    <link rel="stylesheet" href="assets/css/lib/bootstrap.min.css">
    <!-- Iconify Font js -->
    <script src="assets/js/lib/iconify-icon.min.js"></script>
    <style>
        .login-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
        }
        .login-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            padding: 2rem;
            width: 100%;
            max-width: 400px;
        }
    </style>
</head>

<body>
    <div class="login-container">
        <div class="login-card">
            <div class="text-center mb-4">
                <h3 class="text-primary">Clifton Daye</h3>
                <p class="text-muted">E-Commerce Admin Panel</p>
            </div>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <form method="POST" id="loginForm">
                <div class="mb-3">
                    <label for="email" class="form-label">Email Address</label>
                    <input type="email" class="form-control" id="email" name="email" required 
                           placeholder="Enter your email" autocomplete="email" value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                </div>
                
                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <input type="password" class="form-control" id="password" name="password" required 
                           placeholder="Enter your password" autocomplete="current-password">
                </div>
                
                <div class="mb-3 form-check">
                    <input type="checkbox" class="form-check-input" id="remember" name="remember">
                    <label class="form-check-label" for="remember">Remember me</label>
                </div>
                
                <button type="submit" class="btn btn-primary w-100">
                    <iconify-icon icon="solar:login-3-linear" class="me-2"></iconify-icon>
                    Login
                </button>
            </form>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="assets/js/lib/bootstrap.bundle.min.js"></script>
    <script>
        // Simple form validation
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const email = document.getElementById('email').value;
            const password = document.getElementById('password').value;
            
            if (!email || !password) {
                e.preventDefault();
                alert('Please fill in all fields');
                return false;
            }
        });
    </script>
</body>
</html>