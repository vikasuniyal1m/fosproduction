<?php
session_start();
require_once __DIR__ . '/db.php';

@ini_set('max_execution_time', '1800');
@ini_set('max_input_time', '1800');
@ini_set('memory_limit', '256M');

header('Content-Type: application/json');

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$uploaded_files = [];
$transaction_started = false;

try {
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $short_description = trim($_POST['short_description'] ?? '');
    $sku = trim($_POST['sku'] ?? '');
    $price = floatval($_POST['price'] ?? 0);
    $sale_price = !empty($_POST['sale_price']) ? floatval($_POST['sale_price']) : null;
    $category_id = intval($_POST['category_id'] ?? 0);
    $featured = isset($_POST['featured']) ? 1 : 0;
    $status = $_POST['status'] ?? 'active';
    $meta_title = trim($_POST['meta_title'] ?? '');
    $meta_description = trim($_POST['meta_description'] ?? '');
    $is_digital = isset($_POST['is_digital']) ? intval($_POST['is_digital']) : 0;
    $stock_tracked = isset($_POST['stock_quantity']) && $_POST['stock_quantity'] !== '';
    $stock_quantity = $stock_tracked ? max(0, intval($_POST['stock_quantity'])) : null;
    $low_stock_threshold = (isset($_POST['low_stock_threshold']) && $_POST['low_stock_threshold'] !== '')
        ? max(1, intval($_POST['low_stock_threshold']))
        : 5;

    if ($name === '' || $sku === '' || $price <= 0 || $category_id <= 0) {
        throw new Exception('Please fill all required fields.');
    }

    $slug = generateSlug($name);
    $digital_file_paths = [];
    $digital_file_path = null;
    $gallery_images = [];
    $banner_uploaded = false;

    $skip_digital = !empty($_POST['skip_digital']);

    if (!$skip_digital && !empty($_FILES['digital_files']['name'][0])) {
        $uploadDir = '../uploads/digital_products/';
        ensureUploadDir($uploadDir);

        $allowed_types = ['mp3', 'mp4', 'pdf', 'zip', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
        $max_size = 100 * 1024 * 1024;

        foreach ($_FILES['digital_files']['tmp_name'] as $key => $tmp_name) {
            if ($_FILES['digital_files']['error'][$key] !== UPLOAD_ERR_OK) {
                continue;
            }

            $file_extension = strtolower(pathinfo($_FILES['digital_files']['name'][$key], PATHINFO_EXTENSION));
            if (!in_array($file_extension, $allowed_types, true)) {
                continue;
            }
            if ($_FILES['digital_files']['size'][$key] > $max_size) {
                continue;
            }

            $fileName = uniqid('', true) . '_' . $key . '.' . $file_extension;
            $fullPath = $uploadDir . $fileName;
            if (move_uploaded_file($tmp_name, $fullPath)) {
                $digital_file_paths[] = $fileName;
                $uploaded_files[] = $fullPath;
            }
        }

        if (!empty($digital_file_paths)) {
            $digital_file_path = json_encode($digital_file_paths);
        }
    }

    $productUploadDir = '../uploads/products/';
    ensureUploadDir($productUploadDir);

    if ($is_digital === 1 && isset($_FILES['banner_image']) && $_FILES['banner_image']['error'] === UPLOAD_ERR_OK) {
        $bannerFile = saveProductImage($_FILES['banner_image'], $productUploadDir, 'banner_', 2 * 1024 * 1024, $uploaded_files);
        if ($bannerFile !== null) {
            $gallery_images[] = ['file' => $bannerFile, 'primary' => 0];
            $banner_uploaded = true;
        }
    }

    if (!empty($_FILES['images']['name'][0])) {
        $is_primary = 1;
        foreach ($_FILES['images']['tmp_name'] as $key => $tmp_name) {
            if ($_FILES['images']['error'][$key] !== UPLOAD_ERR_OK) {
                continue;
            }

            $file = [
                'name' => $_FILES['images']['name'][$key],
                'tmp_name' => $tmp_name,
                'size' => $_FILES['images']['size'][$key],
            ];

            $saved = saveProductImage($file, $productUploadDir, '', 5 * 1024 * 1024, $uploaded_files);
            if ($saved !== null) {
                $gallery_images[] = ['file' => $saved, 'primary' => $is_primary];
                $is_primary = 0;
            }
        }
    }

    $conn->begin_transaction();
    $transaction_started = true;

    $skuStmt = $conn->prepare('SELECT id FROM products WHERE sku = ? LIMIT 1');
    $skuStmt->bind_param('s', $sku);
    $skuStmt->execute();
    if ($skuStmt->get_result()->num_rows > 0) {
        $skuStmt->close();
        throw new Exception('SKU already exists. Please use a unique SKU.');
    }
    $skuStmt->close();

    if ($stock_quantity === null) {
        $sql = 'INSERT INTO products (
            name, slug, description, short_description, sku, price, sale_price,
            stock_quantity, low_stock_threshold, category_id, featured, status,
            meta_title, meta_description, digital_file_path, is_digital, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, NOW())';

        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            'sssssddiisssssi',
            $name,
            $slug,
            $description,
            $short_description,
            $sku,
            $price,
            $sale_price,
            $low_stock_threshold,
            $category_id,
            $featured,
            $status,
            $meta_title,
            $meta_description,
            $digital_file_path,
            $is_digital
        );
    } else {
        $sql = 'INSERT INTO products (
            name, slug, description, short_description, sku, price, sale_price,
            stock_quantity, low_stock_threshold, category_id, featured, status,
            meta_title, meta_description, digital_file_path, is_digital, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())';

        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            'sssssddiiisssssi',
            $name,
            $slug,
            $description,
            $short_description,
            $sku,
            $price,
            $sale_price,
            $stock_quantity,
            $low_stock_threshold,
            $category_id,
            $featured,
            $status,
            $meta_title,
            $meta_description,
            $digital_file_path,
            $is_digital
        );
    }

    if (!$stmt->execute()) {
        throw new Exception('Failed to insert product: ' . $stmt->error);
    }

    $product_id = $stmt->insert_id;
    $stmt->close();

    if (!empty($gallery_images)) {
        insertProductImages($conn, $product_id, $gallery_images);
    }

    if (!empty($_POST['variants']) && is_array($_POST['variants'])) {
        $variant_sql = 'INSERT INTO product_variants (product_id, size, color, price, stock_quantity) VALUES (?, ?, ?, ?, ?)';
        $variant_stmt = $conn->prepare($variant_sql);

        foreach ($_POST['variants'] as $variant) {
            $size = trim($variant['size'] ?? '');
            $color = trim($variant['color'] ?? '');

            if ($size === '' && $color === '') {
                continue;
            }

            $size_val = $size !== '' ? $size : null;
            $color_val = $color !== '' ? $color : null;
            $variant_price = !empty($variant['price']) ? floatval($variant['price']) : null;
            $variant_stock = !empty($variant['stock']) ? intval($variant['stock']) : 0;

            $variant_stmt->bind_param('issdi', $product_id, $size_val, $color_val, $variant_price, $variant_stock);
            $variant_stmt->execute();
        }

        $variant_stmt->close();
    }

    $conn->commit();
    $uploaded_files = [];

    if ($status === 'active') {
        try {
            require_once __DIR__ . '/../api/helpers/in_app_notification_helper.php';
            notifyNewProduct(
                $conn,
                (int) $product_id,
                $name,
                $is_digital === 1,
                $featured === 1
            );
        } catch (Exception $notifyEx) {
            error_log('New product notification skipped: ' . $notifyEx->getMessage());
        }
    }

    $file_count = count($digital_file_paths);
    $product_type = $is_digital === 1 ? 'digital' : 'physical';
    $message = "Product added successfully as a $product_type product!";

    if ($file_count > 0) {
        $message .= " Uploaded $file_count digital file(s).";
    }
    if ($banner_uploaded) {
        $message .= ' Banner image uploaded successfully.';
    }

    echo json_encode([
        'success' => true,
        'message' => $message,
        'product_id' => $product_id,
    ]);
} catch (Exception $e) {
    if ($transaction_started) {
        $conn->rollback();
    }

    foreach ($uploaded_files as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
    }

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ]);
}

function generateSlug($name)
{
    $base = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
    if ($base === '') {
        $base = 'product';
    }

    return $base . '-' . bin2hex(random_bytes(4));
}

function ensureUploadDir($uploadDir)
{
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
}

function saveProductImage(array $file, string $uploadDir, string $prefix, int $maxSize, array &$uploaded_files)
{
    $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($file_extension, $allowed_types, true)) {
        return null;
    }
    if ($file['size'] > $maxSize) {
        return null;
    }

    $fileName = $prefix . uniqid('', true) . '.' . $file_extension;
    $fullPath = $uploadDir . $fileName;
    if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
        return null;
    }

    $uploaded_files[] = $fullPath;
    return $fileName;
}

function insertProductImages(mysqli $conn, int $product_id, array $images)
{
    $placeholders = [];
    $types = '';
    $values = [];

    foreach ($images as $image) {
        $placeholders[] = '(?, ?, ?)';
        $types .= 'isi';
        $values[] = $product_id;
        $values[] = $image['file'];
        $values[] = (int) $image['primary'];
    }

    $sql = 'INSERT INTO product_images (product_id, image_url, is_primary) VALUES ' . implode(', ', $placeholders);
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    $stmt->close();
}
