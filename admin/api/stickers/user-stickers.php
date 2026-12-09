<?php
/**
 * User Stickers API for Fruits of Spirit App
 * GET /api/stickers/user-stickers.php
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Custom file logging function for Hostinger
function stickerLog($message) {
    $logFile = __DIR__ . '/../../logs/sticker-api-debug.log';
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[{$timestamp}] {$message}" . PHP_EOL;
    
    // Create logs directory if not exists
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    file_put_contents($logFile, $logMessage, FILE_APPEND | LOCK_EX);
}

stickerLog("=== API CALL STARTED ===");
stickerLog("GET params: " . print_r($_GET, true));

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/image_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Verify authentication OR accept user_id parameter (for cross-app integration)
$userId = null;

$receivedEmail = isset($_GET['user_email']) ? $_GET['user_email'] : 'NOT PROVIDED';
stickerLog("Received user_email: {$receivedEmail}");

// Check if user_id is passed as parameter (from Fruits of Spirit app)
if (isset($_GET['user_id']) && !empty($_GET['user_id'])) {
    $userId = intval($_GET['user_id']);
    stickerLog("Parsed user_id = {$userId}");
    
    // SECURITY: Verify by email if provided (cross-app security)
    if (isset($_GET['user_email']) && !empty($_GET['user_email'])) {
        $userEmail = strtolower(trim($_GET['user_email']));
        
        // First try: Match user_id + email
        $userCheck = $conn->prepare("SELECT id FROM users WHERE id = ? AND email = ? AND status = 'active'");
        $userCheck->bind_param("is", $userId, $userEmail);
        $userCheck->execute();
        $userResult = $userCheck->get_result();
        
        if ($userResult->num_rows === 0) {
            // Second try: Find user by email only and use that ID
            $emailCheck = $conn->prepare("SELECT id FROM users WHERE email = ? AND status = 'active'");
            $emailCheck->bind_param("s", $userEmail);
            $emailCheck->execute();
            $emailResult = $emailCheck->get_result();
            
            if ($emailResult->num_rows > 0) {
                $userRow = $emailResult->fetch_assoc();
                $userId = $userRow['id']; // Use the ID from email lookup
                stickerLog("Email match found, using user_id={$userId} for email={$userEmail}");
            } else {
                // Email not found - reject
                sendError('Email not found in system', 403);
            }
        }
    }
    // If no email provided, just verify user exists (less secure but works during development)
    else {
        $userCheck = $conn->prepare("SELECT id FROM users WHERE id = ? AND status = 'active'");
        $userCheck->bind_param("i", $userId);
        $userCheck->execute();
        $userResult = $userCheck->get_result();
        
        if ($userResult->num_rows === 0) {
            sendError('Invalid user ID', 400);
        }
    }
} else {
    // Use authentication token (from Ecommerce app)
    // Verify authentication (optional)
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $userId = $user['id'];
}

// Pagination parameters
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 10;
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
if ($page < 1) $page = 1;
if ($limit < 1 || $limit > 50) $limit = 10;
$offset = ($page - 1) * $limit;

stickerLog("Pagination: page={$page}, limit={$limit}, offset={$offset}");

if ($testMode) {
    // TESTING: Return all sticker packs without purchase check
    $stmt = $conn->prepare("
        SELECT 
            sp.id as sticker_pack_id,
            sp.product_id,
            sp.name as pack_name,
            sp.description,
            sp.category,
            sp.total_stickers,
            sp.name as product_name,
            '' as product_image,
            0 as order_item_id,
            'paid' as payment_status,
            sp.created_at
        FROM sticker_packs sp
        WHERE sp.product_id IN (SELECT id FROM products WHERE status = 'active')
        ORDER BY sp.created_at DESC
    ");
    $stmt->execute();
} else {
    // PRODUCTION: Get user's purchased sticker packs only
    stickerLog("Production mode - user_id={$userId}");
    
    // First check: does user have any orders (any status) with sticker products?
    $checkOrders = $conn->prepare("
        SELECT o.id, o.payment_status, oi.product_id, p.name 
        FROM orders o
        INNER JOIN order_items oi ON o.id = oi.order_id
        INNER JOIN products p ON oi.product_id = p.id
        WHERE o.user_id = ?
        ORDER BY o.created_at DESC
    ");
    $checkOrders->bind_param("i", $userId);
    $checkOrders->execute();
    $ordersResult = $checkOrders->get_result();
    $allOrders = [];
    while ($row = $ordersResult->fetch_assoc()) {
        $allOrders[] = $row;
    }
    stickerLog("User {$userId} all orders: " . print_r($allOrders, true));
    
    // Now check paid orders only
    $checkOrders = $conn->prepare("
        SELECT COUNT(*) as order_count 
        FROM orders o
        INNER JOIN order_items oi ON o.id = oi.order_id
        WHERE o.user_id = ? AND o.payment_status = 'paid'
    ");
    $checkOrders->bind_param("i", $userId);
    $checkOrders->execute();
    $orderCheckResult = $checkOrders->get_result()->fetch_assoc();
    stickerLog("User {$userId} has {$orderCheckResult['order_count']} PAID orders");
    
    // TEMPORARY DEBUG: Show all users' sticker orders for debugging
$debugAllOrders = $conn->query("
    SELECT o.user_id, o.id as order_id, o.payment_status, oi.product_id, p.name as product_name, sp.id as sticker_pack_id
    FROM orders o
    INNER JOIN order_items oi ON o.id = oi.order_id
    INNER JOIN products p ON oi.product_id = p.id
    LEFT JOIN sticker_packs sp ON oi.product_id = sp.product_id
    WHERE o.payment_status = 'paid'
    ORDER BY o.user_id, o.id DESC
");
$allStickerOrders = [];
while ($row = $debugAllOrders->fetch_assoc()) {
    $allStickerOrders[] = $row;
}
stickerLog("ALL PAID ORDERS IN SYSTEM: " . print_r($allStickerOrders, true));

// Check if requested user_id matches any of these
stickerLog("Requested user_id={$userId}, Found in system: " . (in_array($userId, array_column($allStickerOrders, 'user_id')) ? 'YES' : 'NO'));
    
    $stmt = $conn->prepare("
        SELECT 
            p.id as sticker_pack_id,
            p.id as product_id,
            p.name as pack_name,
            p.description,
            'general' as category,
            (SELECT COUNT(*) FROM product_images WHERE product_id = p.id) as total_stickers,
            p.name as product_name,
            '' as product_image,
            oi.id as order_item_id,
            o.payment_status,
            p.created_at
        FROM products p
        INNER JOIN order_items oi ON p.id = oi.product_id
        INNER JOIN orders o ON oi.order_id = o.id
        WHERE o.user_id = ? 
            AND o.payment_status = 'paid'
            AND p.status = 'active'
            AND p.id IN (SELECT product_id FROM product_images)
        GROUP BY p.id
        ORDER BY o.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->bind_param("iii", $userId, $limit, $offset);
    $stmt->execute();
}
$result = $stmt->get_result();

stickerLog("Query result rows: " . $result->num_rows);

$stickerPacks = [];
$packCount = 0;

while ($row = $result->fetch_assoc()) {
    $packCount++;
    stickerLog("Processing pack {$packCount}: product_id={$row['product_id']}, name={$row['pack_name']}");
    
    // Get product images dynamically from product_images table
    $productImagesStmt = $conn->prepare("
        SELECT 
            id,
            image_url
        FROM product_images 
        WHERE product_id = ?
        ORDER BY id ASC
    ");
    
    $productImagesStmt->bind_param("i", $row['product_id']);
    $productImagesStmt->execute();
    $productImagesResult = $productImagesStmt->get_result();
    
    $imageCount = $productImagesResult->num_rows;
    stickerLog("Product {$row['product_id']} has {$imageCount} images in product_images table");
    
    $stickers = [];
    $stickerId = 1;
    while ($productImage = $productImagesResult->fetch_assoc()) {
        // Use helper to get verified image URL (checks products/ folder)
        $imageUrl = getVerifiedImageUrl($productImage['image_url']);
        
        // Debug log
        stickerLog("Sticker image: original={$productImage['image_url']}, verified={$imageUrl}");
        
        if ($imageUrl === null) {
            stickerLog("Image not found for sticker ID {$productImage['id']}");
            continue; // Skip stickers with missing images
        }
        
        $stickers[] = [
            'id' => (int)$productImage['id'],
            'name' => 'Sticker ' . $stickerId,
            'image_url' => $imageUrl,
            'emoji_code' => ':sticker_' . $productImage['id'] . ':',
            'display_order' => $stickerId
        ];
        $stickerId++;
    }
    
    $stickerPacks[] = [
        'pack_id' => (int)$row['sticker_pack_id'],
        'product_id' => (int)$row['product_id'],
        'name' => $row['pack_name'],
        'description' => $row['description'],
        'category' => $row['category'],
        'total_stickers' => (int)$row['total_stickers'],
        'product_image' => $row['product_image'],
        'order_item_id' => (int)$row['order_item_id'],
        'stickers' => $stickers,
        'created_at' => $row['created_at']
    ];
}

// Get total count for pagination
$countStmt = $conn->prepare("
    SELECT COUNT(DISTINCT p.id) as total
    FROM products p
    INNER JOIN order_items oi ON p.id = oi.product_id
    INNER JOIN orders o ON oi.order_id = o.id
    WHERE o.user_id = ? 
        AND o.payment_status = 'paid'
        AND p.status = 'active'
        AND p.id IN (SELECT product_id FROM product_images)
");
$countStmt->bind_param("i", $userId);
$countStmt->execute();
$totalResult = $countStmt->get_result()->fetch_assoc();
$totalPacks = $totalResult['total'];
$totalPages = ceil($totalPacks / $limit);

stickerLog("Total packs: {$totalPacks}, Total pages: {$totalPages}");

sendSuccess('User stickers retrieved successfully', [
    'sticker_packs' => $stickerPacks,
    'total_packs' => $totalPacks,
    'total_stickers' => array_sum(array_column($stickerPacks, 'total_stickers')),
    'pagination' => [
        'current_page' => $page,
        'per_page' => $limit,
        'total_pages' => $totalPages,
        'total_items' => $totalPacks,
        'has_next' => $page < $totalPages,
        'has_prev' => $page > 1
    ]
]);
?>
