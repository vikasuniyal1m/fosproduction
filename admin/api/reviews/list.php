<?php
/**
 * Get Product Reviews API
 * GET /api/reviews/list.php?product_id={id}
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';

$product_id = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : DEFAULT_PAGE;
$limit = isset($_GET['limit']) ? min(MAX_LIMIT, max(1, (int)$_GET['limit'])) : DEFAULT_LIMIT;
$rating = isset($_GET['rating']) ? (int)$_GET['rating'] : null;

if ($product_id <= 0) {
    sendValidationError(['product_id' => 'Valid product ID is required']);
}

$offset = ($page - 1) * $limit;

// Check if user is authenticated to show their pending reviews
$userId = null;
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? null;
$tokenParam = $_GET['token'] ?? null;

// Debug logging
error_log("[Reviews List] Auth header: " . ($authHeader ? 'present' : 'missing'));
error_log("[Reviews List] Token param: " . ($tokenParam ? 'present' : 'missing'));

if ($authHeader || $tokenParam) {
    try {
        require_once __DIR__ . '/../helpers/auth.php';
        $user = verifyAuth();
        $userId = $user['id'];
        error_log("[Reviews List] User authenticated: ID=" . $userId);
    } catch (Exception $e) {
        error_log("[Reviews List] Auth failed: " . $e->getMessage());
        // User not authenticated, continue without user ID
    }
} else {
    error_log("[Reviews List] No auth header or token found");
}

// Build WHERE clause - show approved reviews, or pending reviews for the logged-in user
if ($userId !== null) {
    $where = "r.product_id = ? AND (r.status = 'approved' OR (r.status = 'pending' AND r.user_id = ?))";
    $params = [$product_id, $userId];
    $types = "ii";
    error_log("[Reviews List] Query: Showing approved + pending for user $userId");
} else {
    $where = "r.product_id = ? AND r.status = 'approved'";
    $params = [$product_id];
    $types = "i";
    error_log("[Reviews List] Query: Showing only approved reviews (no user auth)");
}

if ($rating !== null && $rating >= 1 && $rating <= 5) {
    $where .= " AND r.rating = ?";
    $params[] = $rating;
    $types .= "i";
}

// Get total count
$countSql = "SELECT COUNT(*) as total FROM reviews r WHERE $where";
$countStmt = $conn->prepare($countSql);
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalResult = $countStmt->get_result();
$total = $totalResult->fetch_assoc()['total'];

// Get reviews with like counts and user like status
$sql = "SELECT 
        r.*, 
        u.name as user_name, 
        u.email as user_email,
        COUNT(DISTINCT rl.id) as like_count
        FROM reviews r
        LEFT JOIN users u ON r.user_id = u.id
        LEFT JOIN review_likes rl ON r.id = rl.review_id
        WHERE $where
        GROUP BY r.id
        ORDER BY r.created_at DESC
        LIMIT ? OFFSET ?";

$params[] = $limit;
$params[] = $offset;
$types .= "ii";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$reviews = [];
$reviewIds = [];

// Get user's liked reviews if authenticated
$userLikedReviews = [];
$reviewIds = [];

// First, collect all review IDs
$tempResult = $result->fetch_all(MYSQLI_ASSOC);
foreach ($tempResult as $tempRow) {
    $reviewIds[] = (int)$tempRow['id'];
}

// Reset result pointer
$result->data_seek(0);

// Get user's liked reviews if authenticated
if ($userId !== null && !empty($reviewIds)) {
    $placeholders = implode(',', array_fill(0, count($reviewIds), '?'));
    $likeCheckSql = "SELECT review_id FROM review_likes WHERE review_id IN ($placeholders) AND user_id = ?";
    $likeCheckStmt = $conn->prepare($likeCheckSql);
    $likeParams = array_merge($reviewIds, [$userId]);
    $likeTypes = str_repeat('i', count($reviewIds)) . 'i';
    $likeCheckStmt->bind_param($likeTypes, ...$likeParams);
    $likeCheckStmt->execute();
    $likeResult = $likeCheckStmt->get_result();
    while ($likeRow = $likeResult->fetch_assoc()) {
        $userLikedReviews[] = (int)$likeRow['review_id'];
    }
}

while ($row = $result->fetch_assoc()) {
    $reviewId = (int)$row['id'];
    $reviewStatus = $row['status'] ?? 'approved';
    $reviews[] = [
        'id' => $reviewId,
        'user_name' => $row['user_name'] ?: 'Anonymous',
        'rating' => (int)$row['rating'],
        'title' => $row['title'],
        'comment' => $row['comment'],
        'created_at' => $row['created_at'],
        'status' => $reviewStatus, // Include status so app can show pending badge
        'like_count' => (int)($row['like_count'] ?? 0),
        'is_liked' => in_array($reviewId, $userLikedReviews)
    ];
    error_log("[Reviews List] Added review ID=$reviewId, User={$row['user_name']}, Status=$reviewStatus");
}

error_log("[Reviews List] Total reviews returned: " . count($reviews));

// Get rating summary
$summaryStmt = $conn->prepare("SELECT 
    AVG(rating) as avg_rating,
    COUNT(*) as total_reviews,
    SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as rating_5,
    SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as rating_4,
    SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as rating_3,
    SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as rating_2,
    SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as rating_1
    FROM reviews WHERE product_id = ? AND status = 'approved'");
$summaryStmt->bind_param("i", $product_id);
$summaryStmt->execute();
$summaryResult = $summaryStmt->get_result();
$summary = $summaryResult->fetch_assoc();

sendSuccess('Reviews retrieved successfully', [
    'reviews' => $reviews,
    'summary' => [
        'average_rating' => $summary['avg_rating'] ? round((float)$summary['avg_rating'], 1) : 0,
        'total_reviews' => (int)$summary['total_reviews'],
        'rating_distribution' => [
            5 => (int)$summary['rating_5'],
            4 => (int)$summary['rating_4'],
            3 => (int)$summary['rating_3'],
            2 => (int)$summary['rating_2'],
            1 => (int)$summary['rating_1']
        ]
    ],
    'pagination' => getPaginationData($page, $limit, $total)
]);

?>

