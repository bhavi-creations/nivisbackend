<?php

$c = require __DIR__.'/config.php';

if (PHP_SAPI !== 'cli') {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function connectDatabase(array $config): PDO
{
    return new PDO($config['dsn'], $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

function databaseFailure(PDOException $error): array
{
    return match ((int) ($error->errorInfo[1] ?? 0)) {
        1044, 1045, 1142 => ['NIVIS-DB-ACCESS', 'Check the MySQL username, password and database permissions.'],
        1049 => ['NIVIS-DB-NAME', 'The configured database does not exist. Check the database name.'],
        1054 => ['NIVIS-DB-SCHEMA', 'An existing table uses a different schema. Check it against schema.sql before migrating.'],
        1146 => ['NIVIS-DB-SCHEMA', 'Required tables are missing. Import schema.sql into the configured database.'],
        2002, 2003, 2005, 2006, 2013 => ['NIVIS-DB-CONNECTION', 'Could not reach MySQL. Check the database host, socket or port.'],
        default => ['NIVIS-DB-UNAVAILABLE', 'Check the PDO MySQL driver, database configuration and server log.'],
    };
}

function localAdminSetupEnabled(array $config): bool
{
    return !empty($config['local_admin_setup'])
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?\z/i', $_SERVER['HTTP_HOST'] ?? '') === 1;
}
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function csrf(){return $_SESSION['csrf']??=bin2hex(random_bytes(32));}
function checkcsrf(){
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf(), $token)) {
        http_response_code(403);
        exit('Invalid CSRF');
    }
}
function money($p){return '₹'.number_format($p/100,2);}
