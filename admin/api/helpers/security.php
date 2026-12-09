<?php
/**
 * Security helpers for the public API.
 *  - Payload size limit
 *  - Text sanitisation
 *  - Idempotency keys for write endpoints (MySQL-backed, file fallback)
 *  - Per-account login lockout (MySQL-backed, file fallback)
 *  - Stripe PaymentIntent verification + replay protection (MySQL-backed, file fallback)
 */

const SECURITY_MAX_JSON_BYTES = 1048576;       // 1 MB for JSON bodies
const SECURITY_MAX_UPLOAD_BYTES = 26214400;    // 25 MB for multipart uploads

/**
 * Return active mysqli connection if available and healthy, else null.
 */
function securityDb() {
    global $conn;
    if (isset($conn) && $conn instanceof mysqli && !$conn->connect_errno) {
        return $conn;
    }
    return null;
}

/**
 * Lazily ensure security state tables exist in MySQL (once per request).
 */
function securityEnsureTables($db) {
    static $ready = false;
    if ($ready) {
        return true;
    }
    $ok1 = @$db->query("
        CREATE TABLE IF NOT EXISTS api_idempotency_keys (
            key_hash CHAR(64) PRIMARY KEY,
            status VARCHAR(16) NOT NULL,
            status_code INT NULL,
            response_body MEDIUMTEXT NULL,
            started_at INT NOT NULL,
            INDEX idx_started_at (started_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $ok2 = @$db->query("
        CREATE TABLE IF NOT EXISTS api_payment_claims (
            intent_hash CHAR(64) PRIMARY KEY,
            claimed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $ok3 = @$db->query("
        CREATE TABLE IF NOT EXISTS api_account_locks (
            lock_hash CHAR(64) PRIMARY KEY,
            window_start INT NOT NULL,
            attempts INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $ready = (bool)($ok1 && $ok2 && $ok3);
    return $ready;
}

/**
 * Fallback directory for security state files (used when DB is unavailable, e.g. CLI tests).
 * Creates an .htaccess in admin/logs so these files are never served over HTTP.
 */
function securityStateDir($name) {
    $logsDir = __DIR__ . '/../../logs';
    $dir = $logsDir . '/' . $name;
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $guard = $logsDir . '/.htaccess';
    if (!is_file($guard)) {
        @file_put_contents($guard, "Require all denied\n");
    }
    return $dir;
}

/**
 * Reject oversized request bodies before PHP reads them.
 */
function securityEnforcePayloadLimit() {
    if (php_sapi_name() === 'cli') {
        return;
    }
    $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length <= 0) {
        return;
    }
    $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
    $isUpload = strpos($contentType, 'multipart/form-data') !== false;
    $max = $isUpload ? SECURITY_MAX_UPLOAD_BYTES : SECURITY_MAX_JSON_BYTES;

    if ($length > $max) {
        http_response_code(413);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'Request payload too large',
            'timestamp' => date('Y-m-d H:i:s'),
        ]);
        exit;
    }
}

/**
 * Clean free text from the client: strip tags, NUL and control characters, trim, cap length.
 * Returns null for non-scalar input (arrays/objects are never valid text).
 */
function securityCleanText($value, $maxLength = 500) {
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return null;
    }
    $text = (string)$value;
    $text = str_replace("\0", '', $text);
    $text = strip_tags($text);
    $text = preg_replace('/[\x01-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
    $text = trim($text);
    if (function_exists('mb_substr')) {
        if (mb_strlen($text, 'UTF-8') > $maxLength) {
            $text = mb_substr($text, 0, $maxLength, 'UTF-8');
        }
    } elseif (strlen($text) > $maxLength) {
        $text = substr($text, 0, $maxLength);
    }
    return $text;
}

/**
 * Read the idempotency key from the Idempotency-Key header or the request body.
 * Returns null when no valid key was sent.
 */
function idempotencyKeyFromRequest($data) {
    $raw = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? (is_array($data) ? ($data['idempotency_key'] ?? null) : null);
    if (!is_string($raw)) {
        return null;
    }
    $raw = trim($raw);
    if (!preg_match('/^[A-Za-z0-9_\-:.]{8,128}$/', $raw)) {
        return null;
    }
    return $raw;
}

/**
 * Start an idempotent write.
 * - Same key already succeeded  -> replay the stored response and exit.
 * - Same key still in progress  -> 409 and exit.
 * - New key (or previous attempt failed) -> lock the key and continue.
 */
function idempotencyBegin($scope, $key) {
    $hash = hash('sha256', $scope . '|' . $key);
    $now = time();

    $db = securityDb();
    if ($db && securityEnsureTables($db)) {
        $ins = $db->prepare("INSERT IGNORE INTO api_idempotency_keys (key_hash, status, started_at) VALUES (?, 'processing', ?)");
        if ($ins) {
            $ins->bind_param("si", $hash, $now);
            $ins->execute();
            $inserted = $ins->affected_rows === 1;
            $ins->close();
            if ($inserted) {
                $GLOBALS['__idempotency_db_hash'] = $hash;
                return;
            }
        }

        $sel = $db->prepare("SELECT status, status_code, response_body, started_at FROM api_idempotency_keys WHERE key_hash = ? LIMIT 1");
        $state = null;
        if ($sel) {
            $sel->bind_param("s", $hash);
            $sel->execute();
            $state = $sel->get_result()->fetch_assoc();
            $sel->close();
        }

        if (is_array($state) && ($state['status'] ?? '') === 'done') {
            http_response_code((int)$state['status_code']);
            header('Content-Type: application/json; charset=utf-8');
            header('Idempotent-Replayed: true');
            echo $state['response_body'];
            exit;
        }
        if (is_array($state) && ($state['status'] ?? '') === 'processing' && ($now - (int)$state['started_at']) < 120) {
            http_response_code(409);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'This request is already being processed.',
                'timestamp' => date('Y-m-d H:i:s'),
            ]);
            exit;
        }

        // Timed-out or failed previous attempt: take over the key.
        $upd = $db->prepare("REPLACE INTO api_idempotency_keys (key_hash, status, started_at) VALUES (?, 'processing', ?)");
        if ($upd) {
            $upd->bind_param("si", $hash, $now);
            $upd->execute();
            $upd->close();
        }
        $GLOBALS['__idempotency_db_hash'] = $hash;
        return;
    }

    // File fallback (CLI / no DB)
    $dir = securityStateDir('idempotency');
    $file = $dir . '/' . $hash . '.json';

    $handle = @fopen($file, 'x');
    if ($handle !== false) {
        fwrite($handle, json_encode(['status' => 'processing', 'started' => $now]));
        fclose($handle);
        $GLOBALS['__idempotency_file'] = $file;
        return;
    }

    $state = json_decode((string)@file_get_contents($file), true);
    if (is_array($state) && ($state['status'] ?? '') === 'done') {
        http_response_code((int)$state['code']);
        header('Content-Type: application/json; charset=utf-8');
        header('Idempotent-Replayed: true');
        echo $state['body'];
        exit;
    }
    if (is_array($state) && ($state['status'] ?? '') === 'processing' && ($now - (int)$state['started']) < 120) {
        http_response_code(409);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'This request is already being processed.',
            'timestamp' => date('Y-m-d H:i:s'),
        ]);
        exit;
    }

    file_put_contents($file, json_encode(['status' => 'processing', 'started' => $now]), LOCK_EX);
    $GLOBALS['__idempotency_file'] = $file;
}

/**
 * Register a file or DB claim that must be released if the current request fails.
 */
function securityRegisterFailureCleanup($path) {
    $GLOBALS['__failure_cleanup'][] = $path;
}

function securityRegisterPaymentClaimCleanup($intentHash) {
    $GLOBALS['__payment_claim_cleanup'][] = $intentHash;
}

/**
 * Called by sendResponse() with the final status and JSON body.
 * 2xx: store the response for idempotent replay.
 * Anything else: release the idempotency lock and any payment claims.
 */
function idempotencyRecord($statusCode, $body) {
    $dbHash = $GLOBALS['__idempotency_db_hash'] ?? null;
    if ($dbHash !== null) {
        $db = securityDb();
        if ($db) {
            if ($statusCode >= 200 && $statusCode < 300) {
                $stmt = $db->prepare("UPDATE api_idempotency_keys SET status = 'done', status_code = ?, response_body = ? WHERE key_hash = ?");
                if ($stmt) {
                    $stmt->bind_param("iss", $statusCode, $body, $dbHash);
                    $stmt->execute();
                    $stmt->close();
                }
            } else {
                $stmt = $db->prepare("DELETE FROM api_idempotency_keys WHERE key_hash = ?");
                if ($stmt) {
                    $stmt->bind_param("s", $dbHash);
                    $stmt->execute();
                    $stmt->close();
                }
            }
        }
        unset($GLOBALS['__idempotency_db_hash']);
    }

    $file = $GLOBALS['__idempotency_file'] ?? null;
    if ($file !== null) {
        if ($statusCode >= 200 && $statusCode < 300) {
            file_put_contents($file, json_encode(['status' => 'done', 'code' => $statusCode, 'body' => $body]), LOCK_EX);
        } else {
            @unlink($file);
        }
        unset($GLOBALS['__idempotency_file']);
    }

    if ($statusCode < 200 || $statusCode >= 300) {
        foreach (($GLOBALS['__failure_cleanup'] ?? []) as $path) {
            @unlink($path);
        }
        $db = securityDb();
        if ($db) {
            foreach (($GLOBALS['__payment_claim_cleanup'] ?? []) as $intentHash) {
                $stmt = $db->prepare("DELETE FROM api_payment_claims WHERE intent_hash = ?");
                if ($stmt) {
                    $stmt->bind_param("s", $intentHash);
                    $stmt->execute();
                    $stmt->close();
                }
            }
        }
    }
    $GLOBALS['__failure_cleanup'] = [];
    $GLOBALS['__payment_claim_cleanup'] = [];
}

/**
 * Verify a Stripe PaymentIntent before trusting it for an order or a payment status.
 * Throws Exception with a client-safe message on failure.
 */
function securityVerifyPaymentIntent($paymentIntentId, $userId, $expectedAmountCents) {
    if (!is_string($paymentIntentId) || !preg_match('/^pi_[A-Za-z0-9_]+$/', $paymentIntentId)) {
        throw new Exception('A valid payment reference is required');
    }

    require_once __DIR__ . '/../../vendor/autoload.php';
    require_once __DIR__ . '/../../config/stripe_config.php';
    \Stripe\Stripe::setApiKey(getStripeSecretKey());

    try {
        $pi = \Stripe\PaymentIntent::retrieve($paymentIntentId);
    } catch (\Exception $e) {
        error_log('Stripe PaymentIntent lookup failed: ' . $e->getMessage());
        throw new Exception('Could not verify payment with Stripe');
    }

    if ($pi->status !== 'succeeded') {
        throw new Exception('Payment is not completed');
    }
    if ((int)$pi->amount_received !== (int)$expectedAmountCents) {
        throw new Exception('Payment amount does not match the order total');
    }
    if (strtolower((string)$pi->currency) !== strtolower(STRIPE_CURRENCY)) {
        throw new Exception('Payment currency mismatch');
    }
    if ((string)($pi->metadata['user_id'] ?? '') !== (string)$userId) {
        throw new Exception('Payment does not belong to this user');
    }
    return $pi;
}

/**
 * Claim a PaymentIntent so it can only ever be used for one order.
 * Throws if it was already claimed.
 */
function securityClaimPaymentIntent($paymentIntentId) {
    $hash = hash('sha256', $paymentIntentId);

    $db = securityDb();
    if ($db && securityEnsureTables($db)) {
        $stmt = $db->prepare("INSERT IGNORE INTO api_payment_claims (intent_hash) VALUES (?)");
        if ($stmt) {
            $stmt->bind_param("s", $hash);
            $stmt->execute();
            $claimed = $stmt->affected_rows === 1;
            $stmt->close();
            if (!$claimed) {
                throw new Exception('This payment has already been used for an order');
            }
            securityRegisterPaymentClaimCleanup($hash);
            return;
        }
    }

    $dir = securityStateDir('payment_intents');
    $file = $dir . '/' . $hash . '.json';

    $handle = @fopen($file, 'x');
    if ($handle === false) {
        throw new Exception('This payment has already been used for an order');
    }
    fwrite($handle, json_encode(['claimed_at' => date('c')]));
    fclose($handle);
    securityRegisterFailureCleanup($file);
}

/* ---------- Per-account lockout (brute-force protection) ---------- */

function accountLockFile($key) {
    return securityStateDir('account_lock') . '/' . hash('sha256', strtolower($key)) . '.json';
}

function accountLockRead($key, $windowSeconds) {
    $hash = hash('sha256', strtolower($key));
    $now = time();

    $db = securityDb();
    if ($db && securityEnsureTables($db)) {
        $stmt = $db->prepare("SELECT window_start, attempts FROM api_account_locks WHERE lock_hash = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $hash);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row && ($now - (int)$row['window_start']) < $windowSeconds) {
                return ['start' => (int)$row['window_start'], 'count' => (int)$row['attempts']];
            }
            return ['start' => $now, 'count' => 0];
        }
    }

    $file = accountLockFile($key);
    $state = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    if (!is_array($state) || ($now - (int)$state['start']) >= $windowSeconds) {
        return ['start' => $now, 'count' => 0];
    }
    return $state;
}

function accountLockIsActive($key, $maxAttempts, $windowSeconds) {
    $state = accountLockRead($key, $windowSeconds);
    return (int)$state['count'] >= $maxAttempts;
}

function accountLockRecordFailure($key, $windowSeconds) {
    $state = accountLockRead($key, $windowSeconds);
    $state['count'] = (int)$state['count'] + 1;

    $db = securityDb();
    if ($db && securityEnsureTables($db)) {
        $hash = hash('sha256', strtolower($key));
        $stmt = $db->prepare("REPLACE INTO api_account_locks (lock_hash, window_start, attempts) VALUES (?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("sii", $hash, $state['start'], $state['count']);
            $stmt->execute();
            $stmt->close();
            return;
        }
    }

    file_put_contents(accountLockFile($key), json_encode($state), LOCK_EX);
}

function accountLockClear($key) {
    $db = securityDb();
    if ($db && securityEnsureTables($db)) {
        $hash = hash('sha256', strtolower($key));
        $stmt = $db->prepare("DELETE FROM api_account_locks WHERE lock_hash = ?");
        if ($stmt) {
            $stmt->bind_param("s", $hash);
            $stmt->execute();
            $stmt->close();
        }
    }
    @unlink(accountLockFile($key));
}
