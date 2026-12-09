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

// Find products that are marked digital but whose file is NOT in the folder (wrong)
$conn->query("SET NAMES utf8mb4");
$res = $conn->query("SELECT id, name, digital_file_path, is_digital FROM products WHERE is_digital = 1");
$fixed = 0;
$kept = 0;
echo '<ul>';
while ($row = $res->fetch_assoc()) {
    $path = trim($row['digital_file_path'] ?? '');
    $base = $path ? basename($path) : '';
    $inAllowed = in_array($path, $allowedFiles) || in_array($base, $allowedFiles);
    if (!$inAllowed && $path !== '') {
        $conn->query("UPDATE products SET is_digital = 0 WHERE id = " . (int)$row['id']);
        $fixed++;
        echo '<li>Unmarked digital: <strong>' . htmlspecialchars($row['name']) . '</strong> (file: ' . htmlspecialchars($path) . ')</li>';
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
