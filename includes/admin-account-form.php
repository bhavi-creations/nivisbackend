<?php
$creatingAccount = $formAction === 'setup.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= adminAccountEscape($pageTitle) ?> | NIVIS Labs</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
    <main class="container py-5" style="max-width: 460px">
        <form method="post" action="<?= adminAccountEscape($formAction) ?>" class="card p-4 shadow-sm">
            <p class="fw-semibold text-secondary mb-2">NIVIS Labs</p>
            <h1 class="h3 mb-4"><?= adminAccountEscape($pageTitle) ?></h1>
            <?php if (!empty($created)): ?>
                <p class="alert alert-success" role="status">Admin account saved. Sign in with your email and password.</p>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <p class="alert alert-danger" role="alert"><?= adminAccountEscape($error) ?></p>
            <?php endif; ?>
            <input type="hidden" name="csrf_token" value="<?= adminAccountEscape($_SESSION['admin_account_csrf']) ?>">
            <label for="email" class="form-label">Email</label>
            <input type="email" id="email" name="email" class="form-control mb-3" maxlength="190"
                   autocomplete="username" value="<?= adminAccountEscape($email) ?>" required>
            <label for="password" class="form-label">Password</label>
            <input type="password" id="password" name="password" class="form-control mb-3" maxlength="72"
                   autocomplete="<?= $creatingAccount ? 'new-password' : 'current-password' ?>"
                   <?= $creatingAccount ? 'minlength="12" aria-describedby="passwordHelp"' : '' ?> required>
            <?php if ($creatingAccount): ?>
                <p id="passwordHelp" class="form-text mt-0">Use at least 12 characters.</p>
            <?php endif; ?>
            <button class="btn btn-dark" type="submit"><?= adminAccountEscape($buttonLabel) ?></button>
            <?php if ($creatingAccount): ?>
                <a href="login.php" class="mt-3">Back to sign in</a>
            <?php elseif (!empty($showSetup)): ?>
                <a href="setup.php" class="mt-3">Create your admin account</a>
            <?php endif; ?>
        </form>
    </main>
</body>
</html>
