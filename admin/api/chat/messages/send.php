<?php
/**
 * Send Chat Message API
 * POST /api/chat/messages/send.php
 * Sends user message and gets bot response
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/chat_helper.php';

// Verify authentication (optional)
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}

$userId = $user['id'];

// Check if tables exist
$tableCheck = $conn->query("SHOW TABLES LIKE 'chat_conversations'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    sendError('Chat feature is not available. Please contact support.', 503);
}

// Get request data
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

$conversationId = isset($input['conversation_id']) ? (int)$input['conversation_id'] : 0;
$message = securityCleanText($input['message'] ?? '', 2000) ?? '';

// Validation
if ($conversationId <= 0) {
    sendValidationError(['conversation_id' => 'Conversation ID is required']);
}

if (empty($message)) {
    sendValidationError(['message' => 'Message is required']);
}

// Verify conversation belongs to user
$checkStmt = $conn->prepare("SELECT id, status FROM chat_conversations WHERE id = ? AND user_id = ?");
$checkStmt->bind_param("ii", $conversationId, $userId);
$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows === 0) {
    sendNotFound('Conversation not found');
}

$conversation = $checkResult->fetch_assoc();

// If conversation is closed, reopen it
if ($conversation['status'] === 'closed') {
    $reopenStmt = $conn->prepare("UPDATE chat_conversations SET status = 'active' WHERE id = ?");
    $reopenStmt->bind_param("i", $conversationId);
    $reopenStmt->execute();
}

// Save user message
$userMsgStmt = $conn->prepare("
    INSERT INTO chat_messages (conversation_id, sender_type, message, message_type)
    VALUES (?, 'user', ?, 'text')
");

$userMsgStmt->bind_param("is", $conversationId, $message);

if (!$userMsgStmt->execute()) {
    sendError('Failed to save message: ' . $conn->error, 500);
}

$userMessageId = $conn->insert_id;

// Update conversation timestamp
$updateStmt = $conn->prepare("UPDATE chat_conversations SET updated_at = NOW() WHERE id = ?");
$updateStmt->bind_param("i", $conversationId);
$updateStmt->execute();

// Get AI bot response
$intentMatch = matchIntent($message, $userId);
$intentMatch['user_message'] = $message;
$botResponse = generateBotResponse($intentMatch, $userId, $conversationId);

// Save bot response
$botMsgStmt = $conn->prepare("
    INSERT INTO chat_messages (conversation_id, sender_type, message, message_type)
    VALUES (?, 'bot', ?, 'text')
");

$botMsgStmt->bind_param("is", $conversationId, $botResponse);

if (!$botMsgStmt->execute()) {
    sendError('Failed to save bot response: ' . $conn->error, 500);
}

$botMessageId = $conn->insert_id;

sendSuccess('Message sent successfully', [
    'user_message' => [
        'id' => $userMessageId,
        'message' => $message,
        'created_at' => date('Y-m-d H:i:s'),
    ],
    'bot_response' => [
        'id' => $botMessageId,
        'message' => $botResponse,
        'intent' => $intentMatch['intent']['intent_name'] ?? 'unknown',
        'confidence' => $intentMatch['confidence'] ?? 0,
        'created_at' => date('Y-m-d H:i:s'),
    ],
]);

?>

