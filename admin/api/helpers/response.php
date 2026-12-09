<?php
/**
 * API Response Helper Functions
 */

/**
 * Send JSON response
 */
function sendResponse($success, $message, $data = null, $statusCode = 200) {
    // Clear any previous output
    if (ob_get_level() > 0) {
        ob_clean();
    }
    
    // Set headers
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($statusCode);
    
    $response = [
        'success' => $success,
        'message' => $message,
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    if ($data !== null) {
        $syncContext = buildSyncContext($data);
        if ($syncContext['should_return_unchanged']) {
            $response['message'] = 'Data unchanged';
            $response['data'] = [
                'unchanged' => true,
                'sync_token' => $syncContext['token']
            ];
            header('X-Sync-Token: ' . $syncContext['token']);
            echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if ($syncContext['token'] !== null) {
            header('X-Sync-Token: ' . $syncContext['token']);
            if (is_array($data)) {
                $data['sync_token'] = $syncContext['token'];
                $data['unchanged'] = false;
            }
        }
        $response['data'] = $data;
    }
    
    // Encode JSON without pretty print for production
    $json = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    
    // Remove any BOM or whitespace
    $json = trim($json);
    
    if (function_exists('idempotencyRecord')) {
        idempotencyRecord($statusCode, $json);
    }

    echo $json;
    exit;
}

/**
 * Send success response
 */
function sendSuccess($message, $data = null, $statusCode = 200) {
    sendResponse(true, $message, $data, $statusCode);
}

/**
 * Send error response
 */
function sendError($message, $data = null, $statusCode = 400) {
    sendResponse(false, $message, $data, $statusCode);
}

/**
 * Send unauthorized response
 */
function sendUnauthorized($message = 'Unauthorized access') {
    sendError($message, null, 401);
}

/**
 * Send not found response
 */
function sendNotFound($message = 'Resource not found') {
    sendError($message, null, 404);
}

/**
 * Send validation error response
 */
function sendValidationError($errors) {
    sendError('Validation failed', ['errors' => $errors], 422);
}

/**
 * Build lightweight sync token and check if payload changed.
 * Client can send:
 * - ?known_sync_token=...
 * - header: X-Known-Sync-Token: ...
 */
function buildSyncContext($data) {
    $isGet = isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'GET';
    if (!$isGet || $data === null) {
        return ['token' => null, 'should_return_unchanged' => false];
    }

    $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($encoded)) {
        return ['token' => null, 'should_return_unchanged' => false];
    }

    $token = sha1($encoded);
    $knownToken = null;

    if (isset($_GET['known_sync_token'])) {
        $knownToken = trim((string)$_GET['known_sync_token']);
    }

    if (($knownToken === null || $knownToken === '') && function_exists('getallheaders')) {
        $headers = array_change_key_case(getallheaders(), CASE_LOWER);
        if (!empty($headers['x-known-sync-token'])) {
            $knownToken = trim((string)$headers['x-known-sync-token']);
        }
    }

    return [
        'token' => $token,
        'should_return_unchanged' => ($knownToken !== null && $knownToken !== '' && hash_equals($token, $knownToken))
    ];
}

/**
 * Pagination helper
 */
function getPaginationData($page, $limit, $total) {
    $totalPages = ceil($total / $limit);
    
    return [
        'current_page' => (int)$page,
        'per_page' => (int)$limit,
        'total' => (int)$total,
        'total_pages' => (int)$totalPages,
        'has_next' => $page < $totalPages,
        'has_prev' => $page > 1
    ];
}

?>

