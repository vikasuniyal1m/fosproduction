<?php
/**
 * File-based rate limiter (no Redis required).
 */

function rateLimitKey($bucket) {
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP']
        ?? $_SERVER['HTTP_X_FORWARDED_FOR']
        ?? $_SERVER['REMOTE_ADDR']
        ?? 'unknown';
    if (strpos($ip, ',') !== false) {
        $ip = trim(explode(',', $ip)[0]);
    }
    return preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $bucket . '_' . $ip);
}

/**
 * Enforce max $max requests per $windowSeconds for $bucket.
 * On exceed: sends 429 JSON and exits.
 */
function enforceRateLimit($bucket, $max = 10, $windowSeconds = 60) {
    $dir = __DIR__ . '/../../logs/rate_limit';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $file = $dir . '/' . rateLimitKey($bucket) . '.json';
    $now = time();
    $data = ['start' => $now, 'count' => 0];
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        $parsed = json_decode($raw ?: '', true);
        if (is_array($parsed) && isset($parsed['start'], $parsed['count'])) {
            $data = $parsed;
        }
    }
    if (($now - (int)$data['start']) >= $windowSeconds) {
        $data = ['start' => $now, 'count' => 0];
    }
    $data['count'] = (int)$data['count'] + 1;
    @file_put_contents($file, json_encode($data), LOCK_EX);

    if ($data['count'] > $max) {
        $retry = max(1, $windowSeconds - ($now - (int)$data['start']));
        header('Retry-After: ' . $retry);
        if (function_exists('sendError')) {
            sendError('Too many requests. Please try again later.', ['retry_after' => $retry], 429);
        }
        http_response_code(429);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Too many requests. Please try again later.']);
        exit;
    }
}
