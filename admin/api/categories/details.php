<?php
/**
 * Get Category Details API
 * GET /api/categories/details.php?id={category_id}
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';

// Get category ID
$category_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($category_id <= 0) {
    sendValidationError(['id' => 'Valid category ID is required']);
}

// Get category details
$stmt = $conn->prepare("SELECT * FROM categories WHERE id = ?");
$stmt->bind_param("i", $category_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    sendNotFound('Category not found');
}

$category = $result->fetch_assoc();

// Get product count
$productCount = $conn->prepare("SELECT COUNT(*) as count FROM products WHERE category_id = ? AND status = 'active'");
$productCount->bind_param("i", $category_id);
$productCount->execute();
$countResult = $productCount->get_result();
$count = $countResult->fetch_assoc();

// Get parent category if exists
$parent = null;
if ($category['parent_id']) {
    $parentStmt = $conn->prepare("SELECT id, name, slug FROM categories WHERE id = ?");
    $parentStmt->bind_param("i", $category['parent_id']);
    $parentStmt->execute();
    $parentResult = $parentStmt->get_result();
    if ($parentResult->num_rows > 0) {
        $parent = $parentResult->fetch_assoc();
    }
}

// Get subcategories
$subcategories = $conn->prepare("SELECT id, name, slug, description FROM categories WHERE parent_id = ? AND status = 'active' ORDER BY name");
$subcategories->bind_param("i", $category_id);
$subcategories->execute();
$subResult = $subcategories->get_result();
$subcats = [];
while ($sub = $subResult->fetch_assoc()) {
    $subcats[] = [
        'id' => (int)$sub['id'],
        'name' => $sub['name'],
        'slug' => $sub['slug'],
        'description' => $sub['description']
    ];
}

$categoryData = [
    'id' => (int)$category['id'],
    'name' => $category['name'],
    'description' => $category['description'],
    'slug' => $category['slug'],
    'parent_id' => $category['parent_id'] ? (int)$category['parent_id'] : null,
    'parent' => $parent,
    'subcategories' => $subcats,
    'product_count' => (int)$count['count'],
    'status' => $category['status'],
    'created_at' => $category['created_at']
];

sendSuccess('Category details retrieved successfully', $categoryData);

?>

