<?php
/**
 * Get Stickers from Sticker Pack API
 * GET /api/stickers/pack-stickers.php?pack_id={pack_id}
 * 
 * Returns all stickers from a specific pack
 * No auth required - public stickers
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$packId = isset($_GET['pack_id']) ? (int)$_GET['pack_id'] : 0;

if ($packId === 0) {
    sendError('Pack ID is required', 400);
}

// Get pack details
$packStmt = $conn->prepare("
    SELECT sp.*, p.name as product_name, p.image as product_image
    FROM sticker_packs sp
    INNER JOIN products p ON sp.product_id = p.id
    WHERE sp.id = ? AND p.status = 'active'
");

$packStmt->bind_param("i", $packId);
$packStmt->execute();
$packResult = $packStmt->get_result();

if ($packResult->num_rows === 0) {
    sendError('Sticker pack not found', 404);
}

$pack = $packResult->fetch_assoc();

// Get stickers
$stickerStmt = $conn->prepare("
    SELECT 
        s.id,
        s.name,
        s.image_url,
        s.display_order
    FROM stickers s
    WHERE s.sticker_pack_id = ?
    ORDER BY s.display_order ASC
");

$stickerStmt->bind_param("i", $packId);
$stickerStmt->execute();
$stickerResult = $stickerStmt->get_result();

$stickers = [];
while ($sticker = $stickerResult->fetch_assoc()) {
    $imageUrl = $sticker['image_url'];
    if (!empty($imageUrl) && strpos($imageUrl, 'http') !== 0) {
        $imageUrl = BASE_URL . '/' . ltrim($imageUrl, '/');
    }
    
    $stickers[] = [
        'id' => (int)$sticker['id'],
        'name' => $sticker['name'],
        'image_url' => $imageUrl,
        'emoji_code' => ':sticker_' . $sticker['id'] . ':',
        'display_order' => (int)$sticker['display_order']
    ];
}

sendSuccess('Stickers retrieved successfully', [
    'pack' => [
        'id' => (int)$pack['id'],
        'name' => $pack['name'],
        'description' => $pack['description'],
        'category' => $pack['category'],
        'total_stickers' => (int)$pack['total_stickers'],
        'product_image' => $pack['product_image']
    ],
    'stickers' => $stickers,
    'total' => count($stickers)
]);
?>
