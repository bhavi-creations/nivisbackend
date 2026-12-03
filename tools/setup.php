<?php
// Usage (server terminal):  php backend/tools/setup.php admin@example.com "Admin Name"
// Creates the database tables (safe to run again) and an admin login. You will be asked for a password.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../src/bootstrap.php';

$sql = (string) file_get_contents(__DIR__ . '/../schema.sql');
foreach (array_filter(array_map('trim', preg_split('/;\s*$/m', preg_replace('/^--.*$/m', '', $sql)))) as $stmt) {
    db()->exec($stmt);
}
echo "Database tables are ready.\n";

[$email, $name] = [$argv[1] ?? '', $argv[2] ?? 'Admin'];
if ($email !== '') {
    echo 'Password for ' . $email . ' (min 10 characters): ';
    system('stty -echo 2>/dev/null');
    $pass = trim((string) fgets(STDIN));
    system('stty echo 2>/dev/null');
    echo "\n";
    if (strlen($pass) < 10) { exit("Password too short.\n"); }
    q('INSERT INTO admin_users (email, full_name, password_hash) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), full_name = VALUES(full_name)',
        [strtolower($email), $name, password_hash($pass, PASSWORD_DEFAULT)]);
    echo "Admin user saved. Log in at " . cfg('base_url') . "/admin/\n";
}
@mkdir(__DIR__ . '/../public/assets/catalog', 0775, true);
@mkdir(__DIR__ . '/../storage/logs', 0775, true);
