<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= adminAccountEscape($pageTitle) ?> | NIVIS Labs</title>
    <link rel="stylesheet" href="assets/admin.css?v=<?= (int) filemtime(__DIR__ . '/../assets/admin.css') ?>">
</head>
<body class="admin-account-page">
    <main class="admin-account-panel">
        <a class="new-admin-sidebar-brand" href="login.php">
            <span class="admin-brand-mark" aria-hidden="true">N</span>
            <strong>NIVIS</strong>
        </a>
        <h1><?= adminAccountEscape($pageTitle) ?></h1>
        <form method="post" action="<?= adminAccountEscape($formAction) ?>" class="admin-account-form">
            <?php if (!empty($created)): ?>
                <p class="admin-account-message" role="status">Admin account saved. Sign in with your email and password.</p>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <p class="admin-account-message" role="alert"><?= adminAccountEscape($error) ?></p>
            <?php endif; ?>
            <input type="hidden" name="csrf_token" value="<?= adminAccountEscape($_SESSION['admin_account_csrf']) ?>">
            <?php if (!empty($recoveringAccount)): ?>
                <div class="admin-account-field">
                    <label for="recovery_code">One-time recovery code</label>
                    <input type="text" id="recovery_code" name="recovery_code" maxlength="48"
                           autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="recoveryHelp" required>
                    <p id="recoveryHelp">Run <code>php setup.php --recovery-code</code> in the server terminal and paste the code here.</p>
                </div>
            <?php endif; ?>
            <div class="admin-account-field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" maxlength="190"
                       autocomplete="username" value="<?= adminAccountEscape($email) ?>" required>
            </div>
            <div class="admin-account-field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" maxlength="72"
                       autocomplete="<?= $creatingAccount ? 'new-password' : 'current-password' ?>"
                       <?= $creatingAccount ? 'minlength="12" aria-describedby="passwordHelp"' : '' ?> required>
                <?php if ($creatingAccount): ?>
                    <p id="passwordHelp">Use at least 12 characters.</p>
                <?php endif; ?>
            </div>
            <button class="admin-primary-button" type="submit"><?= adminAccountEscape($buttonLabel) ?></button>
        </form>
        <div class="admin-account-help">
            <?php if ($creatingAccount): ?>
                <a href="login.php">Back to sign in</a>
            <?php elseif (!empty($showSetup)): ?>
                <a href="setup.php">Create your admin account</a>
            <?php else: ?>
                <a href="recover-admin.php">Forgot your email or password?</a>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
