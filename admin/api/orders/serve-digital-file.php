<?php
/**
 * Serve Digital File API
 * This script verifies a signed JWT token and serves the digital file.
 * GET /api/orders/serve-digital-file.php?token={jwt_token}
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../../helpers/jwt_helper.php';

// Get the JWT token from the query parameters
$token = $_GET['token'] ?? '';

if (empty($token)) {
    sendError('Access token is missing.', 400);
}

// Verify the JWT token
$payload = verifyJwt($token, JWT_SECRET_KEY);

if (!$payload) {
    sendError('Invalid or expired access token.', 401);
}

// Extract file path and user ID from the payload
$digitalFilePath = $payload['file'] ?? null;
$userId = $payload['user_id'] ?? null;

if (empty($digitalFilePath) || empty($userId)) {
    sendError('Invalid token payload.', 400);
}

$digitalProductsDir = defined('DIGITAL_PRODUCT_PATH') ? DIGITAL_PRODUCT_PATH : (UPLOAD_PATH . 'digital_products/');
$productImagesDir = defined('PRODUCT_IMAGE_PATH') ? PRODUCT_IMAGE_PATH : (UPLOAD_PATH . 'products/');
$trimmedFilePath = trim($digitalFilePath);
$singleFileToServe = null;

// Check if it's an array format
if (strpos($trimmedFilePath, '[') === 0) {
    $files = json_decode($trimmedFilePath, true);
    
    // If it's a single file array (like ["video.mp4"]), serve it directly
    if (is_array($files) && count($files) === 1) {
        $singleFileToServe = $files[0]; // Use the single file directly
    } else if (is_array($files) && count($files) > 1) {
        // Multiple files - create ZIP (for sticker packs)
        // Zip file creation
        $zipTempPath = sys_get_temp_dir() . '/' . uniqid('digital_download_', true) . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($zipTempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            sendError('Could not create zip file. Server error.', 500);
        }

        $added = 0;
        foreach ($files as $f) {
            $fileName = basename(trim($f));
            if ($fileName === '')
                continue;

            // Check in digital products directory first, then fallback to product images
            $fullPath = $digitalProductsDir . $fileName;
            if (!file_exists($fullPath)) {
                $fullPath = $productImagesDir . $fileName;
            }

            $realFull = realpath($fullPath);
            $realBaseDigital = realpath($digitalProductsDir);
            $realBaseProducts = realpath($productImagesDir);

            if ($realFull !== false && (
                ($realBaseDigital !== false && strpos($realFull, $realBaseDigital) === 0) ||
                ($realBaseProducts !== false && strpos($realFull, $realBaseProducts) === 0)
            ) && is_readable($realFull)) {
                
                // Auto-convert images to WhatsApp compatible WebP format (512x512)
                $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                $converted = false;
                
                if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'])) {
                    $image = null;
                    if ($ext === 'png') {
                        $image = @imagecreatefrompng($realFull);
                    } else if ($ext === 'webp' && function_exists('imagecreatefromwebp')) {
                        $image = @imagecreatefromwebp($realFull);
                    } else {
                        $image = @imagecreatefromjpeg($realFull);
                    }
                    
                    if ($image !== false) {
                        // WhatsApp strict requirement: Exact 512x512 with transparent background
                        $resized = imagecreatetruecolor(512, 512);
                        imagealphablending($resized, false);
                        imagesavealpha($resized, true);
                        $transparent = imagecolorallocatealpha($resized, 255, 255, 255, 127);
                        imagefilledrectangle($resized, 0, 0, 512, 512, $transparent);
                        
                        $width = imagesx($image);
                        $height = imagesy($image);
                        
                        // Maintain aspect ratio while sizing to max 512
                        $ratio = min(512 / $width, 512 / $height);
                        $new_width = round($width * $ratio);
                        $new_height = round($height * $ratio);
                        $dst_x = round((512 - $new_width) / 2);
                        $dst_y = round((512 - $new_height) / 2);
                        
                        imagecopyresampled($resized, $image, $dst_x, $dst_y, 0, 0, $new_width, $new_height, $width, $height);
                        
                        // Use imagewebp if available. If not, try Imagick. If neither, fallback to original PNG (less compatible but won't crash)
                        $webpData = false;
                        if (function_exists('imagewebp')) {
                            // Buffer output to string so we can inject directly into ZipArchive
                            ob_start();
                            imagewebp($resized, null, 30); // LOWERED QUALITY TO 30 for <1MB packs
                            $webpData = ob_get_clean();
                        } else if (class_exists('Imagick')) {
                            // Using Imagick as secondary fallback for WebP encoding
                            try {
                                $imagick = new Imagick();
                                $imagick->readImageBlob(ob_get_clean()); // Placeholder for ob
                                // We redraw here for simplicity
                                ob_start();
                                imagepng($resized);
                                $pngData = ob_get_clean();
                                $imagick->readImageBlob($pngData);
                                $imagick->setImageFormat('webp');
                                $imagick->setImageCompressionQuality(30); // LOWERED QUALITY
                                $webpData = $imagick->getImageBlob();
                            } catch (Exception $e) {
                                $webpData = false;
                            }
                        }
                        
                        if ($webpData !== false) {
                            $cleanBase = preg_replace('/[^a-z0-9]/', '_', strtolower(pathinfo($fileName, PATHINFO_FILENAME)));
                            $webpFileName = ($cleanBase ?: 'sticker_' . $added) . '.webp';
                            $zip->addFromString($webpFileName, $webpData);
                            $added++;
                            $converted = true;
                            
                            // WhatsApp Tray Icon Generation: MUST be EXACTLY 96x96 WebP
                            if (!isset($trayGenerated)) {
                                $trayResized = imagecreatetruecolor(96, 96);
                                imagealphablending($trayResized, false);
                                imagesavealpha($trayResized, true);
                                $trayTransparent = imagecolorallocatealpha($trayResized, 255, 255, 255, 127);
                                imagefilledrectangle($trayResized, 0, 0, 96, 96, $trayTransparent);
                                
                                $trayRatio = min(96 / $width, 96 / $height);
                                $tray_w = (int)round($width * $trayRatio);
                                $tray_h = (int)round($height * $trayRatio);
                                $tray_x = (int)round((96 - $tray_w) / 2);
                                $tray_y = (int)round((96 - $tray_h) / 2);
                                
                                imagecopyresampled($trayResized, $image, $tray_x, $tray_y, 0, 0, $tray_w, $tray_h, $width, $height);
                                
                                $trayData = false;
                                if (function_exists('imagewebp')) {
                                    ob_start();
                                    imagewebp($trayResized, null, 80);
                                    $trayData = ob_get_clean();
                                } else if (class_exists('Imagick')) {
                                    try {
                                        $trayImagick = new Imagick();
                                        ob_start();
                                        imagepng($trayResized);
                                        $trayPng = ob_get_clean();
                                        $trayImagick->readImageBlob($trayPng);
                                        $trayImagick->setImageFormat('webp');
                                        $trayImagick->setImageCompressionQuality(80);
                                        $trayData = $trayImagick->getImageBlob();
                                    } catch (Exception $e) { $trayData = false; }
                                }
                                
                                if ($trayData !== false) {
                                    $zip->addFromString('whatsapp_tray_icon.webp', $trayData);
                                    $trayGenerated = true; // Ensure we only generate ONE tray icon per zip payload
                                }
                                imagedestroy($trayResized);
                            }
                        }
                        imagedestroy($image);
                        imagedestroy($resized);
                    }
                }
                
                // Fallback: If it's not an image, or conversion failed, add the original file
                if (!$converted) {
                    $zip->addFile($realFull, $fileName);
                    $added++;
                }
            }
        }
        $zip->close();

        if ($added === 0) {
            sendError('Digital files not found or inaccessible.', 404);
        }

        // Serve the ZIP file
        header('Content-Description: File Transfer');
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="digital_stickers.zip"');
        header('Content-Length: ' . filesize($zipTempPath));
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');

        if (ob_get_level()) {
            ob_end_clean();
        }
        readfile($zipTempPath);
        unlink($zipTempPath);
        exit;
    } else {
        sendError('Invalid file data.', 400);
    }
}

// If we have a single file to serve (either original or extracted from array)
if ($singleFileToServe !== null) {
    $trimmedFilePath = $singleFileToServe;
}

// Single file serving logic
$fileName = basename($trimmedFilePath);
if ($fileName === '' || preg_match('/[\/\\\\]/', $fileName)) {
    sendError('Invalid file.', 400);
}

$fullFilePath = $digitalProductsDir . $fileName;
if (!file_exists($fullFilePath)) {
    $fullFilePath = $productImagesDir . $fileName;
}

// Ensure resolved path is strictly inside either digital_products or products
$realFull = realpath($fullFilePath);
$realBaseDigital = realpath($digitalProductsDir);
$realBaseProducts = realpath($productImagesDir);

if ($realFull === false || (
    ($realBaseDigital === false || strpos($realFull, $realBaseDigital) !== 0) &&
    ($realBaseProducts === false || strpos($realFull, $realBaseProducts) !== 0)
)) {
    sendError('Digital file not found or inaccessible.', 404);
}

// Ensure the file exists and is readable
if (!is_readable($realFull)) {
    sendError('Digital file not found or inaccessible.', 404);
}
$fullFilePath = $realFull;

// Determine content type
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $fullFilePath);
finfo_close($finfo);

if ($mimeType === false) {
    $mimeType = 'application/octet-stream'; // Default if detection fails
}

// Set appropriate headers for file download
header('Content-Description: File Transfer');
header('Content-Type: ' . $mimeType);
header('Content-Disposition: attachment; filename="' . basename($fullFilePath) . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($fullFilePath));

// Clear output buffer
if (ob_get_level()) {
    ob_end_clean();
}

// Read the file and output it to the browser
readfile($fullFilePath);
exit;