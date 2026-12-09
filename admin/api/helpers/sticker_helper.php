<?php

/**
 * Helpers for sticker / digital image / video / audio products.
 */

function normalizeDigitalFileList(?string $digitalFilePath): array
{
    if ($digitalFilePath === null || trim($digitalFilePath) === '') {
        return [];
    }

    $files = [];
    $current = trim($digitalFilePath);

    for ($depth = 0; $depth < 25; $depth++) {
        if (is_array($current)) {
            break;
        }
        if (!is_string($current)) {
            break;
        }

        $trimmed = trim($current);
        if ($trimmed === '') {
            break;
        }

        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]*\.[a-zA-Z0-9]{2,5}$/', $trimmed)) {
            return [basename($trimmed)];
        }

        $firstChar = $trimmed[0];
        if ($firstChar === '[' || $firstChar === '"' || $firstChar === '{') {
            $decoded = json_decode($trimmed, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $current = $decoded;
                continue;
            }
        }

        break;
    }

    if (is_array($current)) {
        $flat = [];
        $walker = static function ($item) use (&$flat, &$walker): void {
            if (is_array($item)) {
                foreach ($item as $child) {
                    $walker($child);
                }
                return;
            }
            if (is_string($item) && trim($item) !== '') {
                $flat[] = trim($item);
            }
        };
        $walker($current);

        foreach ($flat as $item) {
            $normalized = normalizeDigitalFileList($item);
            foreach ($normalized as $fileName) {
                $files[] = $fileName;
            }
        }
    }

    if ($files === [] && is_string($digitalFilePath)) {
        if (preg_match_all(
            '/[a-zA-Z0-9][a-zA-Z0-9_.-]*\.(?:png|jpe?g|webp|gif|mp3|m4a|wav|aac|ogg|mp4|webm|mov|pdf|zip)/i',
            $digitalFilePath,
            $matches
        )) {
            foreach ($matches[0] as $match) {
                $files[] = basename($match);
            }
        }
    }

    $files = array_values(array_unique(array_filter(array_map(static function ($file) {
        $file = basename(trim((string)$file));
        return preg_match('/\.[a-zA-Z0-9]{2,5}$/', $file) ? $file : '';
    }, $files))));

    return $files;
}

function parseDigitalFileList(?string $digitalFilePath): array
{
    return normalizeDigitalFileList($digitalFilePath);
}

function pickPrimaryDigitalMediaFile(?string $digitalFilePath): ?string
{
    $videoExts = ['mp4', 'webm', 'mov', 'm4v', 'avi', 'mkv'];
    $audioExts = ['mp3', 'm4a', 'wav', 'aac', 'ogg'];
    $audioFile = null;

    foreach (parseDigitalFileList($digitalFilePath) as $fileName) {
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if (in_array($ext, $videoExts, true)) {
            return $fileName;
        }
        if ($audioFile === null && in_array($ext, $audioExts, true)) {
            $audioFile = $fileName;
        }
    }

    return $audioFile;
}

function detectDigitalMediaType(?string $fileName): string
{
    if ($fileName === null || trim($fileName) === '') {
        return 'none';
    }

    $ext = strtolower(pathinfo(basename($fileName), PATHINFO_EXTENSION));
    $videoExts = ['mp4', 'webm', 'mov', 'm4v', 'avi', 'mkv'];
    $audioExts = ['mp3', 'm4a', 'wav', 'aac', 'ogg'];

    if (in_array($ext, $videoExts, true)) {
        return 'video';
    }
    if (in_array($ext, $audioExts, true)) {
        return 'audio';
    }

    return 'none';
}

function parseDigitalImageFilenames(?string $digitalFilePath): array
{
    $imageExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    $result = [];

    foreach (normalizeDigitalFileList($digitalFilePath) as $fileName) {
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if (in_array($ext, $imageExts, true)) {
            $result[] = $fileName;
        }
    }

    return $result;
}

function getStickerPackRow(mysqli $conn, int $productId): ?array
{
    $tableCheck = $conn->query("SHOW TABLES LIKE 'sticker_packs'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        return null;
    }

    $stmt = $conn->prepare('SELECT id, total_stickers FROM sticker_packs WHERE product_id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->num_rows > 0 ? $result->fetch_assoc() : null;
    $stmt->close();

    return $row;
}

function getStickersTableColumns(mysqli $conn): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = [];
    $tableCheck = $conn->query("SHOW TABLES LIKE 'stickers'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        return $cache;
    }

    $result = $conn->query('SHOW COLUMNS FROM stickers');
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $cache[$row['Field']] = true;
        }
    }

    return $cache;
}

function pickStickerColumn(array $columns, array $candidates): ?string
{
    foreach ($candidates as $candidate) {
        if (isset($columns[$candidate])) {
            return $candidate;
        }
    }

    return null;
}

function getStickersFromPack(mysqli $conn, int $packId): array
{
    $columns = getStickersTableColumns($conn);
    if ($columns === []) {
        return [];
    }

    $packColumn = pickStickerColumn($columns, ['sticker_pack_id', 'pack_id']);
    $imageColumn = pickStickerColumn($columns, ['image_url', 'image', 'file_path', 'url']);
    if ($packColumn === null || $imageColumn === null) {
        return [];
    }

    $selectParts = ['id'];
    if (isset($columns['name'])) {
        $selectParts[] = 'name';
    } elseif (isset($columns['title'])) {
        $selectParts[] = 'title AS name';
    } else {
        $selectParts[] = "'' AS name";
    }

    $selectParts[] = $imageColumn . ' AS image_url';
    $orderColumn = pickStickerColumn($columns, ['display_order', 'sort_order', 'position']) ?? 'id';
    if ($orderColumn !== 'id') {
        $selectParts[] = $orderColumn;
    }

    $sql = sprintf(
        'SELECT %s FROM stickers WHERE %s = ? ORDER BY %s ASC, id ASC',
        implode(', ', $selectParts),
        $packColumn,
        $orderColumn
    );

    try {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param('i', $packId);
        $stmt->execute();
        $result = $stmt->get_result();

        $stickers = [];
        while ($row = $result->fetch_assoc()) {
            $stickers[] = $row;
        }
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        return [];
    }

    return $stickers;
}

function normalizeStickerImageUrl(string $imageUrl): string
{
    if ($imageUrl === '') {
        return '';
    }

    if (strpos($imageUrl, 'http') === 0) {
        return $imageUrl;
    }

    if (defined('IMAGE_BASE_URL')) {
        return IMAGE_BASE_URL . ltrim($imageUrl, '/');
    }

    if (defined('BASE_URL')) {
        return BASE_URL . '/' . ltrim($imageUrl, '/');
    }

    return $imageUrl;
}

function buildProductStickerData(
    mysqli $conn,
    int $productId,
    ?string $digitalFilePath,
    array $existingImages,
    bool $isDigital,
    ?string $categorySlug = null
): array {
    $packRow = getStickerPackRow($conn, $productId);
    $packId = $packRow ? (int)$packRow['id'] : null;
    $packTotal = $packRow ? (int)$packRow['total_stickers'] : 0;

    $seenUrls = [];
    $mergedImages = $existingImages;
    $stickerUrls = [];

    foreach ($existingImages as $img) {
        $url = is_array($img) ? ($img['url'] ?? '') : (string)$img;
        if ($url !== '') {
            $seenUrls[$url] = true;
        }
    }

    if ($packId) {
        foreach (getStickersFromPack($conn, $packId) as $sticker) {
            $url = normalizeStickerImageUrl(trim($sticker['image_url'] ?? ''));
            if ($url === '' || isset($seenUrls[$url])) {
                continue;
            }

            $seenUrls[$url] = true;
            $stickerUrls[] = $url;
            $mergedImages[] = [
                'url' => $url,
                'is_primary' => false,
            ];
        }
    }

    foreach (parseDigitalImageFilenames($digitalFilePath) as $fileName) {
        $url = IMAGE_BASE_URL . 'digital_products/' . $fileName;
        if (isset($seenUrls[$url])) {
            continue;
        }

        $seenUrls[$url] = true;
        $stickerUrls[] = $url;
        $mergedImages[] = [
            'url' => $url,
            'is_primary' => false,
        ];
    }

    $isStickerCategory = $categorySlug !== null && stripos($categorySlug, 'sticker') !== false;

    // Gallery uploads (product_images) are the sticker set for many legacy packs like Grapes.
    if ($isStickerCategory || ($isDigital && count($existingImages) > 1)) {
        foreach ($existingImages as $img) {
            $url = is_array($img) ? trim((string)($img['url'] ?? '')) : trim((string)$img);
            if ($url === '' || in_array($url, $stickerUrls, true)) {
                continue;
            }

            $stickerUrls[] = $url;
        }
    }

    $stickersPreview = [];
    $previewIndex = 0;
    foreach ($stickerUrls as $url) {
        $stickersPreview[] = [
            'id' => $previewIndex + 1,
            'image_url' => $url,
            'is_preview' => $previewIndex < 2,
        ];
        $previewIndex++;
    }

    $totalStickers = count($stickersPreview);
    if ($totalStickers === 0 && $packTotal > 0) {
        $totalStickers = $packTotal;
    }

    $primaryMediaFile = pickPrimaryDigitalMediaFile($digitalFilePath);
    $mediaType = detectDigitalMediaType($primaryMediaFile);
    $isStickerPack = $packId !== null
        || $isStickerCategory
        || ($isDigital && $totalStickers > 0 && $primaryMediaFile === null);

    return [
        'images' => $mergedImages,
        'stickers_preview' => $stickersPreview,
        'is_sticker_pack' => $isStickerPack,
        'total_stickers' => $totalStickers,
        'sticker_pack_id' => $packId,
        'media_type' => $mediaType,
        'primary_digital_file' => $primaryMediaFile,
        'digital_files' => normalizeDigitalFileList($digitalFilePath),
    ];
}
