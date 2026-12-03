<?php
require __DIR__ . '/_layout.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf();
    $_SESSION['admin_attempts'] = ($_SESSION['admin_attempts'] ?? 0) + 1;
    if ($_SESSION['admin_attempts'] > 8) {
        $error = 'Too many attempts. Close the browser and try again later.';
    } else {
        $u = row('SELECT * FROM admin_users WHERE email = ?', [strtolower(trim((string) ($_POST['email'] ?? '')))]);
        if ($u && password_verify((string) ($_POST['password'] ?? ''), $u['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $u['id'];
            unset($_SESSION['admin_attempts']);
            redirect('index.php');
        }
        $error = 'Wrong email or password.';
    }
}
page_start('Log in');
?>
<div class="card" style="max-width:380px;margin:60px auto">
  <h1>Nivis Labs Admin</h1>
  <?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <div class="field"><label>Email</label><input type="email" name="email" required autofocus></div>
    <div class="field"><label>Password</label><input type="password" name="password" required></div>
    <button class="btn" style="width:100%">Log in</button>
  </form>
</div>
<?php page_end();
