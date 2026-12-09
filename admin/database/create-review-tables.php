<?php
/**
 * Create Review Engagement Tables
 * Run this script to create review_likes and review_reports tables
 * 
 * Usage: php create-review-tables.php
 * Or access via browser: http://your-domain/database/create-review-tables.php
 */

require_once __DIR__ . '/../includes/db.php';

// Read SQL file
$sqlFile = __DIR__ . '/review_engagement_tables.sql';
if (!file_exists($sqlFile)) {
    die("Error: SQL file not found at $sqlFile\n");
}

$sql = file_get_contents($sqlFile);

// Remove comments and split by semicolon
$sql = preg_replace('/--.*$/m', '', $sql);
$statements = array_filter(
    array_map('trim', explode(';', $sql)),
    function($stmt) {
        return !empty($stmt) && !preg_match('/^\s*$/', $stmt);
    }
);

$success = true;
$errors = [];

foreach ($statements as $statement) {
    if (empty(trim($statement))) {
        continue;
    }
    
    try {
        if ($conn->query($statement)) {
            echo "✓ Executed successfully\n";
        } else {
            $error = $conn->error;
            // Check if table already exists (error 1050)
            if (strpos($error, 'already exists') !== false || $conn->errno == 1050) {
                echo "⚠ Table already exists (skipping)\n";
            } else {
                $success = false;
                $errors[] = $error;
                echo "✗ Error: $error\n";
            }
        }
    } catch (Exception $e) {
        // Check if table already exists
        if (strpos($e->getMessage(), 'already exists') !== false || $conn->errno == 1050) {
            echo "⚠ Table already exists (skipping)\n";
        } else {
            $success = false;
            $errors[] = $e->getMessage();
            echo "✗ Exception: " . $e->getMessage() . "\n";
        }
    }
}

echo "\n" . str_repeat("=", 50) . "\n";

if ($success && empty($errors)) {
    echo "✓ SUCCESS: Review engagement tables created successfully!\n";
    echo "\nTables created:\n";
    echo "  - review_likes\n";
    echo "  - review_reports\n";
} else {
    echo "⚠ WARNING: Some errors occurred:\n";
    foreach ($errors as $error) {
        echo "  - $error\n";
    }
    echo "\nNote: If tables already exist, this is normal.\n";
}

echo str_repeat("=", 50) . "\n";

$conn->close();
?>

