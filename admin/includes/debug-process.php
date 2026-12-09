<?php
include 'admin-auth.php';
include 'db.php';

header('Content-Type: application/json');

// Enable all errors for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Store all debug information
$debug = [];
$response = ['success' => false, 'message' => 'Unknown error', 'debug' => []];

try {
    $debug['request_method'] = $_SERVER['REQUEST_METHOD'];
    $debug['post_data'] = $_POST;
    $debug['files_data'] = $_FILES;
    
    // Check request method
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method. Expected POST, got ' . $_SERVER['REQUEST_METHOD']);
    }
    
    // Check if file was uploaded
    if (!isset($_FILES['csvFile'])) {
        throw new Exception('No file uploaded - $_FILES[csvFile] not set');
    }
    
    $file = $_FILES['csvFile'];
    $debug['file_info'] = $file;
    
    // Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $upload_errors = [
            UPLOAD_ERR_INI_SIZE => 'File too large (php.ini limit)',
            UPLOAD_ERR_FORM_SIZE => 'File too large (form limit)',
            UPLOAD_ERR_PARTIAL => 'File upload incomplete',
            UPLOAD_ERR_NO_FILE => 'No file uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file',
            UPLOAD_ERR_EXTENSION => 'PHP extension stopped upload'
        ];
        throw new Exception('Upload error: ' . ($upload_errors[$file['error']] ?? 'Unknown error ' . $file['error']));
    }
    
    // Check if file exists in temp location
    if (!file_exists($file['tmp_name'])) {
        throw new Exception('Temporary file not found at: ' . $file['tmp_name']);
    }
    
    // Check file size
    if ($file['size'] === 0) {
        throw new Exception('Uploaded file is empty');
    }
    
    // Check file type
    $fileType = pathinfo($file['name'], PATHINFO_EXTENSION);
    if (strtolower($fileType) !== 'csv') {
        throw new Exception('Invalid file type. Expected CSV, got ' . $fileType);
    }
    
    // Try to read the file
    $debug['file_content_preview'] = 'File exists, size: ' . $file['size'] . ' bytes';
    
    // Process CSV with proper header mapping
    $products = [];
    if (($handle = fopen($file['tmp_name'], "r")) !== FALSE) {
        $debug['file_opened'] = true;
        
        // Read headers
        $headers = fgetcsv($handle);
        $debug['csv_headers'] = $headers;
        
        // Map headers to our expected fields
        $header_map = [];
        foreach ($headers as $index => $header) {
            $clean_header = strtolower(trim($header));
            $debug['header_mapping'][] = "Index $index: '$header' -> '$clean_header'";
            
            // Map common header variations
            if (in_array($clean_header, ['sku', 'product sku', 'item sku'])) {
                $header_map['sku'] = $index;
            } elseif (in_array($clean_header, ['name', 'product name', 'product', 'item name'])) {
                $header_map['name'] = $index;
            } elseif (in_array($clean_header, ['description', 'product description', 'desc'])) {
                $header_map['description'] = $index;
            } elseif (in_array($clean_header, ['short description', 'short desc', 'summary'])) {
                $header_map['short_description'] = $index;
            } elseif (in_array($clean_header, ['price', 'regular price', 'cost', 'unit price'])) {
                $header_map['price'] = $index;
            } elseif (in_array($clean_header, ['sale price', 'sale_price', 'discount price'])) {
                $header_map['sale_price'] = $index;
            } elseif (in_array($clean_header, ['stock quantity', 'stock', 'quantity', 'qty'])) {
                $header_map['stock_quantity'] = $index;
            } elseif (in_array($clean_header, ['category id', 'category_id', 'category', 'cat id'])) {
                $header_map['category_id'] = $index;
            } elseif (in_array($clean_header, ['status', 'product status'])) {
                $header_map['status'] = $index;
            }
        }
        
        $debug['header_map'] = $header_map;
        
        $rowCount = 0;
        $validProducts = 0;
        
        while (($data = fgetcsv($handle)) !== FALSE) {
            $rowCount++;
            $debug["row_$rowCount"] = $data;
            
            // Skip empty rows
            if (empty(array_filter($data))) {
                continue;
            }
            
            // Extract data using header map
            $product = [
                'sku' => isset($header_map['sku']) ? trim($data[$header_map['sku']]) : '',
                'name' => isset($header_map['name']) ? trim($data[$header_map['name']]) : '',
                'description' => isset($header_map['description']) ? trim($data[$header_map['description']]) : '',
                'short_description' => isset($header_map['short_description']) ? trim($data[$header_map['short_description']]) : '',
                'price' => isset($header_map['price']) ? floatval(trim($data[$header_map['price']])) : 0,
                'sale_price' => isset($header_map['sale_price']) ? (trim($data[$header_map['sale_price']]) ? floatval(trim($data[$header_map['sale_price']])) : null) : null,
                'stock_quantity' => isset($header_map['stock_quantity']) ? intval(trim($data[$header_map['stock_quantity']])) : 0,
                'category_id' => isset($header_map['category_id']) ? intval(trim($data[$header_map['category_id']])) : 1,
                'status' => isset($header_map['status']) ? trim($data[$header_map['status']]) : 'active'
            ];
            
            // Only add product if it has SKU and Name (basic validation)
            if (!empty($product['sku']) && !empty($product['name'])) {
                $products[] = $product;
                $validProducts++;
                $debug["valid_product_$validProducts"] = $product;
            } else {
                $debug["invalid_row_$rowCount"] = "Missing SKU or Name. SKU: '{$product['sku']}', Name: '{$product['name']}'";
            }
        }
        fclose($handle);
        
        $debug['rows_processed'] = $rowCount;
        $debug['products_found'] = count($products);
        $debug['valid_products'] = $validProducts;
        $debug['products_sample'] = array_slice($products, 0, 3);
        
        // Store in session for later use
        $_SESSION['import_products'] = $products;
        
        $response = [
            'success' => true,
            'message' => 'File processed successfully! Found ' . count($products) . ' valid products out of ' . $rowCount . ' rows.',
            'debug' => $debug,
            'file_info' => [
                'name' => $file['name'],
                'size' => $file['size'],
                'type' => $file['type'],
                'rows_processed' => $rowCount,
                'products_found' => count($products)
            ]
        ];
        
    } else {
        throw new Exception('Could not open CSV file for reading');
    }
    
} catch (Exception $e) {
    $response = [
        'success' => false,
        'message' => $e->getMessage(),
        'debug' => $debug
    ];
}

echo json_encode($response);
?>