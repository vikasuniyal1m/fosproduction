<?php
/**
 * Get Categories List API
 * GET /api/categories/list.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';

// Get query parameters
$parent_id = isset($_GET['parent_id']) ? (int)$_GET['parent_id'] : null;
$status = isset($_GET['status']) ? $_GET['status'] : 'active';
$include_products = isset($_GET['include_products']) && $_GET['include_products'] === 'true';

// Build query
$where = "WHERE status = ?";
$params = [$status];
$types = "s";

if ($parent_id !== null) {
    $where .= " AND parent_id = ?";
    $params[] = $parent_id;
    $types .= "i";
} else {
    // If no parent_id specified, get only main categories
    $where .= " AND (parent_id IS NULL OR parent_id = 0)";
}

$sql = "SELECT id, name, description, slug, parent_id, status, created_at 
        FROM categories 
        $where 
        ORDER BY name ASC";

$stmt = $conn->prepare($sql);
if ($types !== "s") {
    $stmt->bind_param($types, ...$params);
} else {
    $stmt->bind_param($types, $params[0]);
}
$stmt->execute();
$result = $stmt->get_result();

$categories = [];
while ($row = $result->fetch_assoc()) {
    $category = [
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'description' => $row['description'],
        'slug' => $row['slug'],
        'parent_id' => $row['parent_id'] ? (int)$row['parent_id'] : null,
        'status' => $row['status'],
        'created_at' => $row['created_at']
    ];
    
    // Get product count
    $productCount = $conn->prepare("SELECT COUNT(*) as count FROM products WHERE category_id = ? AND status = 'active'");
    $productCount->bind_param("i", $row['id']);
    $productCount->execute();
    $countResult = $productCount->get_result();
    $count = $countResult->fetch_assoc();
    $category['product_count'] = (int)$count['count'];
    
    // Get subcategories if needed
    $subcategories = $conn->prepare("SELECT id, name, slug FROM categories WHERE parent_id = ? AND status = 'active' ORDER BY name");
    $subcategories->bind_param("i", $row['id']);
    $subcategories->execute();
    $subResult = $subcategories->get_result();
    $category['subcategories'] = [];
    while ($sub = $subResult->fetch_assoc()) {
        $category['subcategories'][] = [
            'id' => (int)$sub['id'],
            'name' => $sub['name'],
            'slug' => $sub['slug']
        ];
    }
    
    $categories[] = $category;
}

// Ensure "Stickers" category is always present
$hasStickers = false;
foreach ($categories as $cat) {
    if (strtolower($cat['name']) === 'stickers' || strtolower($cat['slug']) === 'stickers') {
        $hasStickers = true;
        break;
    }
}

if (!$hasStickers && ($parent_id === null || $parent_id === 0)) {
    // Manually add the Stickers category if not found in root
    // Get product count for stickers
    $productCount = $conn->query("SELECT COUNT(*) as count FROM products WHERE (is_digital = 1 OR id IN (SELECT product_id FROM sticker_packs)) AND status = 'active'");
    $count = $productCount->fetch_assoc();
    
    $categories[] = [
        'id' => -100, // Use a special negative ID to identify the virtual Stickers category
        'name' => 'Stickers',
        'description' => 'Explore our amazing digital sticker collection!',
        'slug' => 'stickers',
        'parent_id' => null,
        'status' => 'active',
        'created_at' => date('Y-m-d H:i:s'),
        'product_count' => (int)$count['count'],
        'subcategories' => []
    ];
}

sendSuccess('Categories retrieved successfully', [
    'categories' => $categories,
    'total' => count($categories)
]);

?>

