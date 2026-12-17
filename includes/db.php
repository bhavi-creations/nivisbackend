<?php

require_once __DIR__ . '/runtime-config.php';

function nivisDatabaseUnavailable(string $code, string $message): never
{
    error_log('NIVIS database error [' . $code . ']');
    $notice = 'NIVIS database error [' . $code . ']. ' . $message;
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $notice . PHP_EOL);
    } else {
        http_response_code(503);
        header('Cache-Control: no-store');
        if (defined('NIVIS_DATABASE_ERROR_JSON') && NIVIS_DATABASE_ERROR_JSON) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Catalog database unavailable.', 'code' => $code]);
        } else {
            header('Content-Type: text/plain; charset=utf-8');
            echo $notice;
        }
    }
    exit(1);
}

function nivisDatabaseSetting(
    string $environmentKey,
    array $config,
    string $key,
    string|int $default,
    bool $fallbackOnEmpty = false
): mixed {
    $environmentValue = getenv($environmentKey);
    return $environmentValue === false || ($fallbackOnEmpty && $environmentValue === '')
        ? ($config[$key] ?? $default)
        : $environmentValue;
}

$dbEnvironment = nivisAppEnvironment();
if (!in_array($dbEnvironment, ['local', 'production'], true)) {
    nivisDatabaseUnavailable('NIVIS-DB-CONFIG', 'Use local or production for NIVIS_APP_ENV.');
}
$dbIsProduction = $dbEnvironment === 'production';

$dbPrivateFile = nivisPrivateDatabaseFile();
$dbConfigPath = nivisDatabaseConfigPath($dbEnvironment);
$dbHasConfigFile = is_file($dbConfigPath);
if ($dbPrivateFile !== null && !$dbHasConfigFile) {
    nivisDatabaseUnavailable('NIVIS-DB-CONFIG', 'Check the configured private database file.');
}
if ($dbHasConfigFile && !is_readable($dbConfigPath)) {
    nivisDatabaseUnavailable('NIVIS-DB-CONFIG', 'Give PHP read access to the private database file.');
}

$dbConfig = [];
if ($dbHasConfigFile) {
    try {
        $dbConfig = require $dbConfigPath;
    } catch (Throwable) {
        nivisDatabaseUnavailable('NIVIS-DB-CONFIG', 'Check the PHP syntax and permissions of the private database file.');
    }
    if (!is_array($dbConfig)) {
        nivisDatabaseUnavailable('NIVIS-DB-CONFIG', 'The private database file must return an array.');
    }
}

$dbHost = nivisDatabaseSetting('NIVIS_DB_HOST', $dbConfig, 'host', $dbIsProduction ? 'localhost' : '127.0.0.1');
$dbPort = nivisDatabaseSetting('NIVIS_DB_PORT', $dbConfig, 'port', 3306);
$dbName = nivisDatabaseSetting('NIVIS_DB_NAME', $dbConfig, 'dbname', $dbIsProduction ? 'nivissoftware' : 'nivislabs_prodcuts');
$dbUser = nivisDatabaseSetting('NIVIS_DB_USER', $dbConfig, 'user', $dbIsProduction ? 'bhavicreations' : 'root', $dbIsProduction);
$dbPassword = nivisDatabaseSetting('NIVIS_DB_PASSWORD', $dbConfig, 'password', '', $dbIsProduction);
$dbLegacyDsn = $dbConfig['dsn'] ?? null;
$dbHasHostSettings = isset($dbConfig['host']) || isset($dbConfig['port']) || isset($dbConfig['dbname'])
    || getenv('NIVIS_DB_HOST') !== false || getenv('NIVIS_DB_PORT') !== false || getenv('NIVIS_DB_NAME') !== false;

if (!is_string($dbUser) || $dbUser === '') {
    nivisDatabaseUnavailable('NIVIS-DB-CONFIG', 'Set the database username in config.production.php or NIVIS_DB_USER.');
}
if (!is_string($dbPassword) || ($dbIsProduction && $dbPassword === '')) {
    nivisDatabaseUnavailable('NIVIS-DB-CONFIG', 'Set the database password in config.production.php or NIVIS_DB_PASSWORD.');
}

if ($dbLegacyDsn !== null && !$dbHasHostSettings) {
    if (!is_string($dbLegacyDsn) || !str_starts_with($dbLegacyDsn, 'mysql:')) {
        nivisDatabaseUnavailable('NIVIS-DB-CONFIG', 'Use a valid PDO MySQL DSN.');
    }
    $dbTargets = ['configured MySQL DSN' => $dbLegacyDsn];
} else {
    if (!is_string($dbHost) || $dbHost === '' || preg_match('/[;\x00-\x20]/', $dbHost)
        || !is_string($dbName) || $dbName === '' || preg_match('/[;\x00-\x1f]/', $dbName)
        || filter_var($dbPort, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) === false) {
        nivisDatabaseUnavailable('NIVIS-DB-CONFIG', 'Check the database host, port and name.');
    }
    $dbTargets = ["$dbHost:$dbPort" => "mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4"];
    if (strcasecmp($dbHost, 'localhost') === 0) {
        // PDO may use a Unix socket for localhost. Try TCP if that connection cannot be opened.
        $dbTargets["127.0.0.1:$dbPort"] = "mysql:host=127.0.0.1;port=$dbPort;dbname=$dbName;charset=utf8mb4";
    }
}

if (!class_exists(PDO::class) || !in_array('mysql', PDO::getAvailableDrivers(), true)) {
    nivisDatabaseUnavailable('NIVIS-DB-DRIVER', 'Enable the PHP PDO MySQL extension on hosting.');
}

$dbLastTarget = array_key_last($dbTargets);
foreach ($dbTargets as $dbTarget => $dbDsn) {
    try {
        $pdo = new PDO(
            $dbDsn,
            $dbUser,
            $dbPassword,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        break;
    } catch (PDOException $e) {
        $dbError = (int) ($e->errorInfo[1] ?? $e->getCode());
        if ($dbTarget !== $dbLastTarget && in_array($dbError, [2002, 2003], true)) {
            continue;
        }
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "MySQL target: $dbTarget (driver error $dbError)." . PHP_EOL);
        }
        if (in_array($dbError, [1044, 1045, 1698], true)) {
            nivisDatabaseUnavailable('NIVIS-DB-ACCESS', 'Check the MySQL username, password and database grants.');
        }
        if ($dbError === 1049) {
            nivisDatabaseUnavailable('NIVIS-DB-NAME', 'Check the configured database name.');
        }
        nivisDatabaseUnavailable(
            'NIVIS-DB-CONNECTION',
            $dbIsProduction ? 'Check the MySQL service, configured host and port on hosting.'
                : 'Start MySQL in XAMPP and check the configured port.'
        );
    }
}
unset($dbConfig, $dbPassword, $dbLegacyDsn, $dbTargets, $dbDsn);
