<?php
/**
 * Image Helper Functions
 * Handles image URL resolution and file existence checking
 */

/**
 * Get the actual image URL, checking if file exists and trying alternative extensions
 * 
 * @param string $imageUrl The image URL from database (can be filename or full URL)
 * @return string|null The verified image URL or null if not found
 */
function getVerifiedImageUrl($imageUrl) {
    if (empty($imageUrl)) {
        return null;
    }
    
    // Force old template domain to current production domain
    $imageUrl = str_replace(
        'https://ecommercepanel.templateforwebsites.com/',
        BASE_URL,
        (string)$imageUrl
    );

    // If already a full URL, check if it exists
    if (strpos($imageUrl, 'http://') === 0 || strpos($imageUrl, 'https://') === 0) {
        // For full URLs, we can't check file existence directly
        // But we can try to verify by checking the local path
        $parsedUrl = parse_url($imageUrl);
        if (isset($parsedUrl['path'])) {
            $localPath = __DIR__ . '/../../' . ltrim($parsedUrl['path'], '/');
            if (file_exists($localPath)) {
                return $imageUrl;
            }
        }
        // If full URL but file doesn't exist locally, return as is (might be external)
        return $imageUrl;
    }
    
    $normalizedInput = trim((string)$imageUrl);
    $normalizedInput = str_replace('\\', '/', $normalizedInput);
    $normalizedInput = preg_replace('#^https?://[^/]+/#i', '', $normalizedInput);
    $normalizedInput = ltrim($normalizedInput, '/');
    $normalizedInput = preg_replace('#^uploads/#i', '', $normalizedInput);

    // If DB already stores "products/xxx.ext", verify exact file first
    if ($normalizedInput !== '' && strpos($normalizedInput, 'products/') === 0) {
        $relativePath = substr($normalizedInput, strlen('products/'));
        if ($relativePath !== '' && file_exists(PRODUCT_IMAGE_PATH . $relativePath)) {
            return IMAGE_BASE_URL . 'products/' . $relativePath;
        }
    }

    // Extract filename and extension
    $filename = basename($normalizedInput);
    $pathInfo = pathinfo($filename);
    $baseName = $pathInfo['filename'];
    $originalExt = isset($pathInfo['extension']) ? strtolower($pathInfo['extension']) : '';
    
    // Try original extension first
    $extensions = [$originalExt];
    
    // Add alternative extensions to try
    $altExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    foreach ($altExtensions as $ext) {
        if ($ext !== $originalExt) {
            $extensions[] = $ext;
        }
    }
    
    // Try each extension
    foreach ($extensions as $ext) {
        $testFilename = $baseName . ($ext ? '.' . $ext : '');
        $localPath = PRODUCT_IMAGE_PATH . $testFilename;
        
        if (file_exists($localPath)) {
            return IMAGE_BASE_URL . 'products/' . $testFilename;
        }
    }
    
    // Do not fuzzy-match with glob (it can map wrong sticker file).
    // Return deterministic path so each uploaded DB row keeps its own image.
    if ($filename !== '') {
        return IMAGE_BASE_URL . 'products/' . $filename;
    }
    return IMAGE_BASE_URL . ltrim((string)$imageUrl, '/');
}

/**
 * List/card thumbnail URL (resized JPEG via thumb.php) — much faster on mobile.
 */
function productListThumbUrl($fullUrl, $w = 420) {
    if (empty($fullUrl)) {
        return null;
    }
    $w = max(80, min((int)$w, 1200));
    return rtrim(API_BASE_URL, '/') . '/media/thumb.php?w=' . $w . '&src=' . rawurlencode($fullUrl);
}

/**
 * Check if image file exists on server
 * 
 * @param string $imageUrl The image URL to check
 * @return bool True if file exists, false otherwise
 */
function imageFileExists($imageUrl) {
    if (empty($imageUrl)) {
        return false;
    }
    
    // If full URL, extract local path
    if (strpos($imageUrl, 'http://') === 0 || strpos($imageUrl, 'https://') === 0) {
        $parsedUrl = parse_url($imageUrl);
        if (isset($parsedUrl['path'])) {
            $localPath = __DIR__ . '/../../' . ltrim($parsedUrl['path'], '/');
            return file_exists($localPath);
        }
        return false;
    }
    
    // Check local path
    $localPath = PRODUCT_IMAGE_PATH . basename($imageUrl);
    return file_exists($localPath);
}

