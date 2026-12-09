<?php
include './includes/db.php';

// Check if running via web and restrict access if needed
if (php_sapi_name() !== 'cli') {
    // You might want to add authentication here for web access
    // For now, we'll just allow it but in production, secure this file
}

// Default accounts to create
$accounts = [
    [
        'name' => 'Harshdeep Singh',
        'email' => 'harshiprologic303@gmail.com',
        'password' => '123456',
        'role' => 'super_admin',
        'department' => 'IT',
        'phone' => '+1234567890'
    ],
    [
        'name' => 'Administrator',
        'email' => 'admin@cliftondaye.com',
        'password' => 'password123',
        'role' => 'admin',
        'department' => 'Administration',
        'phone' => '+1234567891'
    ],
    [
        'name' => 'Manager User',
        'email' => 'manager@cliftondaye.com',
        'password' => 'password123',
        'role' => 'manager',
        'department' => 'Sales',
        'phone' => '+1234567892'
    ],
    [
        'name' => 'Vendor Account',
        'email' => 'vendor@cliftondaye.com',
        'password' => 'password123',
        'role' => 'vendor',
        'department' => 'Vendor Relations',
        'phone' => '+1234567893',
        'vendor_id' => 1
    ],
    [
        'name' => 'Support Staff',
        'email' => 'support@cliftondaye.com',
        'password' => 'password123',
        'role' => 'support',
        'department' => 'Customer Support',
        'phone' => '+1234567894'
    ]
];

// Function to create admin user
function createAdminUser($conn, $userData) {
    // Check if user already exists
    $check_stmt = $conn->prepare("SELECT id FROM admin_users WHERE email = ?");
    $check_stmt->bind_param("s", $userData['email']);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows > 0) {
        return [
            'success' => false,
            'message' => "User with email {$userData['email']} already exists"
        ];
    }
    
    // Hash the password
    $hashed_password = password_hash($userData['password'], PASSWORD_DEFAULT);
    
    // Prepare the insert statement
    if (isset($userData['vendor_id'])) {
        $stmt = $conn->prepare("INSERT INTO admin_users (name, email, password, role, department, phone, vendor_id, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', NOW())");
        $stmt->bind_param("ssssssi", 
            $userData['name'], 
            $userData['email'], 
            $hashed_password, 
            $userData['role'],
            $userData['department'],
            $userData['phone'],
            $userData['vendor_id']
        );
    } else {
        $stmt = $conn->prepare("INSERT INTO admin_users (name, email, password, role, department, phone, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'active', NOW())");
        $stmt->bind_param("ssssss", 
            $userData['name'], 
            $userData['email'], 
            $hashed_password, 
            $userData['role'],
            $userData['department'],
            $userData['phone']
        );
    }
    
    if ($stmt->execute()) {
        $user_id = $conn->insert_id;
        
        // Log the activity if we have a session (web access)
        if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['admin_id'])) {
            $activity = "Created admin user: {$userData['email']} with role: {$userData['role']}";
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
            $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity, ip_address, user_agent) VALUES (?, ?, ?, ?)");
            $log_stmt->bind_param("isss", $_SESSION['admin_id'], $activity, $ip_address, $user_agent);
            $log_stmt->execute();
        }
        
        return [
            'success' => true,
            'message' => "✅ User created successfully - Email: {$userData['email']}, Password: {$userData['password']}, Role: {$userData['role']}",
            'user_id' => $user_id
        ];
    } else {
        return [
            'success' => false,
            'message' => "❌ Error creating user {$userData['email']}: " . $conn->error
        ];
    }
}

// HTML header for web access
if (php_sapi_name() !== 'cli') {
    echo '<!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Create Admin Accounts - Clifton Daye</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <style>
            body { background: #f8f9fa; padding: 20px; }
            .container { max-width: 800px; }
            .success { color: #198754; }
            .error { color: #dc3545; }
            .card { margin-bottom: 20px; }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0">Create Admin Accounts - Clifton Daye</h4>
                </div>
                <div class="card-body">';
}

// Process account creation
$results = [];
foreach ($accounts as $account) {
    $result = createAdminUser($conn, $account);
    $results[] = $result;
    
    if (php_sapi_name() !== 'cli') {
        $alert_class = $result['success'] ? 'alert-success' : 'alert-danger';
        echo "<div class='alert $alert_class'>{$result['message']}</div>";
    } else {
        echo $result['message'] . "\n";
    }
}

// Display summary
$success_count = count(array_filter($results, function($r) { return $r['success']; }));
$total_count = count($results);

if (php_sapi_name() !== 'cli') {
    echo "<hr><div class='alert alert-info'>";
    echo "<strong>Summary:</strong> $success_count out of $total_count accounts created successfully.";
    echo "</div>";

    // Add form to create custom accounts
    echo '
    <hr>
    <h5>Create Custom Account</h5>
    <form method="POST" class="row g-3">
        <div class="col-md-6">
            <label class="form-label">Name</label>
            <input type="text" name="name" class="form-control" required>
        </div>
        <div class="col-md-6">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control" required>
        </div>
        <div class="col-md-6">
            <label class="form-label">Password</label>
            <input type="text" name="password" class="form-control" required>
        </div>
        <div class="col-md-6">
            <label class="form-label">Role</label>
            <select name="role" class="form-select" required>
                <option value="admin">Administrator</option>
                <option value="manager">Manager</option>
                <option value="vendor">Vendor</option>
                <option value="support">Support Staff</option>
                <option value="super_admin">Super Admin</option>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label">Department</label>
            <input type="text" name="department" class="form-control">
        </div>
        <div class="col-md-6">
            <label class="form-label">Phone</label>
            <input type="text" name="phone" class="form-control">
        </div>
        <div class="col-md-6">
            <label class="form-label">Vendor ID (for vendor role)</label>
            <input type="number" name="vendor_id" class="form-control">
        </div>
        <div class="col-12">
            <button type="submit" name="create_custom" class="btn btn-success">Create Custom Account</button>
        </div>
    </form>';

    // Handle custom account creation
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_custom'])) {
        $custom_account = [
            'name' => $_POST['name'],
            'email' => $_POST['email'],
            'password' => $_POST['password'],
            'role' => $_POST['role'],
            'department' => $_POST['department'] ?? '',
            'phone' => $_POST['phone'] ?? '',
            'vendor_id' => !empty($_POST['vendor_id']) ? intval($_POST['vendor_id']) : null
        ];
        
        $result = createAdminUser($conn, $custom_account);
        $alert_class = $result['success'] ? 'alert-success' : 'alert-danger';
        echo "<div class='alert $alert_class mt-3'>{$result['message']}</div>";
    }

    echo '</div></div></div></body></html>';
} else {
    // CLI output
    echo "\n\n=== SUMMARY ===\n";
    echo "Successfully created: $success_count/$total_count accounts\n";
    
    if ($success_count < $total_count) {
        echo "\nFailed accounts:\n";
        foreach ($results as $result) {
            if (!$result['success']) {
                echo "- {$result['message']}\n";
            }
        }
    }
}

$conn->close();
?>