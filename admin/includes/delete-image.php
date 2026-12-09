<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: ../products-list.php');
    exit;
}

if (isset($_GET['id']) && isset($_GET['product_id'])) {
    $image_id = intval($_GET['id']);
    $product_id = intval($_GET['product_id']);
    
    // Get image info - FIXED: Use image_url
    $sql = "SELECT image_url FROM product_images WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $image_id);
    $stmt->execute();
    $image = $stmt->get_result()->fetch_assoc();
    
    if ($image) {
        // Delete from database
        $delete_sql = "DELETE FROM product_images WHERE id = ?";
        $stmt = $conn->prepare($delete_sql);
        $stmt->bind_param("i", $image_id);
        
        if ($stmt->execute()) {
            // Delete file - FIXED: Use image_url
            $file_path = "../uploads/products/" . $image['image_url'];
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            $_SESSION['success'] = 'Image deleted successfully';
        }
    }
}

header("Location: ../edit-product.php?id=$product_id");
exit;
?>