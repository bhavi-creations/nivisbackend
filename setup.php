<?php

require_once __DIR__ . '/includes/admin-account.php';

$cli = PHP_SAPI === 'cli';
if (!$cli && !localAdminSetupAvailable()) {
    http_response_code(404);
    exit('Page not found.');
}

if ($cli && $argc !== 2) {
    fwrite(STDERR, "Usage: php setup.php --check | php setup.php email@example.com (password via standard input)\n");
    exit(1);
}

if (!$cli) {
    require_once __DIR__ . '/includes/admin-session.php';
    $_SESSION['admin_account_csrf'] ??= bin2hex(random_bytes(32));
}

if ($cli && $argv[1] === '--check') {
    $configPath = nivisPrivateDatabaseFile() ?? (__DIR__ . '/config.production.php');
    $configStatus = !is_file($configPath) ? 'missing' : (is_readable($configPath) ? 'readable' : 'unreadable');
    echo "Private config file: $configPath ($configStatus)." . PHP_EOL;
    foreach (['NIVIS_DB_USER', 'NIVIS_DB_PASSWORD'] as $key) {
        $value = getenv($key);
        $status = $value === false ? 'unset' : ($value === '' ? 'empty' : 'set');
        echo "$key: $status." . PHP_EOL;
    }
    unset($value);
}

require_once __DIR__ . '/includes/db.php';

if ($cli && $argv[1] === '--check') {
    require_once __DIR__ . '/includes/db-check.php';
    exit(nivisCheckDatabase($pdo, $dbEnvironment));
}

$email = '';
$error = '';

try {
    if (!$cli && adminAccountExists($pdo)) {
        header('Location: login.php');
        exit;
    }

    if ($cli || $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$cli) {
            checkAdminAccountToken();
        }

        $email = trim($cli ? $argv[1] : adminAccountPost('email'));
        $password = $cli ? rtrim((string) fgets(STDIN), "\r\n") : adminAccountPost('password');

        if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } elseif (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            $error = 'Use a password between 12 and 72 bytes.';
        } else {
            $sql = $cli
                ? 'INSERT INTO admins (email, password_hash) VALUES (?, ?)'
                : 'INSERT INTO admins (id, email, password_hash)
                   SELECT 1, ?, ? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM admins)';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);

            if ($cli) {
                echo "Admin account created.\n";
                exit;
            }

            $_SESSION['admin_account_created'] = $stmt->rowCount() === 1;
            header('Location: login.php', true, 303);
            exit;
        }
    }
} catch (PDOException $e) {
    if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
        if (!$cli) {
            header('Location: login.php', true, 303);
            exit;
        }
        $error = 'An admin account with that email already exists.';
    } else {
        error_log('NIVIS admin setup failed (' . $e->getCode() . ').');
        http_response_code(503);
        $error = 'Admin setup is unavailable. Check that the NIVIS database schema was imported.';
    }
}

if ($cli) {
    fwrite(STDERR, $error . PHP_EOL);
    exit(1);
}

$pageTitle = 'Create your admin account';
$buttonLabel = 'Create account';
$formAction = 'setup.php';
require __DIR__ . '/includes/admin-account-form.php';
