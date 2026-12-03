<?php

require __DIR__.'/common.php';

$cli = PHP_SAPI === 'cli';
if (!$cli && !localAdminSetupEnabled($c)) {
    http_response_code(404);
    exit('Page not found');
}

if ($cli && $argc !== 2) {
    fwrite(STDERR, "Usage: php setup.php --check | php setup.php email (password via stdin)\n");
    exit(1);
}

if ($cli && $argv[1] === '--check') {
    try {
        $db = connectDatabase($c);
        $adminExists = (bool) $db->query('SELECT id, email, password_hash FROM admins LIMIT 1')->fetch();
        $db->query('SELECT id, price_paise, stock, active FROM products LIMIT 0');
    } catch (PDOException $e) {
        $code = (int) ($e->errorInfo[1] ?? 0);
        $message = match ($code) {
            1044, 1045, 1142 => 'Check that the MySQL user and password are correct and the user has access to this database.',
            1049 => 'The configured database does not exist. Check the database name.',
            1054 => 'Existing tables use a different schema. Check them against schema.sql before migrating.',
            1146 => 'Required tables are missing. Check the target database and import schema.sql.',
            2002, 2003 => 'Could not reach MySQL. Check the database host, socket or port.',
            default => 'Check the PDO MySQL driver, database configuration and server log.',
        };
        fwrite(STDERR, "Database check failed (MySQL error $code). $message\n");
        exit(1);
    }
    echo "Database connection and admin/catalog table checks passed.\n";
    if (!$adminExists) {
        echo "Create the first admin with php setup.php email (password via stdin).\n";
    }
    exit;
}

$email = '';
$error = '';
try {
    $db = connectDatabase($c);
    if (!$cli && $db->query('SELECT EXISTS (SELECT 1 FROM admins)')->fetchColumn()) {
        header('Location: index.php');
        exit;
    }

    if ($cli || $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$cli) {
            checkcsrf();
        }
        $email = $cli ? $argv[1] : (string)filter_input(INPUT_POST, 'email');
        $password = $cli ? rtrim((string)fgets(STDIN), "\r\n") : (string)filter_input(INPUT_POST, 'password');
        if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } elseif (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            $error = 'Use a password between 12 and 72 bytes.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            // Concurrent browser setup requests all use the same first admin ID.
            $sql = $cli ? 'INSERT INTO admins (email, password_hash) VALUES (?, ?)'
                : 'INSERT INTO admins (id, email, password_hash) SELECT 1, ?, ? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM admins)';
            $db->prepare($sql)->execute([$email, $hash]);
            if ($cli) {
                echo "Admin created\n";
            } else {
                header('Location: index.php', true, 303);
            }
            exit;
        }
    }
} catch (PDOException $e) {
    if (!$cli && $e->getCode() === '23000') {
        header('Location: index.php', true, 303);
        exit;
    }
    error_log('NIVIS admin setup failed (SQLSTATE '.$e->getCode().')');
    $error = $e->getCode() === '23000' ? 'An admin with that email already exists.' : 'Admin setup could not access the database.';
    http_response_code(503);
}

if ($cli) {
    fwrite(STDERR, $error.PHP_EOL);
    exit(1);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create NIVIS Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <main class="container py-5" style="max-width:440px">
        <form method="post" class="card p-4">
            <h1 class="h3">Create your admin account</h1>
            <?php if ($error !== ''): ?>
                <p class="text-danger" role="alert"><?=h($error)?></p>
            <?php endif; ?>
            <input type="hidden" name="csrf" value="<?=csrf()?>">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" class="form-control mb-3" value="<?=h($email)?>" maxlength="190" autocomplete="username" required>
            <label for="password">Password</label>
            <input id="password" name="password" type="password" class="form-control mb-3" minlength="12" maxlength="72" autocomplete="new-password" required>
            <button class="btn btn-dark">Create account</button>
        </form>
    </main>
</body>
</html>
