<?php
/**
 * Test API for Bible Lens Stickers
 * Access this file in browser to test the Bible Lens stickers API
 * URL: /api/stickers/test-bible-lens.php
 * 
 * Optional parameters:
 * - page: Page number (default: 1)
 * - limit: Items per page (default: 50, max: 200)
 * - category: Filter by category (optional)
 */

// Call the actual API
$baseUrl = 'http://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . '/bible-lens-stickers.php';

// Get parameters
$params = $_GET;

// Build query string
if (!empty($params)) {
    $apiUrl = $baseUrl . '?' . http_build_query($params);
} else {
    $apiUrl = $baseUrl;
}

// Make request
$response = file_get_contents($apiUrl);

// Check if JSON parameter is set for raw JSON output
if (isset($_GET['json']) && $_GET['json'] == '1') {
    header('Content-Type: application/json');
    echo $response;
    exit;
}

// Parse JSON for HTML display
$data = json_decode($response, true);

// HTML Output
header('Content-Type: text/html');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Bible Lens Stickers API Test</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 1200px;
            margin: 20px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        h1 {
            color: #333;
            border-bottom: 2px solid #4CAF50;
            padding-bottom: 10px;
        }
        .api-info {
            background: #e8f5e9;
            padding: 15px;
            border-radius: 5px;
            margin: 20px 0;
        }
        .stats {
            display: flex;
            gap: 20px;
            margin: 20px 0;
        }
        .stat-box {
            background: #4CAF50;
            color: white;
            padding: 15px 25px;
            border-radius: 5px;
            text-align: center;
        }
        .stat-number {
            font-size: 24px;
            font-weight: bold;
        }
        .stat-label {
            font-size: 12px;
        }
        .stickers-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }
        .sticker-card {
            background: white;
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 10px;
            text-align: center;
        }
        .sticker-card img {
            max-width: 100%;
            height: auto;
            border-radius: 5px;
        }
        .sticker-info {
            margin-top: 10px;
            font-size: 12px;
            color: #666;
        }
        .sticker-id {
            font-weight: bold;
            color: #4CAF50;
        }
        .pagination {
            margin: 20px 0;
            padding: 15px;
            background: #f9f9f9;
            border-radius: 5px;
        }
        .raw-json {
            background: #333;
            color: #0f0;
            padding: 15px;
            border-radius: 5px;
            overflow-x: auto;
            font-family: monospace;
            font-size: 12px;
            margin: 20px 0;
        }
        a {
            color: #4CAF50;
            text-decoration: none;
        }
        a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🎨 Bible Lens Stickers API Test</h1>
        
        <div class="api-info">
            <strong>API Endpoint:</strong> <code><?php echo htmlspecialchars($apiUrl); ?></code><br>
            <strong>Raw JSON:</strong> <a href="?json=1<?php echo !empty($params) ? '&' . http_build_query($params) : ''; ?>">View Raw JSON</a>
        </div>

        <?php if ($data && isset($data['success']) && $data['success']): ?>
            <div class="stats">
                <div class="stat-box">
                    <div class="stat-number"><?php echo isset($data['data']['total_stickers']) ? $data['data']['total_stickers'] : 0; ?></div>
                    <div class="stat-label">Total Stickers</div>
                </div>
                <div class="stat-box">
                    <div class="stat-number"><?php echo isset($data['data']['stickers']) ? count($data['data']['stickers']) : 0; ?></div>
                    <div class="stat-label">On This Page</div>
                </div>
                <div class="stat-box">
                    <div class="stat-number"><?php echo isset($data['data']['feature']) ? $data['data']['feature'] : 'N/A'; ?></div>
                    <div class="stat-label">Feature</div>
                </div>
                <div class="stat-box">
                    <div class="stat-number"><?php echo isset($data['data']['is_shareable']) ? ($data['data']['is_shareable'] ? 'Yes' : 'No') : 'N/A'; ?></div>
                    <div class="stat-label">Shareable</div>
                </div>
            </div>

            <?php if (isset($data['data']['pagination'])): ?>
            <div class="pagination">
                <strong>Pagination:</strong> 
                Page <?php echo $data['data']['pagination']['current_page']; ?> of <?php echo $data['data']['pagination']['total_pages']; ?> 
                (<?php echo $data['data']['pagination']['per_page']; ?> per page)
                <?php if ($data['data']['pagination']['has_prev']): ?>
                    | <a href="?page=<?php echo $data['data']['pagination']['current_page'] - 1; ?>">← Previous</a>
                <?php endif; ?>
                <?php if ($data['data']['pagination']['has_next']): ?>
                    | <a href="?page=<?php echo $data['data']['pagination']['current_page'] + 1; ?>">Next →</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($data['data']['stickers'])): ?>
            <div class="stickers-grid">
                <?php foreach ($data['data']['stickers'] as $sticker): ?>
                <div class="sticker-card">
                    <img src="<?php echo htmlspecialchars($sticker['image_url']); ?>" alt="<?php echo htmlspecialchars($sticker['name']); ?>" onerror="this.src='data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🚫</text></svg>'">
                    <div class="sticker-info">
                        <div class="sticker-id">ID: <?php echo $sticker['id']; ?></div>
                        <div><?php echo htmlspecialchars(substr($sticker['name'], 0, 20)); ?>...</div>
                        <div>Category: <?php echo htmlspecialchars($sticker['category']); ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <p style="color: #666; text-align: center; padding: 20px;">No stickers found.</p>
            <?php endif; ?>

            <div class="raw-json">
                <strong>Raw JSON Response:</strong><br>
                <pre><?php echo htmlspecialchars(json_encode($data, JSON_PRETTY_PRINT)); ?></pre>
            </div>

        <?php else: ?>
            <div style="background: #ffebee; padding: 15px; border-radius: 5px; color: #c62828;">
                <strong>Error:</strong> <?php echo isset($data['message']) ? htmlspecialchars($data['message']) : 'Unknown error'; ?>
            </div>
            <div class="raw-json">
                <strong>Raw Response:</strong><br>
                <pre><?php echo htmlspecialchars($response); ?></pre>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
