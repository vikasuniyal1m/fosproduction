<?php
/**
 * digital-file-helper.php
 *
 * Shared helper for safely decoding digital_file_path from the database.
 * The admin panel has a bug where every save/update re-encodes the JSON,
 * producing deeply nested strings like:
 *   ["[\"[\\\"filename.png\\\"]\"]"]
 * This function robustly unwinds all layers to extract the real filenames.
 */

/**
 * Safely decode digital_file_path, unwinding ANY level of recursive JSON encoding.
 * Returns a clean, flat array of filename strings (e.g. ["file1.png", "video.mp4"]).
 *
 * @param string|null $digitalFilePath  The raw value from the database
 * @return string[]                     Flat array of clean filenames
 */
function safeDecodeDigitalFilePath(?string $digitalFilePath): array
{
    if ($digitalFilePath === null || trim($digitalFilePath) === '') {
        return [];
    }

    $current = trim($digitalFilePath);

    // Phase 1: Iteratively decode nested JSON strings/arrays (max 50 levels)
    for ($depth = 0; $depth < 50; $depth++) {
        if (!is_string($current)) {
            break;
        }

        $trimmed = trim($current);
        if ($trimmed === '') {
            break;
        }

        // If it looks like a clean filename already, return it
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.\-]*\.[a-zA-Z0-9]{2,5}$/', $trimmed)) {
            return [$trimmed];
        }

        // Try to JSON-decode
        $firstChar = $trimmed[0];
        if ($firstChar === '[' || $firstChar === '"' || $firstChar === '{') {
            $decoded = json_decode($trimmed, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                if (is_array($decoded)) {
                    $current = $decoded;
                    continue;
                }
                if (is_string($decoded)) {
                    $current = $decoded;
                    continue;
                }
            }
        }

        // Not JSON-parseable – treat as literal (comma-separated or single filename)
        break;
    }

    // Phase 2: If we ended up with an array, flatten it recursively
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

        // Each element might STILL be a nested JSON string – recurse
        $result = [];
        foreach ($flat as $item) {
            $inner = safeDecodeDigitalFilePath($item);
            $result = array_merge($result, $inner);
        }

        // Deduplicate and filter to real filenames
        $result = array_values(array_unique(array_filter(array_map(static function ($file) {
            $file = basename(trim((string)$file));
            return preg_match('/\.[a-zA-Z0-9]{2,5}$/', $file) ? $file : '';
        }, $result))));

        return $result;
    }

    // Phase 3: We have a non-JSON string. Try comma-separated.
    if (is_string($current)) {
        $parts = explode(',', $current);
        $result = [];
        foreach ($parts as $part) {
            $part = basename(trim($part));
            if ($part !== '' && preg_match('/\.[a-zA-Z0-9]{2,5}$/', $part)) {
                $result[] = $part;
            }
        }
        if (!empty($result)) {
            return array_values(array_unique($result));
        }
    }

    // Phase 4: Last-resort regex extraction of filenames from the raw string
    if (is_string($digitalFilePath)) {
        if (preg_match_all(
            '/[a-zA-Z0-9][a-zA-Z0-9_.\-]*\.(?:png|jpe?g|webp|gif|mp3|m4a|wav|aac|ogg|mp4|webm|mov|pdf|zip|doc|docx)/i',
            $digitalFilePath,
            $matches
        )) {
            return array_values(array_unique($matches[0]));
        }
    }

    return [];
}
