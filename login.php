<?php

require_once __DIR__ . '/includes/admin-session.php';
require_once __DIR__ . '/includes/admin-account.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

require_once __DIR__ . '/includes/db.php';

$email = '';
$error = '';
$created = !empty($_SESSION['admin_account_created']);
unset($_SESSION['admin_account_created']);
$_SESSION['admin_account_csrf'] ??= bin2hex(random_bytes(32));

try {
    $showSetup = localAdminSetupAvailable() && !adminAccountExists($pdo);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkAdminAccountToken();
        $email = trim(adminAccountPost('email'));
        $password = adminAccountPost('password');
        $error = 'Email or password is incorrect.';

        if (strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL)
            && $password !== '' && strlen($password) <= 72 && !str_contains($password, "\0")) {
            $stmt = $pdo->prepare('SELECT id, email, password_hash FROM admins WHERE email = ?');
            $stmt->execute([$email]);
            $admin = $stmt->fetch();

            if ($admin && password_verify($password, $admin['password_hash'])) {
                if (!session_regenerate_id(true)) {
                    http_response_code(503);
                    exit('Could not start the admin session. Try again.');
                }

                $_SESSION = [
                    'admin_id' => $admin['id'],
                    'admin_email' => $admin['email'],
                ];
                header('Location: dashboard.php', true, 303);
                exit;
            }
        }
    }
} catch (PDOException $e) {
    error_log('NIVIS admin login failed (' . $e->getCode() . ').');
    http_response_code(503);
    $showSetup = false;
    $error = 'Admin login is unavailable. Check that the NIVIS database schema was imported.';
}

$pageTitle = 'Admin sign in';
$buttonLabel = 'Sign in';
$formAction = 'login.php';
$creatingAccount = false;
require __DIR__ . '/includes/admin-account-form.php';
