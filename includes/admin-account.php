<?php

function localAdminSetupAvailable(): bool
{
    return getenv('NIVIS_LOCAL_ADMIN_SETUP') !== '0'
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?$/iD', $_SERVER['HTTP_HOST'] ?? '') === 1;
}

function adminAccountExists(PDO $pdo): bool
{
    return (bool) $pdo->query('SELECT 1 FROM admins LIMIT 1')->fetchColumn();
}

function adminAccountEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function adminAccountPost(string $field): string
{
    $value = $_POST[$field] ?? '';
    return is_string($value) ? $value : '';
}

function checkAdminAccountToken(): void
{
    if (empty($_SESSION['admin_account_csrf'])
        || !hash_equals($_SESSION['admin_account_csrf'], adminAccountPost('csrf_token'))) {
        http_response_code(403);
        exit('Invalid security token. Reload the page and try again.');
    }
}
