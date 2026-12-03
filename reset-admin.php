<?php

require __DIR__.'/common.php';

$cli = PHP_SAPI === 'cli';
$recoveryKey = $c['admin_recovery_key'] ?? '';
if (!$cli && ($recoveryKey === '' || !localAdminSetupEnabled($c))) {
    http_response_code(404);
    exit('Page not found');
}

function findRecoveryAdmin(PDO $db, string $id): array|false
{
    $query = $db->prepare('SELECT id, password_hash FROM admins WHERE id = ?');
    $query->execute([$id]);
    return $query->fetch();
}

function recoverySignature(array $admin, string $expires, string $key): string
{
    return hash_hmac('sha256', $admin['id'].':'.$expires.':'.$admin['password_hash'], $key);
}

$token = '';
$error = '';
try {
    if ($cli) {
        if ($recoveryKey === '' || empty($c['local_admin_setup']) || $argc !== 2 || !ctype_digit($argv[1])) {
            fwrite(STDERR, "Enable local admin setup and set an admin recovery key, then run php reset-admin.php admin-id.\n");
            exit(1);
        }
        $admin = findRecoveryAdmin(connectDatabase($c), $argv[1]);
        if (!$admin) {
            fwrite(STDERR, "Admin account not found.\n");
            exit(1);
        }
        $expires = (string)(time() + 3600);
        $signature = recoverySignature($admin, $expires, $recoveryKey);
        echo "http://localhost/nivis-admin/reset-admin.php#{$admin['id']}.$expires.$signature\n";
        exit;
    }

    header('Cache-Control: no-store');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkcsrf();
        $token = (string)filter_input(INPUT_POST, 'recovery_token');
        if (preg_match('/\A([1-9][0-9]{0,9})\.([0-9]{1,12})\.([a-f0-9]{64})\z/', $token, $parts)
            && (int)$parts[2] >= time()) {
            $db = connectDatabase($c);
            $admin = findRecoveryAdmin($db, $parts[1]);
            if ($admin && hash_equals(recoverySignature($admin, $parts[2], $recoveryKey), $parts[3])) {
                $password = (string)filter_input(INPUT_POST, 'password');
                $confirmation = (string)filter_input(INPUT_POST, 'confirmation');
                if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
                    $error = 'Use a password between 12 and 72 bytes.';
                } elseif ($password !== $confirmation) {
                    $error = 'The passwords do not match.';
                } else {
                    // Match the old hash so a concurrent request cannot use the same link twice.
                    $update = $db->prepare('UPDATE admins SET password_hash = ? WHERE id = ? AND BINARY password_hash = ?');
                    $update->execute([password_hash($password, PASSWORD_DEFAULT), $admin['id'], $admin['password_hash']]);
                    if ($update->rowCount() === 1) {
                        session_regenerate_id(true);
                        unset($_SESSION['csrf']);
                        $_SESSION['admin'] = $admin['id'];
                        header('Location: index.php', true, 303);
                        exit;
                    }
                }
            }
        }
        if ($error === '') {
            http_response_code(403);
            $error = 'This password reset link is invalid, expired, or already used.';
            $token = '';
        }
    }
} catch (PDOException $e) {
    error_log('NIVIS admin password reset failed (SQLSTATE '.$e->getCode().')');
    $error = 'Password reset could not access the database.';
    if ($cli) {
        fwrite(STDERR, $error.PHP_EOL);
        exit(1);
    }
    http_response_code(503);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset NIVIS Admin password</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <main class="container py-5" style="max-width:440px">
        <form method="post" action="reset-admin.php" class="card p-4">
            <h1 class="h3">Reset your admin password</h1>
            <?php if ($error !== ''): ?>
                <p class="text-danger" role="alert"><?=h($error)?></p>
            <?php endif; ?>
            <input type="hidden" name="csrf" value="<?=csrf()?>">
            <input type="hidden" id="recovery_token" name="recovery_token" value="<?=h($token)?>">
            <label for="password">New password</label>
            <input id="password" name="password" type="password" class="form-control mb-3" minlength="12" maxlength="72" autocomplete="new-password" required>
            <label for="confirmation">Confirm new password</label>
            <input id="confirmation" name="confirmation" type="password" class="form-control mb-3" minlength="12" maxlength="72" autocomplete="new-password" required>
            <button class="btn btn-dark">Reset password and sign in</button>
        </form>
    </main>
    <script>
        if (window.location.hash) {
            document.getElementById('recovery_token').value = window.location.hash.slice(1);
        }
    </script>
</body>
</html>
