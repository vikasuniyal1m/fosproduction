<?php
include 'db.php';
include 'admin-auth.php';

header('Content-Type: application/json');

$response = array(
    'total_imports' => 0,
    'successful_imports' => 0,
    'failed_imports' => 0,
    'last_import' => 'Never'
);

// Check if import_history table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'import_history'");
if ($tableCheck->num_rows > 0) {
    // Total imports
    $result = $conn->query("SELECT COUNT(*) as total FROM import_history");
    if ($result) {
        $response['total_imports'] = $result->fetch_assoc()['total'];
    }

    // Successful imports (completed)
    $result = $conn->query("SELECT COUNT(*) as successful FROM import_history WHERE status = 'completed'");
    if ($result) {
        $response['successful_imports'] = $result->fetch_assoc()['successful'];
    }

    // Failed imports
    $result = $conn->query("SELECT COUNT(*) as failed FROM import_history WHERE status = 'failed'");
    if ($result) {
        $response['failed_imports'] = $result->fetch_assoc()['failed'];
    }

    // Last import date
    $result = $conn->query("SELECT created_at FROM import_history ORDER BY created_at DESC LIMIT 1");
    if ($result && $result->num_rows > 0) {
        $last_import = $result->fetch_assoc()['created_at'];
        $response['last_import'] = date('M j, Y', strtotime($last_import));
    }
}

echo json_encode($response);
?>