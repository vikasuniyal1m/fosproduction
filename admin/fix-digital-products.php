<?php
/**
 * Fix digital products: Only music/video in uploads/digital_products/ should be marked digital.
 * Run once in browser: fix-digital-products.php
 * - Sets is_digital = 0 for products that are NOT in the allowed file list (e.g. T-shirt wrongly marked).
 * - Keeps is_digital = 1 only for products whose digital_file_path matches a file in uploads/digital_products/
 */

require_once __DIR__ . '/includes/db.php';

header('Content-Type: text/html; charset=utf-8');

$digitalDir = __DIR__ . '/uploads/digital_products/';
$allowedFiles = [];
if (is_dir($digitalDir)) {
    foreach (scandir($digitalDir) as $f) {
        if ($f === '.' || $f === '..') continue;
        $allowedFiles[] = $f;
        $allowedFiles[] = basename($f); // in case path has subdir
    }
}

// Your actual digital files (music/video) – only these should be digital
if (empty($allowedFiles)) {
    echo '<p>No files in uploads/digital_products/. Add your .mp3/.mp4 etc. there first.</p>';
    exit;
}

echo '<p><strong>Allowed digital files:</strong> ' . implode(', ', $allowedFiles) . '</p>';

// Find products that are marked digital but should NOT be (wrong file, or Apparel/T-shirt etc.)
$conn->query("SET NAMES utf8mb4");
$res = $conn->query("SELECT p.id, p.name, p.digital_file_path, p.is_digital, c.name AS category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.is_digital = 1");
$fixed = 0;
$kept = 0;
$exclude_cats = ['apparel', 'clothing', 'fashion'];
echo '<ul>';
while ($row = $res->fetch_assoc()) {
    $path = trim($row['digital_file_path'] ?? '');
    $base = $path ? basename($path) : '';
    $catName = strtolower(trim($row['category_name'] ?? ''));
    $productName = strtolower(trim($row['name'] ?? ''));
    $is_physical = ($catName && in_array($catName, $exclude_cats)) || preg_match('/\b(t-?shirt|tshirt|cotton|apparel|clothing)\b/', $productName);
    $inAllowed = in_array($path, $allowedFiles) || in_array($base, $allowedFiles);
    if ($is_physical) {
        $conn->query("UPDATE products SET is_digital = 0 WHERE id = " . (int)$row['id']);
        $fixed++;
        echo '<li>Unmarked digital (physical product): <strong>' . htmlspecialchars($row['name']) . '</strong></li>';
    } elseif (!$inAllowed && $path !== '') {
        $conn->query("UPDATE products SET is_digital = 0 WHERE id = " . (int)$row['id']);
        $fixed++;
        echo '<li>Unmarked digital: <strong>' . htmlspecialchars($row['name']) . '</strong> (file not in folder)</li>';
    } elseif (!$inAllowed && $path === '') {
        $conn->query("UPDATE products SET is_digital = 0 WHERE id = " . (int)$row['id']);
        $fixed++;
        echo '<li>Unmarked digital: <strong>' . htmlspecialchars($row['name']) . '</strong> (no file path)</li>';
    } else {
        $kept++;
        echo '<li>Kept digital: <strong>' . htmlspecialchars($row['name']) . '</strong> (' . htmlspecialchars($base) . ')</li>';
    }
}
echo '</ul>';
echo '<p><strong>Done.</strong> Unmarked ' . $fixed . ' product(s). Kept ' . $kept . ' digital product(s) (music/video).</p>';
echo '<p><a href="products-list.php">Back to Products</a></p>';
?>
