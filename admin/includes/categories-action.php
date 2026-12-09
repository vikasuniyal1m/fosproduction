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

$action = $_POST['action'] ?? '';
$category_id = intval($_POST['id'] ?? 0);

if (!$category_id) {
    echo json_encode(['success' => false, 'message' => 'Category ID is required']);
    exit;
}

try {
    switch ($action) {
        case 'toggle_status':
            $new_status = $_POST['status'] ?? '';
            if (!in_array($new_status, ['active', 'inactive'])) {
                throw new Exception('Invalid status');
            }
            
            $stmt = $conn->prepare("UPDATE categories SET status = ? WHERE id = ?");
            $stmt->bind_param("si", $new_status, $category_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Status updated successfully']);
            } else {
                throw new Exception('Failed to update status');
            }
            break;
            
        case 'delete':
            // Check if category has products
            $check_products = $conn->prepare("SELECT COUNT(*) as product_count FROM products WHERE category_id = ?");
            $check_products->bind_param("i", $category_id);
            $check_products->execute();
            $result = $check_products->get_result()->fetch_assoc();
            
            if ($result['product_count'] > 0) {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Cannot delete category. It contains ' . $result['product_count'] . ' product(s). Move products to another category first.'
                ]);
                exit;
            }
            
            // Check if category has subcategories
            $check_subcategories = $conn->prepare("SELECT COUNT(*) as subcategory_count FROM categories WHERE parent_id = ?");
            $check_subcategories->bind_param("i", $category_id);
            $check_subcategories->execute();
            $sub_result = $check_subcategories->get_result()->fetch_assoc();
            
            if ($sub_result['subcategory_count'] > 0) {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Cannot delete category. It has ' . $sub_result['subcategory_count'] . ' subcategory(s). Delete or move subcategories first.'
                ]);
                exit;
            }
            
            // Delete category
            $stmt = $conn->prepare("DELETE FROM categories WHERE id = ?");
            $stmt->bind_param("i", $category_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Category deleted successfully']);
            } else {
                throw new Exception('Failed to delete category');
            }
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>