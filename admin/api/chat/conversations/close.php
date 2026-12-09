<?php
/**
 * Close Conversation API
 * PUT /api/chat/conversations/close.php?id={conversation_id}
 * Closes a chat conversation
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
$input = json_decode(file_get_contents('php://input'), true);
if ($input && isset($input['id'])) {
    $conversationId = (int)$input['id'];
}

if ($conversationId <= 0) {
    sendValidationError(['id' => 'Conversation ID is required']);
}

// Check if conversation exists and belongs to user
$checkStmt = $conn->prepare("SELECT id FROM chat_conversations WHERE id = ? AND user_id = ?");
$checkStmt->bind_param("ii", $conversationId, $userId);
$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows === 0) {
    sendNotFound('Conversation not found');
}

// Close conversation
$stmt = $conn->prepare("UPDATE chat_conversations SET status = 'closed' WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $conversationId, $userId);

if ($stmt->execute()) {
    sendSuccess('Conversation closed successfully', [
        'conversation_id' => $conversationId,
    ]);
} else {
    sendError('Failed to close conversation: ' . $conn->error, 500);
}

?>

