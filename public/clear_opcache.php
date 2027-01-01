<?php
$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
if (PHP_SAPI !== 'cli' && !in_array($remoteAddr, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    echo "Forbidden.";
    exit;
}
if (function_exists('opcache_reset')) {
    opcache_reset();
    echo "OpCache cleared.";
} else {
    echo "OpCache not enabled.";
}
