<?php
require __DIR__ . '/_layout.php';
require_admin();
$search = trim((string) ($_GET['q'] ?? ''));
$like = '%' . $search . '%';
$list = rows("SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.payment_status IN ('paid','cod')) orders_count,
    (SELECT COALESCE(SUM(grand_total),0) FROM orders o WHERE o.customer_id = c.id AND o.payment_status IN ('paid','cod') AND o.status <> 'canceled') spent
    FROM customers c WHERE (? = '' OR c.full_name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?) ORDER BY c.id DESC LIMIT 300", [$search, $like, $like, $like]);
page_start('Customers', 'customers.php');
?>
<h1>Customers</h1>
<form class="row card" style="padding:12px"><input name="q" value="<?= e($search) ?>" placeholder="Name, email or phone" style="max-width:300px"><button class="btn secondary">Search</button></form>
<div class="table-wrap"><table><tr><th>Name</th><th>Email</th><th>WhatsApp</th><th>Orders</th><th>Spent</th><th>Joined</th></tr>
<?php foreach ($list as $c): ?><tr><td><a href="orders.php?customer=<?= (int) $c['id'] ?>"><?= e($c['full_name']) ?></a></td><td><?= e($c['email']) ?></td><td><?= e($c['phone']) ?></td>
<td><?= (int) $c['orders_count'] ?></td><td><?= inr($c['spent']) ?></td><td><?= e(date('d M Y', strtotime($c['created_at']))) ?></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="6" class="muted">No customers yet.</td></tr><?php endif; ?></table></div>
<?php page_end();
