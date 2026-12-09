<?php
/**
 * Get Chat Messages API
 * GET /api/chat/messages/list.php?conversation_id={id}
 * Returns all messages for a conversation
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
$conversationId = isset($_GET['conversation_id']) ? (int)$_GET['conversation_id'] : 0;

if ($conversationId <= 0) {
    sendValidationError(['conversation_id' => 'Conversation ID is required']);
}

// Verify conversation belongs to user
$checkStmt = $conn->prepare("SELECT id FROM chat_conversations WHERE id = ? AND user_id = ?");
$checkStmt->bind_param("ii", $conversationId, $userId);
$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows === 0) {
    sendNotFound('Conversation not found');
}

// Get messages
$stmt = $conn->prepare("
    SELECT id, sender_type, message, message_type, is_read, created_at
    FROM chat_messages
    WHERE conversation_id = ?
    ORDER BY created_at ASC
");

$stmt->bind_param("i", $conversationId);
$stmt->execute();
$result = $stmt->get_result();

$messages = [];
while ($msg = $result->fetch_assoc()) {
    $messages[] = [
        'id' => (int)$msg['id'],
        'sender_type' => $msg['sender_type'],
        'message' => $msg['message'],
        'message_type' => $msg['message_type'],
        'is_read' => (bool)$msg['is_read'],
        'created_at' => $msg['created_at'],
    ];
}

// Mark bot messages as read
$readStmt = $conn->prepare("
    UPDATE chat_messages 
    SET is_read = 1 
    WHERE conversation_id = ? AND sender_type = 'bot' AND is_read = 0
");
$readStmt->bind_param("i", $conversationId);
$readStmt->execute();

sendSuccess('Messages retrieved successfully', [
    'messages' => $messages,
    'total' => count($messages),
]);

?>

