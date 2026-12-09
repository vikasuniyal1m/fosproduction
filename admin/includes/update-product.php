<?php
// includes/update-product.php
session_start();
require_once 'db.php';
require_once __DIR__ . '/digital-file-helper.php';

// Check authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    $_SESSION['error'] = 'Unauthorized access';
    header('Location: ../products-list.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['error'] = 'Invalid request method';
    header('Location: ../products-list.php');
    exit;
}

try {
    // Get basic product data
    $product_id = intval($_POST['product_id']);
    $name = trim($_POST['name']);
    $sku = trim($_POST['sku']);
    $price = floatval($_POST['price']);
    $is_digital = isset($_POST['is_digital']) ? intval($_POST['is_digital']) : 0;
    
    // Basic validation
    if (empty($name) || empty($sku) || $price <= 0 || $product_id <= 0) {
        throw new Exception('Please fill all required fields');
    }
    
    // Generate slug
    $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
    
    // Make slug unique
    $slug_check = $conn->query("SELECT id FROM products WHERE slug = '$slug' AND id != $product_id");
    if ($slug_check && $slug_check->num_rows > 0) {
        $slug = $slug . '-' . $product_id;
    }
    
    // Check if SKU exists for other products
    $escaped_sku = $conn->real_escape_string($sku);
    $check_result = $conn->query("SELECT id FROM products WHERE sku = '$escaped_sku' AND id != $product_id");
    if ($check_result && $check_result->num_rows > 0) {
        throw new Exception('SKU already exists');
    }
    
    // Get other fields
    $description = $conn->real_escape_string(trim($_POST['description'] ?? ''));
    $short_description = $conn->real_escape_string(trim($_POST['short_description'] ?? ''));
    
    // Handle sale_price properly
    $sale_price_value = !empty($_POST['sale_price']) ? floatval($_POST['sale_price']) : null;
    $sale_price_sql = $sale_price_value !== null ? $sale_price_value : 'NULL';
    
    $stock_tracked = isset($_POST['stock_quantity']) && $_POST['stock_quantity'] !== '';
    $stock_quantity_sql = $stock_tracked ? max(0, intval($_POST['stock_quantity'])) : 'NULL';
    $low_stock_threshold = intval($_POST['low_stock_threshold'] ?? 5);
    $category_id = intval($_POST['category_id'] ?? 0);
    $status = $conn->real_escape_string($_POST['status'] ?? 'active');
    $featured = isset($_POST['featured']) ? 1 : 0;
    $meta_title = $conn->real_escape_string(trim($_POST['meta_title'] ?? ''));
    $meta_description = $conn->real_escape_string(trim($_POST['meta_description'] ?? ''));
    
    // Escape name and sku for main query
    $escaped_name = $conn->real_escape_string($name);
    
    // Build SQL query
    $sql = "UPDATE products SET 
        name = '$escaped_name',
        slug = '$slug',
        sku = '$escaped_sku',
        description = '$description',
        short_description = '$short_description',
        price = $price,
        sale_price = $sale_price_sql,
        stock_quantity = $stock_quantity_sql,
        low_stock_threshold = $low_stock_threshold,
        category_id = $category_id,
        status = '$status',
        featured = $featured,
        meta_title = '$meta_title',
        meta_description = '$meta_description',
        is_digital = $is_digital,
        updated_at = NOW()
        WHERE id = $product_id";
    
    if (!$conn->query($sql)) {
        throw new Exception('Database error: ' . $conn->error);
    }
    
    // Handle Banner Image Upload/Delete
    $delete_banner = isset($_POST['delete_banner_image']) && $_POST['delete_banner_image'] == '1';
    
    if ($delete_banner) {
        // Delete existing banner image
        $banner_query = $conn->query("SELECT id, image_url FROM product_images WHERE product_id = $product_id AND image_url LIKE 'banner_%'");
        if ($banner_query && $banner = $banner_query->fetch_assoc()) {
            $banner_path = "../uploads/products/" . $banner['image_url'];
            if (file_exists($banner_path)) {
                @unlink($banner_path);
            }
            $conn->query("DELETE FROM product_images WHERE id = " . $banner['id']);
        }
    }
    
    // Upload new banner image
    if ($is_digital == 1 && isset($_FILES['banner_image']) && $_FILES['banner_image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = "../uploads/products/";
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $file_extension = strtolower(pathinfo($_FILES['banner_image']['name'], PATHINFO_EXTENSION));
        $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        
        if (in_array($file_extension, $allowed_types)) {
            // Validate file size (max 2MB)
            if ($_FILES['banner_image']['size'] <= 2 * 1024 * 1024) {
                // Delete old banner if exists
                $old_banner = $conn->query("SELECT id, image_url FROM product_images WHERE product_id = $product_id AND image_url LIKE 'banner_%'");
                if ($old_banner && $old = $old_banner->fetch_assoc()) {
                    $old_path = "../uploads/products/" . $old['image_url'];
                    if (file_exists($old_path)) {
                        @unlink($old_path);
                    }
                    $conn->query("DELETE FROM product_images WHERE id = " . $old['id']);
                }
                
                $filename = 'banner_' . uniqid() . '_' . time() . '.' . $file_extension;
                $filepath = $upload_dir . $filename;
                
                if (move_uploaded_file($_FILES['banner_image']['tmp_name'], $filepath)) {
                    $conn->query("INSERT INTO product_images (product_id, image_url, is_primary) VALUES ($product_id, '$filename', 0)");
                }
            }
        }
    }
    
    // Handle Gallery Images Upload
    if (!empty($_FILES['additional_images']['name'][0])) {
        $upload_dir = "../uploads/products/";
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        // Check if this is the first image (to set as primary)
        $existing_images = $conn->query("SELECT COUNT(*) as count FROM product_images WHERE product_id = $product_id AND image_url NOT LIKE 'banner_%'");
        $existing_count = $existing_images ? $existing_images->fetch_assoc()['count'] : 0;
        $is_primary = ($existing_count == 0) ? 1 : 0;
        
        foreach ($_FILES['additional_images']['tmp_name'] as $key => $tmp_name) {
            if ($_FILES['additional_images']['error'][$key] === UPLOAD_ERR_OK) {
                $file_extension = pathinfo($_FILES['additional_images']['name'][$key], PATHINFO_EXTENSION);
                $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                
                if (in_array(strtolower($file_extension), $allowed_types)) {
                    // Validate image size (max 5MB)
                    if ($_FILES['additional_images']['size'][$key] <= 5 * 1024 * 1024) {
                        $filename = uniqid() . '_' . time() . '_' . $key . '.' . $file_extension;
                        $filepath = $upload_dir . $filename;
                        
                        if (move_uploaded_file($tmp_name, $filepath)) {
                            $conn->query("INSERT INTO product_images (product_id, image_url, is_primary) VALUES ($product_id, '$filename', $is_primary)");
                            $is_primary = 0; // Only first image is primary
                        }
                    }
                }
            }
        }
    }
    
    // Handle Digital Files (Multiple)
    // Get current digital files – use safeDecodeDigitalFilePath to unwind any recursive encoding
    $delete_indices = isset($_POST['delete_digital_files']) ? $_POST['delete_digital_files'] : [];
    $remaining_files = [];
    $current_files = [];
    $current_files_query = $conn->query("SELECT digital_file_path FROM products WHERE id = $product_id");
    if ($current_files_query && $current_data = $current_files_query->fetch_assoc()) {
        if (!empty($current_data['digital_file_path'])) {
            $current_files = safeDecodeDigitalFilePath($current_data['digital_file_path']);
        }
    }
    
    foreach ($current_files as $index => $file) {
        if (!in_array($index, $delete_indices)) {
            $remaining_files[] = $file;
        } else {
            // Delete physical file
            $file_path = "../uploads/digital_products/" . $file;
            if (file_exists($file_path)) {
                @unlink($file_path);
            }
        }
    }
    
    // Handle new digital file uploads
    $new_files = [];
    if (!empty($_FILES['digital_files']['name'][0])) {
        $uploadDir = '../uploads/digital_products/';
        
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $allowed_types = ['mp3', 'mp4', 'pdf', 'zip', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
        
        foreach ($_FILES['digital_files']['tmp_name'] as $key => $tmp_name) {
            if ($_FILES['digital_files']['error'][$key] === UPLOAD_ERR_OK) {
                $original_name = $_FILES['digital_files']['name'][$key];
                $file_extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
                
                if (in_array($file_extension, $allowed_types)) {
                    // Validate file size (max 100MB)
                    if ($_FILES['digital_files']['size'][$key] <= 100 * 1024 * 1024) {
                        $fileName = uniqid() . '_' . time() . '_' . $key . '.' . $file_extension;
                        $filePath = $uploadDir . $fileName;
                        
                        if (move_uploaded_file($tmp_name, $filePath)) {
                            $new_files[] = $fileName;
                        }
                    }
                }
            }
        }
    }
    
    // Merge remaining files with new files
    $all_files = array_values(array_unique(array_merge($remaining_files, $new_files)));
    $digital_file_path = !empty($all_files) ? json_encode($all_files) : null;
    
    // Update digital file path in database – use prepared statement to avoid backslash escaping issues
    $dfpStmt = $conn->prepare("UPDATE products SET digital_file_path = ? WHERE id = ?");
    $dfpStmt->bind_param('si', $digital_file_path, $product_id);
    $dfpStmt->execute();
    $dfpStmt->close();
    
    $_SESSION['success'] = 'Product updated successfully!';
    
    // Handle delete individual image (if called via AJAX)
    if (isset($_POST['ajax_delete_image']) && $_POST['ajax_delete_image'] == '1') {
        $image_id = intval($_POST['image_id']);
        $image_url = $conn->real_escape_string($_POST['image_url']);
        
        // Get image info
        $img_query = $conn->query("SELECT * FROM product_images WHERE id = $image_id AND product_id = $product_id");
        if ($img_query && $image = $img_query->fetch_assoc()) {
            // Delete physical file
            $file_path = "../uploads/products/" . $image['image_url'];
            if (file_exists($file_path)) {
                @unlink($file_path);
            }
            
            // Delete from database
            $conn->query("DELETE FROM product_images WHERE id = $image_id");
            
            // If deleted image was primary, set another as primary
            if ($image['is_primary'] == 1) {
                $conn->query("UPDATE product_images SET is_primary = 1 WHERE product_id = $product_id ORDER BY id ASC LIMIT 1");
            }
        }
        echo json_encode(['success' => true, 'message' => 'Image deleted']);
        exit;
    }
    
    header("Location: ../edit-product.php?id=$product_id");
    exit;
    
} catch (Exception $e) {
    $_SESSION['error'] = $e->getMessage();
    header("Location: ../edit-product.php?id=$product_id");
    exit;
}
?>