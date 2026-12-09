<?php
/**
 * Create Product Review API
 * POST /api/reviews/create.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';

// Only allow POST method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', null, 405);
}

// Verify authentication
$user = verifyAuth(false);

if (!$user) {
    sendError('Authentication required', null, 401);
}

$userId = $user['id'];

// Get input data
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

$product_id = isset($input['product_id']) ? (int)$input['product_id'] : 0;
$rating = isset($input['rating']) ? (int)$input['rating'] : 0;
$title = securityCleanText($input['title'] ?? '', 150) ?? '';
$comment = securityCleanText($input['comment'] ?? '', 2000) ?? '';

// Validation
$errors = [];

if ($product_id <= 0) {
    $errors['product_id'] = 'Valid product ID is required';
}

if ($rating < 1 || $rating > 5) {
    $errors['rating'] = 'Rating must be between 1 and 5';
}

if (empty($comment)) {
    $errors['comment'] = 'Review comment is required';
}

if (!empty($errors)) {
    sendValidationError($errors);
}

// Verify product exists
$productStmt = $conn->prepare("SELECT id, name FROM products WHERE id = ? AND status = 'active'");
$productStmt->bind_param("i", $product_id);
$productStmt->execute();
$productResult = $productStmt->get_result();

if ($productResult->num_rows === 0) {
    sendNotFound('Product not found');
}

// Check if user already reviewed this product
$existingStmt = $conn->prepare("SELECT id, status FROM reviews WHERE user_id = ? AND product_id = ?");
$existingStmt->bind_param("ii", $user['id'], $product_id);
$existingStmt->execute();
$existingResult = $existingStmt->get_result();
$existingReview = $existingResult->fetch_assoc();

if ($existingReview) {
    // Update existing review
    $reviewId = $existingReview['id'];
    $previousStatus = $existingReview['status'];
    
    // If review was previously rejected, allow resubmission with pending status
    // If review was approved or pending, update it but keep the status
    $newStatus = ($previousStatus == 'rejected') ? 'pending' : $previousStatus;
    
    $updateStmt = $conn->prepare("UPDATE reviews SET rating = ?, title = ?, comment = ?, status = ?, updated_at = NOW() WHERE id = ?");
    $updateStmt->bind_param("isssi", $rating, $title, $comment, $newStatus, $reviewId);
    
    if ($updateStmt->execute()) {
        $message = $previousStatus == 'rejected' 
            ? 'Review updated and resubmitted successfully. It will be published after approval.'
            : 'Review updated successfully.';
        
        sendSuccess($message, [
            'review_id' => $reviewId,
            'status' => $newStatus,
            'updated' => true
        ], 200);
    } else {
        sendError('Failed to update review: ' . $conn->error);
    }
} else {
    // Insert new review
    $stmt = $conn->prepare("INSERT INTO reviews (user_id, product_id, rating, title, comment, status, created_at) 
                            VALUES (?, ?, ?, ?, ?, 'pending', NOW())");
    $stmt->bind_param("iiiss", $user['id'], $product_id, $rating, $title, $comment);

    if ($stmt->execute()) {
        $reviewId = $conn->insert_id;
        
        sendSuccess('Review submitted successfully. It will be published after approval.', [
            'review_id' => $reviewId,
            'status' => 'pending',
            'updated' => false
        ], 201);
    } else {
        sendError('Failed to submit review: ' . $conn->error);
    }
}

?>

