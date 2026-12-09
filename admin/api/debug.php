<?php
/**
 * Simple Debug File - Shows what's happening
 */

// Don't send JSON headers
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<pre style='background:#000;color:#0f0;padding:20px;font-family:monospace;'>";
echo "=== API DEBUG TEST ===\n\n";

// Test 1: File paths
echo "[1] Checking file paths...\n";
echo "Current directory: " . __DIR__ . "\n";
echo "Config path: " . __DIR__ . '/config.php' . "\n";
echo "Config exists: " . (file_exists(__DIR__ . '/config.php') ? 'YES' : 'NO') . "\n\n";

// Test 2: Try to load config
echo "[2] Loading config.php...\n";
try {
    // Suppress headers temporarily
    ob_start();
    require_once __DIR__ . '/config.php';
    $output = ob_get_clean();
    
    if ($output) {
        echo "WARNING: config.php output: " . htmlspecialchars($output) . "\n";
    }
    
    echo "Config loaded successfully\n";
    echo "BASE_URL: " . (defined('BASE_URL') ? BASE_URL : 'NOT DEFINED') . "\n";
    echo "Database connection: " . (isset($conn) ? 'EXISTS' : 'NOT FOUND') . "\n";
    
    if (isset($conn)) {
        if ($conn->connect_error) {
            echo "Database ERROR: " . $conn->connect_error . "\n";
        } else {
            echo "Database connected: YES\n";
            
            // Test query
            $result = $conn->query("SELECT COUNT(*) as cnt FROM categories");
            if ($result) {
                $row = $result->fetch_assoc();
                echo "Categories count: " . $row['cnt'] . "\n";
            } else {
                echo "Query failed: " . $conn->error . "\n";
            }
        }
    }
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
} catch (Error $e) {
    echo "FATAL ERROR: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
}

echo "\n[3] Testing Categories API...\n";

// Reset everything
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['status' => 'active'];

try {
    // Load response helper
    require_once __DIR__ . '/helpers/response.php';
    echo "Response helper loaded\n";
    
    // Now try the API
    ob_start();
    require_once __DIR__ . '/categories/list.php';
    $apiOutput = ob_get_clean();
    
    echo "API executed\n";
    echo "Output length: " . strlen($apiOutput) . " bytes\n";
    echo "Output preview: " . htmlspecialchars(substr($apiOutput, 0, 200)) . "...\n\n";
    
    // Try to decode
    $json = json_decode($apiOutput, true);
    if ($json) {
        echo "✓ Valid JSON!\n";
        echo "Success: " . ($json['success'] ? 'YES' : 'NO') . "\n";
        echo "Message: " . $json['message'] . "\n";
        if (isset($json['data']['categories'])) {
            echo "Categories found: " . count($json['data']['categories']) . "\n";
        }
    } else {
        echo "✗ Invalid JSON or error\n";
        echo "JSON Error: " . json_last_error_msg() . "\n";
    }
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
} catch (Error $e) {
    echo "FATAL ERROR: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
}

echo "\n=== DEBUG COMPLETE ===\n";
echo "</pre>";

?>

