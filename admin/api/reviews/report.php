<?php
/**
 * Report Review API
 * POST /api/reviews/report.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

try {
    $user = verifyAuth(false);

    if (!$user) {
        sendError('Authentication required', null, 401);
    }
    $userId = $user['id'];
    
    $data = json_decode(file_get_contents('php://input'), true);
    $reviewId = intval($data['review_id'] ?? 0);
    $reason = securityCleanText($data['reason'] ?? 'other', 100) ?? 'other';
    $description = securityCleanText($data['description'] ?? null, 1000);
    
    if (!$reviewId) {
        sendValidationError(['review_id' => 'Review ID is required']);
    }
    
    // Verify review exists
    $reviewCheck = $conn->prepare("SELECT id, user_id FROM reviews WHERE id = ?");
    $reviewCheck->bind_param("i", $reviewId);
    $reviewCheck->execute();
    $review = $reviewCheck->get_result()->fetch_assoc();
    
    if (!$review) {
        sendNotFound('Review not found');
    }
    
    // Check if user already reported this review
    $reportCheck = $conn->prepare("SELECT id FROM review_reports WHERE review_id = ? AND user_id = ?");
    $reportCheck->bind_param("ii", $reviewId, $userId);
    $reportCheck->execute();
    if ($reportCheck->get_result()->num_rows > 0) {
        sendError('You have already reported this review');
    }
    
    // Create report
    $insertReport = $conn->prepare("
        INSERT INTO review_reports (review_id, user_id, reason, description)
        VALUES (?, ?, ?, ?)
    ");
    $insertReport->bind_param("iiss", $reviewId, $userId, $reason, $description);
    $insertReport->execute();
    
    sendSuccess('Review reported successfully. Our team will review it.', [
        'review_id' => $reviewId,
        'report_id' => $conn->insert_id
    ]);
    
} catch (Exception $e) {
    sendError('Failed to report review: ' . $e->getMessage());
}

