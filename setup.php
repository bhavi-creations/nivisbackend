<?php

require_once __DIR__ . '/includes/admin-account.php';

$cli = PHP_SAPI === 'cli';
if (!$cli && !localAdminSetupAvailable()) {
    http_response_code(404);
    exit('Page not found.');
}

if ($cli && $argc !== 2) {
    fwrite(STDERR, "Usage: php setup.php --check | php setup.php --recovery-code | php setup.php email@example.com (password via standard input)\n");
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

if ($cli && $argv[1] === '--recovery-code') {
    require_once __DIR__ . '/includes/admin-recovery.php';
    try {
        $code = adminRecoveryIssueCode($pdo);
        echo "One-time admin recovery code (expires in 15 minutes):\n$code\n";
        exit;
    } catch (PDOException $e) {
        error_log('NIVIS recovery code creation failed (' . $e->getCode() . ').');
        fwrite(STDERR, "Could not create a recovery code. Import includes/admin-recovery.sql into the selected database and check the database user's grants.\n");
        exit(1);
    }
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

        $error = adminAccountCredentialsError($email, $password);
        if ($error === '') {
            $created = adminAccountCreate($pdo, $email, $password, !$cli);
            if ($cli) {
                echo "Admin account created.\n";
                exit;
            }

            $_SESSION['admin_account_created'] = $created;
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
$creatingAccount = true;
require __DIR__ . '/includes/admin-account-form.php';
