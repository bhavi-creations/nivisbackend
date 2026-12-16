<?php

require_once __DIR__ . '/runtime-config.php';

function localAdminSetupAvailable(): bool
{
    return nivisAppEnvironment() === 'local'
        && getenv('NIVIS_LOCAL_ADMIN_SETUP') !== '0'
        && nivisIsLocalRequest();
}

function adminAccountExists(PDO $pdo): bool
{
    return (bool) $pdo->query('SELECT 1 FROM admins LIMIT 1')->fetchColumn();
}

function adminAccountCredentialsError(string $email, string $password): string
{
    if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Enter a valid email address.';
    }
    return adminAccountNewPasswordError($password);
}

function adminAccountPasswordInputIsValid(string $password): bool
{
    return $password !== '' && strlen($password) <= 72 && !str_contains($password, "\0");
}

function adminAccountNewPasswordError(string $password): string
{
    if (strlen($password) < 12 || !adminAccountPasswordInputIsValid($password)) {
        return 'Use a password between 12 and 72 bytes.';
    }
    return '';
}

function adminAccountCreate(PDO $pdo, string $email, string $password, bool $firstAccountOnly = false): bool
{
    $sql = $firstAccountOnly
        ? 'INSERT INTO admins (id, email, password_hash)
           SELECT 1, ?, ? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM admins)'
        : 'INSERT INTO admins (email, password_hash) VALUES (?, ?)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
    return $stmt->rowCount() === 1;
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
