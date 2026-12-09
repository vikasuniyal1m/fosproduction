<?php
/**
 * Test Password Reset
 * This file helps test if password was actually updated
 */

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/includes/db.php';

$email = $_GET['email'] ?? '';
$testPassword = $_GET['password'] ?? '';

?>
<!DOCTYPE html>
<html>
<head>
    <title>Test Password Reset</title>
    <style>
        body { font-family: Arial; max-width: 800px; margin: 50px auto; padding: 20px; }
        .box { background: #f5f5f5; padding: 20px; margin: 20px 0; border-radius: 8px; }
        .success { background: #d4edda; }
        .error { background: #f8d7da; }
        input { padding: 8px; width: 300px; margin: 5px 0; }
        button { padding: 10px 20px; background: #007bff; color: white; border: none; cursor: pointer; }
    </style>
</head>
<body>
    <h1>Test Password Reset</h1>
    
    <form method="GET">
        <div class="box">
            <label>Email:</label><br>
            <input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
        </div>
        <div class="box">
            <label>Password to Test:</label><br>
            <input type="password" name="password" value="<?php echo htmlspecialchars($testPassword); ?>" required>
        </div>
        <button type="submit">Test Password</button>
    </form>
    
    <?php if (!empty($email) && !empty($testPassword)): ?>
        <?php
        $stmt = $conn->prepare("SELECT id, email, password, status FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            echo '<div class="box error">User not found with email: ' . htmlspecialchars($email) . '</div>';
        } else {
            $user = $result->fetch_assoc();
            $passwordMatch = password_verify($testPassword, $user['password']);
            
            echo '<div class="box ' . ($passwordMatch ? 'success' : 'error') . '">';
            echo '<h3>Test Results:</h3>';
            echo '<p><strong>User ID:</strong> ' . $user['id'] . '</p>';
            echo '<p><strong>Email:</strong> ' . htmlspecialchars($user['email']) . '</p>';
            echo '<p><strong>Status:</strong> ' . htmlspecialchars($user['status']) . '</p>';
            echo '<p><strong>Password Hash:</strong> ' . substr($user['password'], 0, 20) . '...' . '</p>';
            echo '<p><strong>Password Match:</strong> ' . ($passwordMatch ? '✅ YES - Password is correct!' : '❌ NO - Password does not match!') . '</p>';
            echo '</div>';
            
            // Also check reset_token
            $tokenCheck = $conn->prepare("SELECT reset_token, reset_token_expires FROM users WHERE id = ?");
            $tokenCheck->bind_param("i", $user['id']);
            $tokenCheck->execute();
            $tokenResult = $tokenCheck->get_result();
            $tokenData = $tokenResult->fetch_assoc();
            
            echo '<div class="box">';
            echo '<h3>Reset Token Status:</h3>';
            echo '<p><strong>Reset Token:</strong> ' . ($tokenData['reset_token'] ? substr($tokenData['reset_token'], 0, 20) . '...' : 'NULL (cleared)') . '</p>';
            echo '<p><strong>Token Expires:</strong> ' . ($tokenData['reset_token_expires'] ?? 'NULL') . '</p>';
            echo '</div>';
        }
        $stmt->close();
        ?>
    <?php endif; ?>
</body>
</html>

