<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../api/helpers/sticker_helper.php';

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

$product_id = intval($_POST['product_id'] ?? 0);
if ($product_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid product ID']);
    exit;
}

if (!isset($_FILES['digital_file']) || $_FILES['digital_file']['error'] !== UPLOAD_ERR_OK) {
    $code = $_FILES['digital_file']['error'] ?? UPLOAD_ERR_NO_FILE;
    $messages = [
        UPLOAD_ERR_INI_SIZE => 'File exceeds server upload limit. Contact host to increase upload_max_filesize.',
        UPLOAD_ERR_FORM_SIZE => 'File is too large.',
        UPLOAD_ERR_PARTIAL => 'Upload interrupted. Please try again.',
        UPLOAD_ERR_NO_FILE => 'No file received.',
    ];
    echo json_encode([
        'success' => false,
        'message' => $messages[$code] ?? 'Upload failed (error ' . $code . ')',
    ]);
    exit;
}

try {
    $stmt = $conn->prepare('SELECT id, is_digital, digital_file_path FROM products WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $product_id);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$product) {
        throw new Exception('Product not found.');
    }

    $allowed_types = ['mp3', 'mp4', 'pdf', 'zip', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
    $max_size = 100 * 1024 * 1024;
    $original_name = $_FILES['digital_file']['name'];
    $file_extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));

    if (!in_array($file_extension, $allowed_types, true)) {
        throw new Exception('File type not allowed.');
    }
    if ($_FILES['digital_file']['size'] > $max_size) {
        throw new Exception('File exceeds 100MB limit.');
    }

    $uploadDir = '../uploads/digital_products/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $fileName = uniqid('', true) . '.' . $file_extension;
    $fullPath = $uploadDir . $fileName;

    if (!move_uploaded_file($_FILES['digital_file']['tmp_name'], $fullPath)) {
        throw new Exception('Failed to save file on server.');
    }

    $existing = normalizeDigitalFileList($product['digital_file_path'] ?? null);
    $existing[] = $fileName;
    $digital_json = json_encode(array_values(array_unique($existing)));

    $update = $conn->prepare('UPDATE products SET digital_file_path = ?, is_digital = 1 WHERE id = ?');
    $update->bind_param('si', $digital_json, $product_id);
    if (!$update->execute()) {
        @unlink($fullPath);
        throw new Exception('Failed to update product file list.');
    }
    $update->close();

    echo json_encode([
        'success' => true,
        'message' => 'File uploaded successfully.',
        'file_name' => $fileName,
        'original_name' => $original_name,
        'product_id' => $product_id,
        'total_files' => count($existing),
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ]);
}
