<?php
session_start();
require_once 'db.php';

// Check authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$action = $_POST['action'] ?? '';
$review_id = intval($_POST['id'] ?? 0);

if (!$review_id) {
    echo json_encode(['success' => false, 'message' => 'Review ID is required']);
    exit;
}

try {
    switch ($action) {
        case 'approve':
            $stmt = $conn->prepare("UPDATE reviews SET status = 'approved', updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("i", $review_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Review approved successfully']);
            } else {
                throw new Exception('Failed to approve review');
            }
            break;
            
        case 'reject':
            $stmt = $conn->prepare("UPDATE reviews SET status = 'rejected', updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("i", $review_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Review rejected successfully']);
            } else {
                throw new Exception('Failed to reject review');
            }
            break;
            
        case 'delete':
            $stmt = $conn->prepare("DELETE FROM reviews WHERE id = ?");
            $stmt->bind_param("i", $review_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Review deleted successfully']);
            } else {
                throw new Exception('Failed to delete review');
            }
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>