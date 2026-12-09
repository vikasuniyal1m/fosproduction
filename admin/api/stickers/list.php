<?php
/**
 * Stickers List API
 * Endpoint: api/stickers/list.php
 * 
 * Fetches all stickers where sticker_on is checked.
 * Supports pagination.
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

try {
    // Pagination parameters
    $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 20;
    
    // Validate pagination
    if ($page < 1) $page = 1;
    if ($limit < 1 || $limit > 100) $limit = 20;
    $offset = ($page - 1) * $limit;

    // Base query: Fetch stickers where sticker_on is checked
    // First check if sticker_on column exists
    $checkColumn = $conn->query("SHOW COLUMNS FROM products LIKE 'sticker_on'");
    if ($checkColumn->num_rows === 0) {
        sendError('sticker_on column does not exist in products table. Please run the SQL migration.', 500);
    }

    $query = "SELECT
                p.id,
                p.name,
                p.description,
                p.price,
                p.status,
                p.created_at,
                sp.id as sticker_pack_id,
                sp.total_stickers,
                sp.category as sticker_category,
                (SELECT COUNT(*) FROM product_images WHERE product_id = p.id) as image_count
              FROM products p
              LEFT JOIN sticker_packs sp ON p.id = sp.product_id
              WHERE p.sticker_on = 1
                AND p.status = 'active'
              ORDER BY p.created_at DESC
              LIMIT ? OFFSET ?";

    $stmt = $conn->prepare($query);
    if (!$stmt) {
        sendError('Query preparation failed: ' . $conn->error, 500);
    }
    $stmt->bind_param("ii", $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $stickersList = [];
    while ($row = $result->fetch_assoc()) {
        $stickersList[] = $row;
    }

    // Get total count for pagination
    $countQuery = "SELECT COUNT(*) as total 
                   FROM products p 
                   WHERE p.sticker_on = 1 
                     AND p.status = 'active'";
    $countStmt = $conn->prepare($countQuery);
    $countStmt->execute();
    $totalResult = $countStmt->get_result()->fetch_assoc();
    $total = $totalResult['total'];
    $totalPages = ceil($total / $limit);

    // Prepare response data
    $responseData = [
        'stickers' => $stickersList,
        'pagination' => [
            'current_page' => $page,
            'per_page' => $limit,
            'total_items' => $total,
            'total_pages' => $totalPages,
            'has_next' => $page < $totalPages,
            'has_prev' => $page > 1
        ],
        'timestamp' => date('Y-m-d H:i:s')
    ];

    sendSuccess('Stickers retrieved successfully', $responseData);

} catch (Exception $e) {
    error_log('Stickers List API Error: ' . $e->getMessage());
    sendError('An error occurred while fetching stickers: ' . $e->getMessage(), 500);
}
