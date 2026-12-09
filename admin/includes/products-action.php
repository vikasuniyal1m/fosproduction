<?php
include './db.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$action = $_POST['action'] ?? '';
$id = intval($_POST['id'] ?? 0);

if (!$id) {
    echo json_encode(['success' => false, 'message' => 'Invalid product ID']);
    exit;
}

try {
    switch($action) {
        case 'toggle_status':
            $new_status = $_POST['status'] ?? '';
            if (!in_array($new_status, ['active', 'inactive', 'draft'])) {
                throw new Exception('Invalid status');
            }
            
            $stmt = $conn->prepare("UPDATE products SET status = ?, updated_at = NOW() WHERE id = ?");
            $stmt->bind_param('si', $new_status, $id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Product status updated successfully']);
            } else {
                throw new Exception('Failed to update status');
            }
            break;
            
        case 'toggle_featured':
            $featured = intval($_POST['featured'] ?? 0);
            
            $stmt = $conn->prepare("UPDATE products SET featured = ?, updated_at = NOW() WHERE id = ?");
            $stmt->bind_param('ii', $featured, $id);
            
            if ($stmt->execute()) {
                $message = $featured ? 'Product marked as featured' : 'Product removed from featured';
                echo json_encode(['success' => true, 'message' => $message]);
            } else {
                throw new Exception('Failed to update featured status');
            }
            break;
            
        case 'delete':
            // Start transaction
            $conn->begin_transaction();
            
            try {
                // Delete product images from database
                $conn->query("DELETE FROM product_images WHERE product_id = $id");
                
                // Delete product variants
                $conn->query("DELETE FROM product_variants WHERE product_id = $id");
                
                // Delete product
                $delete_stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
                $delete_stmt->bind_param('i', $id);
                
                if ($delete_stmt->execute()) {
                    $conn->commit();
                    echo json_encode(['success' => true, 'message' => 'Product deleted successfully']);
                } else {
                    throw new Exception('Failed to delete product');
                }
            } catch (Exception $e) {
                $conn->rollback();
                throw new Exception('Failed to delete product: ' . $e->getMessage());
            }
            break;
            
        default:
            throw new Exception('Invalid action');
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>