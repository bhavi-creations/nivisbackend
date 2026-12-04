<?php

require_once __DIR__ . '/runtime-config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $sessionStarted = @session_start([
        'use_strict_mode' => true,
        'cookie_httponly' => true,
        'cookie_secure' => nivisAppEnvironment() === 'production'
            || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'cookie_samesite' => 'Lax',
    ]);

    if (!$sessionStarted) {
        error_log('NIVIS could not start a PHP session. Check the session save path.');
        http_response_code(503);
        exit('Admin sign-in is unavailable. Try again shortly.');
    }
}
