<?php
include 'admin-auth.php';
include 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

if (!isset($_SESSION['import_products'])) {
    echo json_encode(['success' => false, 'message' => 'No products to import']);
    exit;
}

$products = $_SESSION['import_products'];
$importHistoryId = $_SESSION['import_history_id'] ?? 0;
$successCount = 0;
$errorCount = 0;
$errors = [];

// Function to generate unique slug
function generateUniqueSlug($name, $conn, $existing_id = null) {
    $base_slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
    $slug = $base_slug;
    $counter = 1;
    
    while (true) {
        $query = "SELECT id FROM products WHERE slug = ?";
        if ($existing_id) {
            $query .= " AND id != ?";
        }
        
        $stmt = $conn->prepare($query);
        if ($existing_id) {
            $stmt->bind_param('si', $slug, $existing_id);
        } else {
            $stmt->bind_param('s', $slug);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            break;
        }
        
        $slug = $base_slug . '-' . $counter;
        $counter++;
        
        if ($counter > 100) {
            $slug = $base_slug . '-' . uniqid();
            break;
        }
    }
    
    return $slug;
}

try {
    foreach ($products as $product) {
        $sku = $conn->real_escape_string($product['sku']);
        $name = $conn->real_escape_string($product['name']);
        $description = $conn->real_escape_string($product['description']);
        $short_description = $conn->real_escape_string($product['short_description']);
        $price = floatval($product['price']);
        $sale_price = !empty($product['sale_price']) ? floatval($product['sale_price']) : 'NULL';
        $stock_quantity = intval($product['stock_quantity']);
        $category_id = intval($product['category_id']);
        $status = $conn->real_escape_string($product['status']);
        
        // Generate slug from product name
        $slug = generateUniqueSlug($product['name'], $conn);
        
        // Check if product exists by SKU
        $check_sql = "SELECT id, slug FROM products WHERE sku = '$sku'";
        $check_result = $conn->query($check_sql);
        
        if ($check_result->num_rows > 0) {
            // Update existing product
            $existing_product = $check_result->fetch_assoc();
            $existing_id = $existing_product['id'];
            
            // Use existing slug or generate new one if name changed
            $existing_name_check = $conn->query("SELECT name FROM products WHERE id = $existing_id");
            $existing_name = $existing_name_check->fetch_assoc()['name'];
            
            if ($existing_name === $product['name']) {
                $slug = $existing_product['slug']; // Keep existing slug if name unchanged
            } else {
                $slug = generateUniqueSlug($product['name'], $conn, $existing_id); // Generate new slug if name changed
            }
            
            $update_sql = "UPDATE products SET 
                name = '$name',
                slug = '$slug',
                description = '$description',
                short_description = '$short_description',
                price = $price,
                sale_price = $sale_price,
                stock_quantity = $stock_quantity,
                category_id = $category_id,
                status = '$status',
                updated_at = NOW()
                WHERE sku = '$sku'";
            
            if ($conn->query($update_sql)) {
                $successCount++;
            } else {
                $errorCount++;
                $errors[] = "Failed to update product {$sku}: " . $conn->error;
            }
        } else {
            // Insert new product
            $insert_sql = "INSERT INTO products (
                sku, name, slug, description, short_description, 
                price, sale_price, stock_quantity, category_id, status, 
                created_at, updated_at
            ) VALUES (
                '$sku',
                '$name',
                '$slug',
                '$description',
                '$short_description',
                $price,
                $sale_price,
                $stock_quantity,
                $category_id,
                '$status',
                NOW(),
                NOW()
            )";
            
            if ($conn->query($insert_sql)) {
                $successCount++;
            } else {
                $errorCount++;
                $errors[] = "Failed to insert product {$sku}: " . $conn->error;
            }
        }
    }
    
    // UPDATE IMPORT HISTORY TABLE - THIS IS WHAT WAS MISSING
    if ($importHistoryId) {
        $total_records = count($products);
        $status = ($successCount > 0) ? 'completed' : 'failed';
        
        $update_history_sql = "UPDATE import_history SET 
            successful_records = $successCount,
            failed_records = $errorCount,
            status = '$status',
            updated_at = NOW()
            WHERE id = $importHistoryId";
        
        $conn->query($update_history_sql);
    }
    
    // Clear session
    unset($_SESSION['import_products']);
    unset($_SESSION['import_history_id']);
    
    $message = "Import completed! $successCount products processed successfully";
    if ($errorCount > 0) {
        $message .= ", $errorCount failed";
    }
    
    echo json_encode([
        'success' => true,
        'message' => $message,
        'success_count' => $successCount,
        'error_count' => $errorCount,
        'errors' => $errors
    ]);
    
} catch (Exception $e) {
    // Update import history as failed if there's an exception
    if ($importHistoryId) {
        $update_history_sql = "UPDATE import_history SET 
            status = 'failed',
            updated_at = NOW()
            WHERE id = $importHistoryId";
        $conn->query($update_history_sql);
    }
    
    echo json_encode(['success' => false, 'message' => 'Import failed: ' . $e->getMessage()]);
}
?>