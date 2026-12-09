<?php
include 'admin-auth.php';
include 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

if (!isset($_FILES['csvFile']) || $_FILES['csvFile']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'No file uploaded or upload error']);
    exit;
}

$file = $_FILES['csvFile']['tmp_name'];
$fileName = $_FILES['csvFile']['name'];

// Validate file type
$fileType = pathinfo($fileName, PATHINFO_EXTENSION);
if (strtolower($fileType) !== 'csv') {
    echo json_encode(['success' => false, 'message' => 'Only CSV files are allowed']);
    exit;
}

try {
    $products = [];
    if (($handle = fopen($file, "r")) !== FALSE) {
        // Read headers
        $headers = fgetcsv($handle);
        
        // Map headers to fields
        $header_map = [];
        foreach ($headers as $index => $header) {
            $clean_header = strtolower(trim($header));
            
            if (in_array($clean_header, ['sku', 'product sku'])) {
                $header_map['sku'] = $index;
            } elseif (in_array($clean_header, ['name', 'product name'])) {
                $header_map['name'] = $index;
            } elseif (in_array($clean_header, ['description', 'product description'])) {
                $header_map['description'] = $index;
            } elseif (in_array($clean_header, ['short description', 'short desc'])) {
                $header_map['short_description'] = $index;
            } elseif (in_array($clean_header, ['price', 'regular price'])) {
                $header_map['price'] = $index;
            } elseif (in_array($clean_header, ['sale price', 'sale_price'])) {
                $header_map['sale_price'] = $index;
            } elseif (in_array($clean_header, ['stock quantity', 'stock'])) {
                $header_map['stock_quantity'] = $index;
            } elseif (in_array($clean_header, ['category id', 'category_id'])) {
                $header_map['category_id'] = $index;
            } elseif (in_array($clean_header, ['status'])) {
                $header_map['status'] = $index;
            }
        }
        
        while (($data = fgetcsv($handle)) !== FALSE) {
            // Skip empty rows
            if (empty(array_filter($data))) continue;
            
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
            
            // Only add if has SKU and Name
            if (!empty($product['sku']) && !empty($product['name'])) {
                $products[] = $product;
            }
        }
        fclose($handle);
        
        // Store in session
        $_SESSION['import_products'] = $products;
        
        // Generate preview
        $preview = '<div class="alert alert-success">Found ' . count($products) . ' products to import</div>';
        $preview .= '<div class="table-responsive"><table class="table table-bordered table-sm">';
        $preview .= '<thead><tr><th>SKU</th><th>Name</th><th>Price</th><th>Stock</th><th>Status</th></tr></thead><tbody>';
        
        foreach (array_slice($products, 0, 10) as $product) {
            $preview .= '<tr>';
            $preview .= '<td>' . htmlspecialchars($product['sku']) . '</td>';
            $preview .= '<td>' . htmlspecialchars($product['name']) . '</td>';
            $preview .= '<td>$' . htmlspecialchars($product['price']) . '</td>';
            $preview .= '<td>' . htmlspecialchars($product['stock_quantity']) . '</td>';
            $preview .= '<td>' . htmlspecialchars($product['status']) . '</td>';
            $preview .= '</tr>';
        }
        
        $preview .= '</tbody></table>';
        if (count($products) > 10) {
            $preview .= '<p>Showing first 10 of ' . count($products) . ' products</p>';
        }
        $preview .= '</div>';
        
        echo json_encode([
            'success' => true,
            'message' => 'File processed successfully',
            'preview' => $preview,
            'count' => count($products)
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Could not read CSV file']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>