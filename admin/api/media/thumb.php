<?php
/**
 * Product list thumbnail — GET /api/media/thumb.php?w=420&src=<imageUrl>
 *
 * - PNG source  -> PNG output (transparency preserved, no black background)
 * - JPEG/WebP/GIF -> JPEG output on white background
 * - Cached on disk under uploads/cache/thumbs
 * - Local uploads only (no SSRF); any failure redirects to the original file
 */
ob_start();
require_once __DIR__ . '/../config.php';

@ini_set('memory_limit', '256M');

function thumbSendAndExit($path, $mime, $maxAge = 2592000) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: ' . $mime);
    header('Cache-Control: public, max-age=' . $maxAge . ', immutable');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

function thumbFallbackRedirect($src) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Location: ' . $src, true, 302);
    exit;
}

$src = isset($_GET['src']) ? trim((string)$_GET['src']) : '';
$w = isset($_GET['w']) ? (int)$_GET['w'] : 420;
$w = max(80, min($w, 1200));

if ($src === '') {
    while (ob_get_level() > 0) { ob_end_clean(); }
    http_response_code(400);
    header('Content-Type: text/plain');
    echo 'src required';
    exit;
}

$src = str_replace('\\/', '/', $src);
$hostBase = rtrim(BASE_URL, '/');
$uploadsBase = rtrim(IMAGE_BASE_URL, '/');

if (strpos($src, 'http://') === 0 || strpos($src, 'https://') === 0) {
    if (strpos($src, $hostBase) !== 0 && strpos($src, $uploadsBase) !== 0) {
        thumbFallbackRedirect($src);
    }
    $path = parse_url($src, PHP_URL_PATH);
    $localFile = __DIR__ . '/../../' . ltrim((string)$path, '/');
} else {
    $rel = ltrim($src, '/');
    if (strpos($rel, 'uploads/') !== 0) {
        $rel = 'uploads/' . $rel;
    }
    $localFile = __DIR__ . '/../../' . $rel;
}

$realFile = realpath($localFile);
$uploadsRoot = realpath(__DIR__ . '/../../uploads');
if (!$realFile || !$uploadsRoot || strpos($realFile, $uploadsRoot) !== 0 || !is_file($realFile)) {
    while (ob_get_level() > 0) { ob_end_clean(); }
    http_response_code(404);
    header('Content-Type: text/plain');
    echo 'not found';
    exit;
}

$ext = strtolower(pathinfo($realFile, PATHINFO_EXTENSION));
$isPng = ($ext === 'png');
$outExt = $isPng ? 'png' : 'jpg';
$outMime = $isPng ? 'image/png' : 'image/jpeg';

$cacheDir = __DIR__ . '/../../uploads/cache/thumbs';
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0755, true);
}
$cacheFile = $cacheDir . '/' . md5($realFile . '|' . $w . '|' . filemtime($realFile)) . '.' . $outExt;

if (!is_file($cacheFile)) {
    if (!function_exists('imagecreatetruecolor')) {
        thumbFallbackRedirect(str_replace(__DIR__ . '/../../', rtrim(BASE_URL, '/') . '/', $realFile));
    }

    $srcImg = null;
    switch ($ext) {
        case 'jpg':
        case 'jpeg':
            $srcImg = @imagecreatefromjpeg($realFile);
            break;
        case 'png':
            $srcImg = @imagecreatefrompng($realFile);
            break;
        case 'webp':
            if (function_exists('imagecreatefromwebp')) {
                $srcImg = @imagecreatefromwebp($realFile);
            }
            break;
        case 'gif':
            $srcImg = @imagecreatefromgif($realFile);
            break;
    }

    if (!$srcImg) {
        thumbFallbackRedirect(rtrim(BASE_URL, '/') . '/' . ltrim(str_replace($uploadsRoot, 'uploads', $realFile), '/'));
    }

    $ow = imagesx($srcImg);
    $oh = imagesy($srcImg);
    $nw = min($w, $ow);
    $nh = max(1, (int)round($oh * ($nw / max(1, $ow))));

    $dst = imagecreatetruecolor($nw, $nh);
    if ($isPng) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefill($dst, 0, 0, $transparent);
        imagealphablending($dst, true);
        imagecopyresampled($dst, $srcImg, 0, 0, 0, 0, $nw, $nh, $ow, $oh);
        imagepng($dst, $cacheFile, 6);
    } else {
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefill($dst, 0, 0, $white);
        imagecopyresampled($dst, $srcImg, 0, 0, 0, 0, $nw, $nh, $ow, $oh);
        imagejpeg($dst, $cacheFile, 85);
    }
    imagedestroy($dst);
    imagedestroy($srcImg);
}

thumbSendAndExit($cacheFile, $outMime);
