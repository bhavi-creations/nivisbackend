<?php

require_once __DIR__ . '/includes/admin-session.php';
require_once __DIR__ . '/includes/admin-recovery.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

$_SESSION['admin_account_csrf'] ??= bin2hex(random_bytes(32));
$email = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkAdminAccountToken();
    $email = trim(adminAccountPost('email'));
    $password = adminAccountPost('password');
    $code = trim(adminAccountPost('recovery_code'));
    $error = adminAccountCredentialsError($email, $password);

    if ($error === '') {
        require_once __DIR__ . '/includes/db.php';
        try {
            if (adminRecoveryCreateAccount($pdo, $code, $email, $password)) {
                unset($_SESSION['admin_account_csrf']);
                $_SESSION['admin_account_created'] = true;
                header('Location: login.php', true, 303);
                exit;
            }
            $error = 'The recovery code is invalid or has expired.';
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                $error = 'That email already belongs to an admin. Use a different email.';
            } else {
                error_log('NIVIS admin recovery failed (' . $e->getCode() . ').');
                http_response_code(503);
                $error = 'Admin recovery is unavailable. Check the recovery table and try again.';
            }
        }
    }
}

$pageTitle = 'Create a new admin account';
$buttonLabel = 'Create account';
$formAction = 'recover-admin.php';
$creatingAccount = true;
$recoveringAccount = true;
require __DIR__ . '/includes/admin-account-form.php';
