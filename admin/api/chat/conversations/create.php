<?php
/**
 * Create Chat Conversation API
 * POST /api/chat/conversations/create.php
 * Creates a new chat session for user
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
    sendError('Chat feature is not available. Please contact support.', 503);
}

// Generate session ID
$sessionId = 'CHAT_' . $userId . '_' . time() . '_' . uniqid();

// Check if user has active conversation
$checkStmt = $conn->prepare("SELECT id, session_id FROM chat_conversations WHERE user_id = ? AND status = 'active' ORDER BY created_at DESC LIMIT 1");
$checkStmt->bind_param("i", $userId);
$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows > 0) {
    // Return existing active conversation
    $existing = $checkResult->fetch_assoc();
    sendSuccess('Active conversation found', [
        'conversation_id' => (int)$existing['id'],
        'session_id' => $existing['session_id'],
    ]);
}

// Create new conversation
$stmt = $conn->prepare("
    INSERT INTO chat_conversations (user_id, session_id, status)
    VALUES (?, ?, 'active')
");

$stmt->bind_param("is", $userId, $sessionId);

if ($stmt->execute()) {
    $conversationId = $conn->insert_id;
    
    // Send welcome message from bot
    $welcomeMessage = "Hello! How can I help you today? You can ask about order status, payment, shipping, or anything else.";
    
    $messageStmt = $conn->prepare("
        INSERT INTO chat_messages (conversation_id, sender_type, message, message_type)
        VALUES (?, 'bot', ?, 'text')
    ");
    $messageStmt->bind_param("is", $conversationId, $welcomeMessage);
    $messageStmt->execute();
    
    sendSuccess('Conversation created successfully', [
        'conversation_id' => $conversationId,
        'session_id' => $sessionId,
    ], 201);
} else {
    sendError('Failed to create conversation: ' . $conn->error, 500);
}

?>

