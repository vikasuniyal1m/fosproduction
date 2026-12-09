<?php
session_start();
require_once 'db.php';

// Check authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get form data
$name = trim($_POST['name'] ?? '');
$description = trim($_POST['description'] ?? '');
$parent_id = intval($_POST['parent_id'] ?? 0);
$status = $_POST['status'] ?? 'active';
$category_id = isset($_POST['category_id']) ? intval($_POST['category_id']) : 0;

// Validate required fields
if (empty($name)) {
    echo json_encode(['success' => false, 'message' => 'Category name is required']);
    exit;
}

try {
    // Check if category name already exists (excluding current category for edits)
    if ($category_id > 0) {
        $check_sql = "SELECT id FROM categories WHERE name = ? AND id != ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("si", $name, $category_id);
    } else {
        $check_sql = "SELECT id FROM categories WHERE name = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("s", $name);
    }
    
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Category name already exists']);
        exit;
    }

    // Handle parent_id - set to NULL if 0, otherwise use the value
    $final_parent_id = ($parent_id === 0) ? NULL : $parent_id;

    if ($category_id > 0) {
        // Update existing category
        $sql = "UPDATE categories SET name = ?, description = ?, parent_id = ?, status = ?, updated_at = NOW() WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssisi", $name, $description, $final_parent_id, $status, $category_id);
        $message = 'Category updated successfully';
    } else {
        // Insert new category - generate slug
        $slug = generateSlug($name, $conn);
        
        $sql = "INSERT INTO categories (name, slug, description, parent_id, status, created_at) VALUES (?, ?, ?, ?, ?, NOW())";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssis", $name, $slug, $description, $final_parent_id, $status);
        $message = 'Category added successfully';
    }

    if ($stmt->execute()) {
        echo json_encode([
            'success' => true, 
            'message' => $message
        ]);
    } else {
        throw new Exception('Database error: ' . $stmt->error);
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false, 
        'message' => $e->getMessage()
    ]);
}

$conn->close();

// Function to generate unique slug
function generateSlug($name, $conn) {
    $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
    $original_slug = $slug;
    $counter = 1;

    // Check if slug exists and make it unique
    while (true) {
        $check = $conn->query("SELECT id FROM categories WHERE slug = '$slug'");
        if ($check->num_rows === 0) {
            break;
        }
        $slug = $original_slug . '-' . $counter;
        $counter++;
    }

    return $slug;
}
?>