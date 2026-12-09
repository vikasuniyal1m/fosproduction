<?php
/**
 * Password Reset Page
 * Web page for resetting password via email link
 * URL: https://admin.fosproductions.org/reset-password.php?token=xxx
 */

// Set content type to HTML (not JSON)
header('Content-Type: text/html; charset=UTF-8');

// Include database connection directly (don't use API config which sets JSON headers)
require_once __DIR__ . '/includes/db.php';

// Define BASE_URL for email links
if (!defined('BASE_URL')) {
    define('BASE_URL', 'https://admin.fosproductions.org/');
}

// Password hashing - using PHP's built-in password_hash (same as auth.php)
// No need for separate function, using directly

$token = $_GET['token'] ?? '';
$error = '';
$success = '';
$showForm = false;

// If token is provided, verify it
if (!empty($token)) {
    // Check if reset_token columns exist
    $columnCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'reset_token'");
    $hasResetTokenColumn = $columnCheck && $columnCheck->num_rows > 0;
    
    if ($hasResetTokenColumn) {
        // Verify reset token
        $stmt = $conn->prepare("SELECT id, name, email FROM users WHERE reset_token = ? AND reset_token_expires > NOW() AND status = 'active'");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $showForm = true;
        } else {
            $error = 'Invalid or expired reset token. Please request a new password reset link.';
        }
    } else {
        // If columns don't exist, show error with instructions
        $error = 'Password reset is not configured. The reset_token columns are missing from the database. Please contact support or run the SQL script to add the required columns.';
        error_log("Password reset attempted but reset_token columns don't exist in users table");
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_password'])) {
    $token = $_POST['token'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Validation
    if (empty($token)) {
        $error = 'Reset token is required';
    } elseif (empty($password)) {
        $error = 'Password is required';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match';
    } else {
        // Direct password reset (without API call)
        // Check if reset_token columns exist
        $columnCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'reset_token'");
        $hasResetTokenColumn = $columnCheck && $columnCheck->num_rows > 0;
        
        $user = null;
        
        if ($hasResetTokenColumn) {
            // Verify reset token from database
            $stmt = $conn->prepare("SELECT id, email FROM users WHERE reset_token = ? AND reset_token_expires > NOW() AND status = 'active'");
            $stmt->bind_param("s", $token);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                // Check if token exists but expired
                $expiredCheck = $conn->prepare("SELECT id FROM users WHERE reset_token = ? AND status = 'active'");
                $expiredCheck->bind_param("s", $token);
                $expiredCheck->execute();
                $expiredResult = $expiredCheck->get_result();
                
                if ($expiredResult->num_rows > 0) {
                    $error = 'Reset token has expired. Please request a new password reset link.';
                } else {
                    $error = 'Invalid reset token. Please check the link or request a new one.';
                }
            } else {
                $user = $result->fetch_assoc();
            }
        } else {
            // If columns don't exist, we can't verify token securely
            $error = 'Password reset is not fully configured. Please contact support.';
            error_log("Password reset attempted but reset_token columns don't exist in users table");
        }
        
        if (empty($error) && $user) {
            // Check if password column exists
            $passwordColumnCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'password'");
            if (!$passwordColumnCheck || $passwordColumnCheck->num_rows === 0) {
                $error = 'Password column not found in users table. Database configuration error.';
                error_log("Password column not found in users table");
            } else {
                // Hash new password using same method as registration/login
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                
                // Debug: Log before update
                error_log("Attempting password reset for user ID: {$user['id']}, Email: " . ($user['email'] ?? 'N/A'));
                error_log("New password hash (first 20 chars): " . substr($hashedPassword, 0, 20));
                
                // First, check current password to see if it's different
                $currentCheck = $conn->prepare("SELECT password FROM users WHERE id = ?");
                $currentCheck->bind_param("i", $user['id']);
                $currentCheck->execute();
                $currentResult = $currentCheck->get_result();
                $currentUser = $currentResult->fetch_assoc();
                $currentCheck->close();
                
                // Update password and clear reset token
                // Try direct query first (more reliable)
                $userId = (int)$user['id'];
                $escapedHash = $conn->real_escape_string($hashedPassword);
                
                error_log("=== PASSWORD RESET UPDATE ===");
                error_log("User ID: {$userId}");
                error_log("Email: " . ($user['email'] ?? 'N/A'));
                error_log("Hashed password length: " . strlen($hashedPassword));
                error_log("Hashed password (first 30): " . substr($hashedPassword, 0, 30));
                
                // Use direct query (more reliable than prepared statement in some cases)
                $updateQuery = "UPDATE users SET password = '{$escapedHash}', reset_token = NULL, reset_token_expires = NULL WHERE id = {$userId}";
                $updateResult = $conn->query($updateQuery);
                
                if ($updateResult) {
                    $affectedRows = $conn->affected_rows;
                    error_log("✅ Direct UPDATE executed. Affected rows: {$affectedRows}");
                    
                    if ($conn->error) {
                        error_log("⚠️ Database warning: " . $conn->error);
                    }
                        
                        if ($affectedRows > 0) {
                            // Wait a moment for database to commit
                            usleep(100000); // 0.1 second
                            
                            // Verify password was updated by checking it
                            $checkStmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
                            $checkStmt->bind_param("i", $user['id']);
                            $checkStmt->execute();
                            $checkResult = $checkStmt->get_result();
                            $checkUser = $checkResult->fetch_assoc();
                            $checkStmt->close();
                            
                            if ($checkUser && isset($checkUser['password'])) {
                                $storedHash = $checkUser['password'];
                                $verifyResult = password_verify($password, $storedHash);
                                
                                error_log("Stored hash (first 30 chars): " . substr($storedHash, 0, 30));
                                error_log("Password verification result: " . ($verifyResult ? 'SUCCESS' : 'FAILED'));
                                
                                if ($verifyResult) {
                                    $success = '✅ Password successfully changed! You can now login with your new password.';
                                    $showForm = false; // Hide form after success
                                    error_log("✅ Password reset SUCCESSFUL for user ID: {$user['id']}");
                                } else {
                                    // Password verification failed - this is a serious issue
                                    $testUrl = BASE_URL . 'test-password-reset.php?email=' . urlencode($user['email'] ?? '') . '&password=' . urlencode($password);
                                    $error = 'Password update may have failed. Please <a href="' . $testUrl . '" target="_blank" style="color: #667eea; text-decoration: underline;">test your password here</a> or try logging in. If login fails, request a new reset link.';
                                    error_log("❌ Password reset verification FAILED for user ID: {$user['id']}");
                                    error_log("Expected hash: " . substr($hashedPassword, 0, 30));
                                    error_log("Stored hash: " . substr($storedHash, 0, 30));
                                }
                            } else {
                                // If affected_rows > 0, assume success
                                $success = '✅ Password update completed! Please try logging in with your new password.';
                                $showForm = false;
                                error_log("Password reset completed (could not verify) for user ID: {$user['id']}");
                            }
                        } else {
                            // Check if password is already the same
                            if ($currentUser && password_verify($password, $currentUser['password'])) {
                                $error = 'The new password is the same as your current password. Please choose a different password.';
                            } else {
                                $error = 'Password update failed. No rows were updated. User ID: ' . $userId . '. Please contact support.';
                                error_log("❌ No rows affected. User ID: {$userId}");
                                error_log("Current password hash: " . substr($currentUser['password'] ?? 'N/A', 0, 30));
                                error_log("New password hash: " . substr($hashedPassword, 0, 30));
                            }
                        }
                } else {
                    $error = 'Password reset failed: ' . $conn->error;
                    error_log("❌ UPDATE query failed: " . $conn->error);
                    error_log("Query: " . substr($updateQuery, 0, 100) . '...');
                }
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - FOS Productions</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            max-width: 450px;
            width: 100%;
            padding: 40px;
        }
        
        .logo {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .logo h1 {
            color: #667eea;
            font-size: 32px;
            font-weight: bold;
            margin-bottom: 10px;
        }
        
        .logo p {
            color: #666;
            font-size: 14px;
        }
        
        .icon {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .icon svg {
            width: 80px;
            height: 80px;
            color: #FF6B9D;
        }
        
        h2 {
            text-align: center;
            color: #333;
            margin-bottom: 10px;
            font-size: 24px;
        }
        
        .subtitle {
            text-align: center;
            color: #666;
            margin-bottom: 30px;
            font-size: 14px;
        }
        
        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        
        .alert-error {
            background: #fee;
            color: #c33;
            border: 1px solid #fcc;
        }
        
        .alert-success {
            background: #efe;
            color: #3c3;
            border: 1px solid #cfc;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
            font-size: 14px;
        }
        
        input[type="password"] {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 16px;
            transition: all 0.3s;
        }
        
        input[type="password"]:focus {
            outline: none;
            border-color: #FF6B9D;
            box-shadow: 0 0 0 3px rgba(255, 107, 157, 0.1);
        }
        
        .password-toggle {
            position: relative;
        }
        
        .password-toggle-btn {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #666;
            cursor: pointer;
            padding: 5px;
            font-size: 18px;
        }
        
        .password-toggle-btn:hover {
            color: #FF6B9D;
        }
        
        .btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #FF6B9D 0%, #E91E63 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 10px;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(255, 107, 157, 0.3);
        }
        
        .btn:active {
            transform: translateY(0);
        }
        
        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        
        .back-link {
            text-align: center;
            margin-top: 20px;
        }
        
        .back-link a {
            color: #667eea;
            text-decoration: none;
            font-size: 14px;
        }
        
        .back-link a:hover {
            text-decoration: underline;
        }
        
        .token-info {
            background: #f5f5f5;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 12px;
            color: #666;
            word-break: break-all;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="logo">
            <h1>Grace & Good</h1>
            <p>Reset Your Password</p>
        </div>
        
        <div class="icon">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
            </svg>
        </div>
        
        <?php if (!empty($error)): ?>
            <div class="alert alert-error" style="font-size: 14px; line-height: 1.6;">
                <strong>Error:</strong> <?php echo htmlspecialchars($error); ?>
                <br><small style="color: #999; margin-top: 5px; display: block;">
                    Need help? <a href="<?php echo BASE_URL; ?>debug-reset-password.php?token=<?php echo urlencode($token); ?>" style="color: #667eea; text-decoration: underline;">Check Debug Info</a>
                </small>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($success)): ?>
            <div class="alert alert-success" style="font-size: 16px; padding: 20px; text-align: center;">
                <div style="font-size: 48px; margin-bottom: 15px;">✅</div>
                <div style="font-weight: 600; margin-bottom: 10px;"><?php echo htmlspecialchars($success); ?></div>
                <div style="font-size: 14px; color: #666; margin-top: 10px;">
                    Your password has been successfully updated in the database.
                </div>
            </div>
            <div style="text-align: center; margin-top: 30px;">
                <a href="<?php echo BASE_URL; ?>login.php" class="btn" style="text-decoration: none; display: inline-block; width: auto; padding: 12px 40px;">
                    Go to Login Page
                </a>
            </div>
        <?php elseif ($showForm): ?>
            <h2>Set New Password</h2>
            <p class="subtitle">Enter your new password below</p>
            
            <?php if (!empty($token)): ?>
                <div class="token-info">
                    <strong>Token:</strong> <?php echo htmlspecialchars(substr($token, 0, 20)) . '...'; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" id="resetForm">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                
                <div class="form-group">
                    <label for="password">New Password</label>
                    <div class="password-toggle">
                        <input type="password" id="password" name="password" required minlength="6" placeholder="Enter new password">
                        <button type="button" class="password-toggle-btn" onclick="togglePassword('password')">
                            <span id="password-icon">👁️</span>
                        </button>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <div class="password-toggle">
                        <input type="password" id="confirm_password" name="confirm_password" required minlength="6" placeholder="Confirm new password">
                        <button type="button" class="password-toggle-btn" onclick="togglePassword('confirm_password')">
                            <span id="confirm_password-icon">👁️</span>
                        </button>
                    </div>
                </div>
                
                <button type="submit" name="reset_password" class="btn" id="submitBtn">
                    Reset Password
                </button>
            </form>
            
            <div class="back-link">
                <a href="<?php echo BASE_URL; ?>">Back to Home</a>
            </div>
        <?php else: ?>
            <h2>Invalid Token</h2>
            <p class="subtitle">This password reset link is invalid or has expired.</p>
            <div class="back-link">
                <a href="<?php echo BASE_URL; ?>api/auth/forgot-password.php">Request New Reset Link</a>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = document.getElementById(fieldId + '-icon');
            
            if (field.type === 'password') {
                field.type = 'text';
                icon.textContent = '🙈';
            } else {
                field.type = 'password';
                icon.textContent = '👁️';
            }
        }
        
        document.getElementById('resetForm')?.addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const submitBtn = document.getElementById('submitBtn');
            
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match!');
                return false;
            }
            
            if (password.length < 6) {
                e.preventDefault();
                alert('Password must be at least 6 characters!');
                return false;
            }
            
            // Disable button and show loading
            submitBtn.disabled = true;
            submitBtn.textContent = 'Resetting Password...';
        });
    </script>
</body>
</html>

