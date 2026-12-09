<?php
/**
 * Get User Conversations API
 * GET /api/chat/conversations/list.php
 * Returns all chat conversations for user
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../helpers/response.php';

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}

$userId = $user['id'];

// Check if chat_conversations table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'chat_conversations'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    sendSuccess('Conversations retrieved successfully', [
        'conversations' => []
    ]);
}

// Get pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit = isset($_GET['limit']) ? min(100, max(1, (int)$_GET['limit'])) : 20;
$offset = ($page - 1) * $limit;

// Get conversations
$stmt = $conn->prepare("
    SELECT 
        c.id,
        c.session_id,
        c.status,
        c.created_at,
        c.updated_at,
        (SELECT COUNT(*) FROM chat_messages WHERE conversation_id = c.id) as message_count,
        (SELECT message FROM chat_messages WHERE conversation_id = c.id ORDER BY created_at DESC LIMIT 1) as last_message
    FROM chat_conversations c
    WHERE c.user_id = ?
    ORDER BY c.updated_at DESC
    LIMIT ? OFFSET ?
");

$stmt->bind_param("iii", $userId, $limit, $offset);
$stmt->execute();
$result = $stmt->get_result();

$conversations = [];
while ($row = $result->fetch_assoc()) {
    $conversations[] = [
        'id' => (int)$row['id'],
        'session_id' => $row['session_id'],
        'status' => $row['status'],
        'message_count' => (int)$row['message_count'],
        'last_message' => $row['last_message'] ?? '',
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    ];
}

// Get total count
$countStmt = $conn->prepare("SELECT COUNT(*) as total FROM chat_conversations WHERE user_id = ?");
$countStmt->bind_param("i", $userId);
$countStmt->execute();
$countResult = $countStmt->get_result();
$total = $countResult->fetch_assoc()['total'];

sendSuccess('Conversations retrieved successfully', [
    'conversations' => $conversations,
    'pagination' => [
        'current_page' => $page,
        'per_page' => $limit,
        'total' => (int)$total,
        'total_pages' => (int)ceil($total / $limit),
    ]
]);

?>

