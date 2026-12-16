<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/admin-account.php';
require_once __DIR__ . '/includes/db.php';

$_SESSION['admin_account_csrf'] ??= bin2hex(random_bytes(32));
$changed = !empty($_SESSION['admin_password_changed']);
unset($_SESSION['admin_password_changed']);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkAdminAccountToken();
    $currentPassword = adminAccountPost('current_password');
    $newPassword = adminAccountPost('new_password');
    $confirmation = adminAccountPost('confirm_password');

    $error = adminAccountNewPasswordError($newPassword);
    if ($error === '' && $newPassword !== $confirmation) {
        $error = 'The new passwords do not match.';
    }

    if ($error === '') {
        try {
            $adminId = $_SESSION['admin_id'];
            $lookup = $pdo->prepare('SELECT password_hash FROM admins WHERE id = ?');
            $lookup->execute([$adminId]);
            $currentHash = $lookup->fetchColumn();

            if (!is_string($currentHash) || !adminAccountPasswordInputIsValid($currentPassword)
                || !password_verify($currentPassword, $currentHash)) {
                $error = 'Your current password is incorrect.';
            } elseif (hash_equals($currentPassword, $newPassword)) {
                $error = 'Choose a different password.';
            } elseif (!session_regenerate_id(true)) {
                http_response_code(503);
                $error = 'Could not refresh your session. Try again.';
            } else {
                $update = $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ? AND CAST(password_hash AS BINARY) = ?');
                $update->execute([password_hash($newPassword, PASSWORD_DEFAULT), $adminId, $currentHash]);
                if ($update->rowCount() === 1) {
                    unset($_SESSION['admin_account_csrf']);
                    $_SESSION['admin_password_changed'] = true;
                    header('Location: change-password.php', true, 303);
                    exit;
                }
                $error = 'Your password has changed since this request. Use your current password and try again.';
            }
        } catch (PDOException $e) {
            error_log('NIVIS admin password change failed (' . $e->getCode() . ').');
            http_response_code(503);
            $error = 'Could not save your password. Try again.';
        }
    }
}

require __DIR__ . '/header.php';
?>
<section aria-labelledby="changePasswordTitle">
    <div class="container-fluid">
        <div class="admin-account-panel">
            <h1 id="changePasswordTitle" class="mt-0">Change password</h1>
            <form method="post" action="change-password.php" class="admin-account-form">
                <?php if ($changed): ?>
                    <p class="admin-account-message" role="status">Password updated.</p>
                <?php endif; ?>
                <?php if ($error !== ''): ?>
                    <p class="admin-account-message" role="alert"><?= adminAccountEscape($error) ?></p>
                <?php endif; ?>
                <input type="hidden" name="csrf_token" value="<?= adminAccountEscape($_SESSION['admin_account_csrf']) ?>">
                <div class="admin-account-field">
                    <label for="currentPassword">Current password</label>
                    <input type="password" id="currentPassword" name="current_password" autocomplete="current-password" maxlength="72" required>
                </div>
                <div class="admin-account-field">
                    <label for="newPassword">New password</label>
                    <input type="password" id="newPassword" name="new_password" autocomplete="new-password" minlength="12" maxlength="72" aria-describedby="newPasswordHelp" required>
                    <p id="newPasswordHelp">Use at least 12 characters.</p>
                </div>
                <div class="admin-account-field">
                    <label for="confirmPassword">Confirm new password</label>
                    <input type="password" id="confirmPassword" name="confirm_password" autocomplete="new-password" minlength="12" maxlength="72" required>
                </div>
                <button type="submit" class="admin-primary-button">Update password</button>
            </form>
        </div>
    </div>
</section>
<?php require __DIR__ . '/footer.php'; ?>
