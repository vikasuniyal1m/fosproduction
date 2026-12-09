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
    
    // Reset all images
    $reset_sql = "UPDATE product_images SET is_primary = 0 WHERE product_id = ?";
    $stmt = $conn->prepare($reset_sql);
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    
    // Set new primary
    $primary_sql = "UPDATE product_images SET is_primary = 1 WHERE id = ? AND product_id = ?";
    $stmt = $conn->prepare($primary_sql);
    $stmt->bind_param("ii", $image_id, $product_id);
    $stmt->execute();
    
    $_SESSION['success'] = 'Primary image updated successfully';
}

header("Location: ../edit-product.php?id=$product_id");
exit;
?>