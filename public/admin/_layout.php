<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';
require_once __DIR__ . '/../../src/catalog.php';
require_once __DIR__ . '/../../src/cart.php';
require_once __DIR__ . '/../../src/customer.php';
require_once __DIR__ . '/../../src/order.php';
require_once __DIR__ . '/../../src/integrations.php';
require_once __DIR__ . '/../../src/admin_catalog.php';
require_once __DIR__ . '/../../src/importer.php';

session_name('nivis_admin');
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');

function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function require_post_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Session expired. Go back, refresh the page and try again.');
    }
}

function admin_user(): ?array
{
    return isset($_SESSION['admin_id']) ? row('SELECT * FROM admin_users WHERE id = ?', [$_SESSION['admin_id']]) : null;
}

function require_admin(): array
{
    $u = admin_user();
    if (!$u) {
        header('Location: login.php');
        exit;
    }
    return $u;
}

function flash(?string $message = null, string $type = 'ok'): ?array
{
    if ($message !== null) {
        $_SESSION['flash'] = [$type, $message];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function inr($v): string
{
    return '₹' . number_format((float) $v, 2);
}

function badge(string $code, array $labels): string
{
    $colors = ['paid' => 'green', 'delivered' => 'green', 'completed' => 'green', 'cod' => 'blue', 'shipped' => 'blue', 'created' => 'blue',
        'processing' => 'amber', 'pending' => 'amber', 'new' => 'amber', 'failed' => 'red', 'canceled' => 'red', 'refunded' => 'grey'];
    return '<span class="badge ' . ($colors[$code] ?? 'grey') . '">' . e($labels[$code] ?? ucfirst($code)) . '</span>';
}

function page_start(string $title, string $active = ''): void
{
    $user = admin_user();
    $nav = [
        'index.php' => 'Dashboard', 'orders.php' => 'Orders', 'products.php' => 'Products', 'import.php' => 'Bulk import',
        'categories.php' => 'Categories', 'coupons.php' => 'Coupons', 'customers.php' => 'Customers', 'settings.php' => 'Settings',
    ];
    $flash = flash();
    ?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · Nivis Labs Admin</title>
<style>
:root{--ink:#14212b;--muted:#64748b;--line:#e2e8f0;--bg:#f6f7f9;--brand:#075563;--brand2:#e2b373}
*{box-sizing:border-box}body{margin:0;font:14px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:var(--ink);background:var(--bg)}
a{color:var(--brand)}header{background:var(--brand);color:#fff;display:flex;align-items:center;gap:16px;padding:0 20px;flex-wrap:wrap}
header strong{font-size:16px;padding:14px 0;margin-right:12px}header nav{display:flex;flex-wrap:wrap;gap:2px;flex:1}
header nav a{color:#d7eef1;text-decoration:none;padding:14px 10px;border-bottom:3px solid transparent}
header nav a.on,header nav a:hover{color:#fff;border-bottom-color:var(--brand2)}header .who{font-size:13px;color:#d7eef1}
header .who a{color:#fff}main{max-width:1200px;margin:0 auto;padding:24px 20px 60px}h1{font-size:22px;margin:0 0 18px}
h2{font-size:16px;margin:0 0 12px}.card{background:#fff;border:1px solid var(--line);border-radius:10px;padding:18px;margin-bottom:18px}
table{width:100%;border-collapse:collapse;background:#fff}th,td{text-align:left;padding:9px 10px;border-bottom:1px solid var(--line);vertical-align:top}
th{font-size:12px;text-transform:uppercase;letter-spacing:.03em;color:var(--muted);background:#fafbfc}
.table-wrap{overflow-x:auto;border:1px solid var(--line);border-radius:10px}
input,select,textarea{font:inherit;padding:8px 10px;border:1px solid #cbd5e1;border-radius:7px;width:100%;background:#fff}
textarea{min-height:90px}label{display:block;font-weight:600;font-size:13px;margin:0 0 4px}
.grid{display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))}.field{margin-bottom:12px}
.hint{color:var(--muted);font-size:12px;font-weight:400}.btn{display:inline-block;background:var(--brand);color:#fff;border:0;border-radius:7px;padding:9px 16px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}
.btn.secondary{background:#fff;color:var(--brand);border:1px solid var(--brand)}.btn.danger{background:#b42318}.btn.small{padding:5px 10px;font-size:13px}
.row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.spacer{flex:1}
.badge{display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:600}
.badge.green{background:#dcfce7;color:#166534}.badge.blue{background:#dbeafe;color:#1e40af}.badge.amber{background:#fef3c7;color:#92400e}
.badge.red{background:#fee2e2;color:#991b1b}.badge.grey{background:#f1f5f9;color:#475569}
.flash{padding:12px 14px;border-radius:8px;margin-bottom:16px}.flash.ok{background:#dcfce7;color:#166534}.flash.err{background:#fee2e2;color:#991b1b}
.stats{display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));margin-bottom:18px}
.stat{background:#fff;border:1px solid var(--line);border-radius:10px;padding:16px}.stat b{display:block;font-size:24px}.stat span{color:var(--muted);font-size:13px}
.thumb{width:44px;height:44px;object-fit:cover;border-radius:6px;border:1px solid var(--line);background:#f1f5f9}
.imgs{display:flex;gap:10px;flex-wrap:wrap}.imgs figure{margin:0;text-align:center;font-size:12px}.imgs img{width:90px;height:90px;object-fit:cover;border-radius:8px;border:1px solid var(--line)}
.checks{display:flex;flex-wrap:wrap;gap:6px 16px}.checks label{font-weight:400;display:flex;gap:6px;align-items:center}.checks input{width:auto}
.muted{color:var(--muted)}pre{white-space:pre-wrap;background:#f8fafc;padding:10px;border-radius:8px;border:1px solid var(--line)}
</style></head><body>
<?php if ($user): ?>
<header><strong>Nivis Labs Admin</strong><nav>
<?php foreach ($nav as $href => $label): ?><a href="<?= $href ?>" class="<?= $active === $href ? 'on' : '' ?>"><?= $label ?></a><?php endforeach; ?>
</nav><span class="who"><?= e($user['full_name']) ?> · <a href="logout.php">Log out</a></span></header>
<?php endif; ?>
<main>
<?php if ($flash): ?><div class="flash <?= e($flash[0]) ?>"><?= e($flash[1]) ?></div><?php endif; ?>
<?php
}

function page_end(): void
{
    echo "</main></body></html>";
}
