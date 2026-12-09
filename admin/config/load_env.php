<?php
/**
 * Lightweight .env loader (no composer dependency).
 * Looks for admin/.env then admin/config/.env
 */
function loadEnvFile($path) {
    if (!is_file($path) || !is_readable($path)) {
        return false;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return false;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (strpos($line, '=') === false) {
            continue;
        }
        list($name, $value) = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        if ($value !== '' && (($value[0] === '"' && substr($value, -1) === '"') || ($value[0] === "'" && substr($value, -1) === "'"))) {
            $value = substr($value, 1, -1);
        }
        if ($name === '') {
            continue;
        }
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
        putenv($name . '=' . $value);
    }
    return true;
}

if (!defined('ENV_LOADED')) {
    $loaded = loadEnvFile(dirname(__DIR__) . '/.env');
    if (!$loaded) {
        loadEnvFile(__DIR__ . '/.env');
    }
    define('ENV_LOADED', true);
}
