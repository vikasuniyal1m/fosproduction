<?php
/**
 * Authentication Helper Functions
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/response.php';

/**
 * Verify user authentication token
 * Prefer: Authorization: Bearer <token> or X-Auth-Token header
 * Legacy fallback: ?token= / POST token (remove after app ships header-only)
 */
function verifyAuth($required = true) {
    $headers = array_change_key_case(getallheaders() ?: [], CASE_LOWER);
    $token = null;
    
    $authHeader = null;
    if (!empty($headers['authorization'])) {
        $authHeader = $headers['authorization'];
    } elseif (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $authHeader = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    
    if ($authHeader && preg_match('/Bearer\s+(\S+)/i', $authHeader, $matches)) {
        $token = trim($matches[1]);
    }

    if (!$token && !empty($headers['x-auth-token'])) {
        $token = trim($headers['x-auth-token']);
    }
    if (!$token && !empty($_SERVER['HTTP_X_AUTH_TOKEN'])) {
        $token = trim($_SERVER['HTTP_X_AUTH_TOKEN']);
    }
    
    // Legacy fallback (query/body) — disable via ALLOW_QUERY_TOKEN=0 in .env
    $allowQuery = !defined('ALLOW_QUERY_TOKEN') || ALLOW_QUERY_TOKEN;
    if ($allowQuery && !$token && isset($_GET['token'])) {
        $token = $_GET['token'];
    }
    if ($allowQuery && !$token && isset($_POST['token'])) {
        $token = $_POST['token'];
    }
    
    if (!$token && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['DELETE', 'PUT', 'PATCH'], true)) {
        $input = file_get_contents('php://input');
        if ($input) {
            $data = json_decode($input, true);
            if (isset($data['token'])) {
                $token = $data['token'];
            }
        }
    }
    
    if (!$token) {
        if ($required) {
            sendUnauthorized('Authentication token required');
        }
        return null;
    }
    
    global $conn;
    
    if (!$conn || $conn->connect_error) {
        sendInternalServerError('Database connection failed');
    }
    
    try {
        $stmt = $conn->prepare("SELECT id, name, email, phone, status FROM users WHERE api_token = ? AND status = 'active' AND (token_expires_at IS NULL OR token_expires_at > NOW())");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            if ($required) {
                sendUnauthorized('Invalid or expired token');
            }
            return null;
        }
        
        return $result->fetch_assoc();
    } catch (Exception $e) {
        if ($required) {
            sendInternalServerError('Token verification failed');
        }
        return null;
    }
}

/**
 * Generate API token for user
 */
function generateToken($userId) {
    global $conn;
    
    if (!$conn || $conn->connect_error) {
        throw new Exception('Database connection failed');
    }
    
    try {
        $token = bin2hex(random_bytes(32));
        $stmt = $conn->prepare("UPDATE users SET api_token = ?, token_expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id = ?");
        $stmt->bind_param("si", $token, $userId);
        $stmt->execute();
        return $token;
    } catch (Exception $e) {
        throw new Exception('Failed to generate token: ' . $e->getMessage());
    }
}

function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

function validatePhone($phone) {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    return preg_match('/^[0-9]{10,15}$/', $phone);
}

function getCurrentUserId() {
    static $cachedUserId = null;
    
    if ($cachedUserId !== null) {
        return $cachedUserId;
    }
    
    try {
        $user = verifyAuth();
        if ($user === null) {
            throw new Exception('User not authenticated');
        }
        $cachedUserId = $user['id'];
        return $cachedUserId;
    } catch (Exception $e) {
        sendInternalServerError('Failed to get current user ID: ' . $e->getMessage());
    }
}

?>
