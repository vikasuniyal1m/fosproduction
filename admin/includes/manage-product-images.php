<?php
// includes/manage-product-images.php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

// Check authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$action = $_POST['action'] ?? '';

if ($action === 'delete') {
    deleteImage($conn);
} elseif ($action === 'set_primary') {
    setPrimaryImage($conn);
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
}

function deleteImage($conn) {
    $image_id = intval($_POST['id']);
    $product_id = intval($_POST['product_id']);
    $image_url = $conn->real_escape_string($_POST['image_url'] ?? '');
    
    try {
        $conn->begin_transaction();
        
        // Get image info
        $check_sql = "SELECT * FROM product_images WHERE id = ? AND product_id = ?";
        $stmt = $conn->prepare($check_sql);
        $stmt->bind_param("ii", $image_id, $product_id);
        $stmt->execute();
        $image = $stmt->get_result()->fetch_assoc();
        
        if (!$image) {
            throw new Exception("Image not found");
        }
        
        $is_primary = $image['is_primary'];
        
        // Delete from database
        $delete_sql = "DELETE FROM product_images WHERE id = ?";
        $stmt = $conn->prepare($delete_sql);
        $stmt->bind_param("i", $image_id);
        $stmt->execute();
        
        // Delete physical file
        $file_path = "../uploads/products/" . $image_url;
        if (file_exists($file_path)) {
            unlink($file_path);
        }
        
        // If deleted image was primary, set another as primary
        if ($is_primary) {
            $new_primary_sql = "UPDATE product_images SET is_primary = 1 WHERE product_id = ? ORDER BY id ASC LIMIT 1";
            $stmt = $conn->prepare($new_primary_sql);
            $stmt->bind_param("i", $product_id);
            $stmt->execute();
        }
        
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Image deleted successfully']);
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function setPrimaryImage($conn) {
    $image_id = intval($_POST['id']);
    $product_id = intval($_POST['product_id']);
    
    try {
        $conn->begin_transaction();
        
        // Remove primary flag from all images
        $remove_sql = "UPDATE product_images SET is_primary = 0 WHERE product_id = ?";
        $stmt = $conn->prepare($remove_sql);
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        
        // Set new primary image
        $set_sql = "UPDATE product_images SET is_primary = 1 WHERE id = ? AND product_id = ?";
        $stmt = $conn->prepare($set_sql);
        $stmt->bind_param("ii", $image_id, $product_id);
        $stmt->execute();
        
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Primary image updated successfully']);
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
?>