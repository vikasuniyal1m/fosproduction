<?php
/**
 * Google Login API
 * POST /api/auth/google-login.php
 * 
 * Handles Google Sign-In authentication from Flutter app
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/rate_limit.php';
require_once __DIR__ . '/../helpers/sanitize.php';
require_once __DIR__ . '/../helpers/auth.php';

enforceRateLimit('social_login', 10, 60);

// Only allow POST method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', null, 405);
}

// Get input data
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    sendError('Invalid JSON input', null, 400);
}

// Validate required fields
$providerId = $input['provider_id'] ?? '';
$email = $input['email'] ?? '';
$name = $input['name'] ?? 'Google User';
$photoUrl = $input['photo_url'] ?? null;
$idToken = $input['id_token'] ?? null;
$accessToken = $input['access_token'] ?? null;

if (empty($providerId) || empty($email)) {
    sendValidationError([
        'provider_id' => empty($providerId) ? 'Provider ID is required' : '',
        'email' => empty($email) ? 'Email is required' : ''
    ]);
}

try {
    global $conn;
    
    // Check if user exists with this Google ID
    $stmt = $conn->prepare("SELECT * FROM users WHERE provider = 'google' AND provider_id = ?");
    $stmt->bind_param("s", $providerId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    // If not found by provider_id, check by email
    if (!$user && $email) {
        $stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        
        // If found by email, update with Google info
        if ($user) {
            $stmt = $conn->prepare("UPDATE users SET provider = 'google', provider_id = ?, photo_url = COALESCE(photo_url, ?), is_social_user = TRUE, email_verified_at = COALESCE(email_verified_at, NOW()), updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("ssi", $providerId, $photoUrl, $user['id']);
            $stmt->execute();
        }
    }
    
    // Create new user if not found
    if (!$user) {
        $stmt = $conn->prepare("INSERT INTO users (name, email, provider, provider_id, photo_url, is_social_user, email_verified_at, status, created_at) VALUES (?, ?, 'google', ?, ?, TRUE, NOW(), 'active', NOW())");
        $stmt->bind_param("ssss", $name, $email, $providerId, $photoUrl);
        $stmt->execute();
        $userId = $conn->insert_id;
        
        // Fetch the new user
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
    } else {
        // Update last login
        $columnCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'last_login'");
        if ($columnCheck && $columnCheck->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
            $stmt->bind_param("i", $user['id']);
            $stmt->execute();
        }
    }
    
    // Check account status
    if ($user['status'] !== 'active') {
        sendError('Account is inactive. Please contact support.');
    }
    
    // Generate API token
    $apiToken = generateToken($user['id']);
    
    // Prepare user data
    $userData = [
        'id' => $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'phone' => $user['phone'] ?? null,
        'photo_url' => $user['photo_url'] ?? $photoUrl,
        'is_social_user' => true,
        'provider' => 'google',
        'status' => $user['status'],
        'created_at' => $user['created_at']
    ];
    
    sendSuccess('Login successful', [
        'user' => $userData,
        'token' => $apiToken
    ]);
    
} catch (Exception $e) {
    error_log('Google Login Error: ' . $e->getMessage());
    sendError('An error occurred during login', null, 500);
}
?>
