<?php
require_once __DIR__ . '/api/config.php';

// 1. Check if Stickers category exists
$sql = "SELECT id FROM categories WHERE name = 'Stickers' OR name = 'stickers' LIMIT 1";
$res = $conn->query($sql);
$category = $res->fetch_assoc();

if (!$category) {
    echo "Creating Stickers category...\n";
    $stmt = $conn->prepare("INSERT INTO categories (name, slug, description, status) VALUES ('Stickers', 'stickers', 'Explore our amazing digital sticker collection!', 'active')");
    $stmt->execute();
    $categoryId = $conn->insert_id;
    echo "Created Stickers category with ID: $categoryId\n";
} else {
    $categoryId = $category['id'];
    echo "Stickers category exists with ID: $categoryId\n";
}

// 2. Ensure all digital products (and sticker packs) are in the Stickers category
echo "Moving digital products to Stickers category...\n";
$stmt = $conn->prepare("UPDATE products SET category_id = ? WHERE is_digital = 1 OR id IN (SELECT product_id FROM sticker_packs)");
$stmt->bind_param("i", $categoryId);
$stmt->execute();
echo "Affected rows: " . $stmt->affected_rows . "\n";

echo "Done.\n";
?>
