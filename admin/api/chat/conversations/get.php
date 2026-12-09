<?php
/**
 * Get Conversation Details API
 * GET /api/chat/conversations/get.php?id={conversation_id}
 * Returns conversation with all messages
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

// Get conversation ID
$conversationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($conversationId <= 0) {
    sendValidationError(['id' => 'Conversation ID is required']);
}

// Check if chat_conversations table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'chat_conversations'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    sendError('Chat feature is not available. Please contact support.', 503);
}

// Get conversation
$stmt = $conn->prepare("
    SELECT id, session_id, status, created_at, updated_at
    FROM chat_conversations
    WHERE id = ? AND user_id = ?
");

$stmt->bind_param("ii", $conversationId, $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    sendNotFound('Conversation not found');
}

$conversation = $result->fetch_assoc();

// Get messages
$messagesStmt = $conn->prepare("
    SELECT id, sender_type, message, message_type, is_read, created_at
    FROM chat_messages
    WHERE conversation_id = ?
    ORDER BY created_at ASC
");

$messagesStmt->bind_param("i", $conversationId);
$messagesStmt->execute();
$messagesResult = $messagesStmt->get_result();

$messages = [];
while ($msg = $messagesResult->fetch_assoc()) {
    $messages[] = [
        'id' => (int)$msg['id'],
        'sender_type' => $msg['sender_type'],
        'message' => $msg['message'],
        'message_type' => $msg['message_type'],
        'is_read' => (bool)$msg['is_read'],
        'created_at' => $msg['created_at'],
    ];
}

sendSuccess('Conversation retrieved successfully', [
    'conversation' => [
        'id' => (int)$conversation['id'],
        'session_id' => $conversation['session_id'],
        'status' => $conversation['status'],
        'created_at' => $conversation['created_at'],
        'updated_at' => $conversation['updated_at'],
    ],
    'messages' => $messages,
]);

?>

