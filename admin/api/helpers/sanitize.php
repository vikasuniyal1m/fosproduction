<?php
/**
 * Input sanitization helpers
 */
if (!function_exists('sanitizeInput')) {
    function sanitizeInput($value) {
        if (is_array($value)) {
            return array_map('sanitizeInput', $value);
        }
        if ($value === null) {
            return '';
        }
        $value = trim((string)$value);
        // Strip null bytes / control chars except newline/tab for text fields
        $value = str_replace("\0", '', $value);
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('sanitizeEmail')) {
    function sanitizeEmail($email) {
        return filter_var(trim((string)$email), FILTER_SANITIZE_EMAIL);
    }
}
