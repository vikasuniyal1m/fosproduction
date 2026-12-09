<?php
/**
 * Get Banners List API
 * GET /api/banners/list.php
 * 
 * Fetches banners from the database AND scans the physical banners directory 
 * to ensure all available images are shown in the UI.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';

// Parameters
$position = isset($_GET['position']) ? $_GET['position'] : null; // Optional: top, middle, bottom
$status = isset($_GET['status']) ? $_GET['status'] : 'active'; // active, all

$now = date('Y-m-d H:i:s');
$where = "1=1";
$params = [];
$types = "";

// Only filter by position if explicitly requested
if ($position) {
    $where .= " AND position = ?";
    $params[] = $position;
    $types .= "s";
}

// Filter by status and date range if 'active' is requested
if ($status === 'active') {
    $where .= " AND status = 'active' AND (start_date IS NULL OR start_date <= ?) AND (end_date IS NULL OR end_date >= ?)";
    $params[] = $now;
    $params[] = $now;
    $types .= "ss";
}

// 1. Fetch banners from Database
$sql = "SELECT id, title, description, image_url, link_url, link_text, position, status, start_date, end_date FROM banners WHERE $where ORDER BY created_at DESC";
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$banners = [];
$dbImageFiles = []; // Keep track of filenames already in DB

while ($row = $result->fetch_assoc()) {
    $imageUrl = null;
    $imgPath = $row['image_url'];
    
    if (!empty($imgPath)) {
        // Normalize filename for tracking
        $filename = basename($imgPath);
        $physicalPath = __DIR__ . '/../../uploads/banners/' . $filename;
        
        // Filter out broken DB records: If it's not an external URL AND the file doesn't exist, skip it.
        if (strpos($imgPath, 'http') !== 0 && !file_exists($physicalPath)) {
            continue; // Skip this banner entirely, image is deleted/missing
        }
        
        $dbImageFiles[] = $filename;
        
        // Construct full URL
        if (strpos($imgPath, 'http') === 0) {
            $imageUrl = $imgPath;
        } elseif (strpos($imgPath, 'banners/') === 0) {
            $imageUrl = IMAGE_BASE_URL . $imgPath;
        } else {
            $imageUrl = IMAGE_BASE_URL . 'banners/' . $imgPath;
        }
    } else {
        // Skip banners without any image configured
        continue;
    }
    
    $banners[] = [
        'id' => (int)$row['id'],
        'title' => $row['title'] ?? 'Promotion',
        'description' => $row['description'] ?? '',
        'image' => $imageUrl,
        'link_url' => $row['link_url'] ?? '',
        'link_text' => $row['link_text'] ?? 'Learn More',
        'position' => $row['position'] ?? 'top',
        'status' => $row['status'] ?? 'active'
    ];
}

// 2. Scan Physical Banners Folder for "Whatever images available"
// This ensures any newly uploaded files are shown even if not in DB yet
$bannerDir = __DIR__ . '/../../uploads/banners/';
if (is_dir($bannerDir)) {
    $files = scandir($bannerDir);
    $virtualId = 10000; // High ID for virtual banners to avoid conflict
    
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') continue;
        
        // Support common image types
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
            
            // Check if this file is already in our DB list
            if (!in_array($file, $dbImageFiles)) {
                $banners[] = [
                    'id' => $virtualId++,
                    'title' => ucfirst(str_replace(['_', '-'], ' ', pathinfo($file, PATHINFO_FILENAME))),
                    'description' => 'Check out our latest collection!',
                    'image' => IMAGE_BASE_URL . 'banners/' . $file,
                    'link_url' => '',
                    'link_text' => 'Shop Now',
                    'position' => $position ?: 'top', // Default to requested or 'top'
                    'status' => 'active',
                    'is_virtual' => true // Flag indicating it's file-based
                ];
            }
        }
    }
}

// Return combined results
sendSuccess('Banners retrieved successfully', [
    'banners' => $banners,
    'total' => count($banners),
    'source' => 'hybrid (db + folder)'
]);

?>

