<?php
require __DIR__ . '/_layout.php';
$me = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf();
    if (isset($_POST['new_password'])) {
        if (!password_verify((string) $_POST['current_password'], $me['password_hash'])) {
            flash('Current password is wrong.', 'err');
        } elseif (strlen((string) $_POST['new_password']) < 10) {
            flash('Use at least 10 characters for the new password.', 'err');
        } else {
            q('UPDATE admin_users SET password_hash = ? WHERE id = ?', [password_hash((string) $_POST['new_password'], PASSWORD_DEFAULT), $me['id']]);
            flash('Password changed.');
        }
    } elseif (isset($_POST['add_admin'])) {
        $email = strtolower(trim((string) $_POST['email']));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string) $_POST['password']) < 10 || trim((string) $_POST['full_name']) === '') {
            flash('Enter name, valid email and a password of 10+ characters.', 'err');
        } elseif (row('SELECT id FROM admin_users WHERE email = ?', [$email])) {
            flash('That admin already exists.', 'err');
        } else {
            q('INSERT INTO admin_users (email, full_name, password_hash) VALUES (?, ?, ?)', [$email, trim((string) $_POST['full_name']), password_hash((string) $_POST['password'], PASSWORD_DEFAULT)]);
            flash('Admin user added.');
        }
    } else {
        foreach (['shipping_flat_rate', 'shipping_free_above', 'cod_fee'] as $k) {
            set_setting($k, ($_POST[$k] ?? '') === '' ? '' : (string) max(0, (float) $_POST[$k]));
        }
        set_setting('cod_enabled', isset($_POST['cod_enabled']) ? '1' : '0');
        flash('Settings saved.');
    }
    redirect('settings.php');
}
$checks = [
    'Razorpay keys' => (bool) cfg('razorpay.key_id') && (bool) cfg('razorpay.key_secret'),
    'Razorpay mode' => str_starts_with((string) cfg('razorpay.key_id'), 'rzp_live_') ? 'LIVE' : 'TEST',
    'Razorpay webhook secret' => (bool) cfg('razorpay.webhook_secret'),
    'Shiprocket API user' => (bool) cfg('shiprocket.email'),
    'WhatsApp OTP' => cfg('whatsapp.provider') === 'meta' ? (bool) cfg('whatsapp.access_token') : 'TEST MODE (codes in storage/logs)',
    'Email (SMTP)' => (bool) cfg('smtp.user'),
    'Image folder writable' => is_writable(catalog_dir()),
];
page_start('Settings', 'settings.php');
?>
<h1>Settings</h1>
<form class="card" method="post"><?= csrf_field() ?><h2>Shipping & payment</h2><div class="grid">
<div class="field"><label>Standard shipping charge ₹</label><input name="shipping_flat_rate" type="number" step="0.01" min="0" value="<?= e(setting('shipping_flat_rate', '0')) ?>"></div>
<div class="field"><label>Free shipping above ₹ <span class="hint">empty = never free</span></label><input name="shipping_free_above" type="number" step="0.01" min="0" value="<?= e(setting('shipping_free_above', '')) ?>"></div>
<div class="field"><label>COD extra charge ₹</label><input name="cod_fee" type="number" step="0.01" min="0" value="<?= e(setting('cod_fee', '0')) ?>"></div>
</div><div class="checks field"><label><input type="checkbox" name="cod_enabled" <?= setting('cod_enabled') === '1' ? 'checked' : '' ?>> Allow Cash on Delivery</label></div>
<button class="btn">Save</button></form>
<div class="card"><h2>Connections</h2><p class="hint">Keys are set in <code>backend/config.php</code> on the server.</p>
<table><?php foreach ($checks as $k => $v): ?><tr><td><?= e($k) ?></td><td><?= is_string($v) ? '<span class="badge amber">' . e($v) . '</span>' : ($v ? '<span class="badge green">OK</span>' : '<span class="badge red">Not set</span>') ?></td></tr><?php endforeach; ?></table></div>
<div class="grid">
<form class="card" method="post"><?= csrf_field() ?><h2>Change my password</h2>
<div class="field"><label>Current password</label><input type="password" name="current_password" required></div>
<div class="field"><label>New password</label><input type="password" name="new_password" required minlength="10"></div><button class="btn">Change</button></form>
<form class="card" method="post"><?= csrf_field() ?><input type="hidden" name="add_admin" value="1"><h2>Add admin user</h2>
<div class="field"><label>Name</label><input name="full_name" required></div><div class="field"><label>Email</label><input type="email" name="email" required></div>
<div class="field"><label>Password</label><input type="password" name="password" required minlength="10"></div><button class="btn">Add</button></form>
</div>
<?php page_end();
