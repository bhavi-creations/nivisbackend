<?php
require __DIR__ . '/_layout.php';
require_admin();

$today = row("SELECT COUNT(*) n, COALESCE(SUM(grand_total),0) s FROM orders WHERE DATE(created_at) = CURDATE() AND payment_status IN ('paid','cod') AND status <> 'canceled'");
$month = row("SELECT COUNT(*) n, COALESCE(SUM(grand_total),0) s FROM orders WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND payment_status IN ('paid','cod') AND status <> 'canceled'");
$toShip = row("SELECT COUNT(*) n FROM orders WHERE payment_status IN ('paid','cod') AND status NOT IN ('canceled','delivered','completed') AND shipment_status IN ('pending','created')")['n'];
$problems = row("SELECT COUNT(*) n FROM orders WHERE shiprocket_error IS NOT NULL AND shiprocket_order_id IS NULL AND status <> 'canceled'")['n'];
$lowStock = rows('SELECT id, name, sku, qty FROM products WHERE status = 1 AND manage_stock = 1 AND qty <= 5 ORDER BY qty LIMIT 10');
$recent = rows('SELECT * FROM orders ORDER BY id DESC LIMIT 10');

page_start('Dashboard', 'index.php');
?>
<h1>Dashboard</h1>
<div class="stats">
  <div class="stat"><b><?= inr($today['s']) ?></b><span>Today · <?= (int) $today['n'] ?> orders</span></div>
  <div class="stat"><b><?= inr($month['s']) ?></b><span>This month · <?= (int) $month['n'] ?> orders</span></div>
  <div class="stat"><b><?= (int) $toShip ?></b><span>Orders waiting to ship</span></div>
  <div class="stat"><b style="color:<?= $problems ? '#b42318' : 'inherit' ?>"><?= (int) $problems ?></b><span>Not sent to Shiprocket</span></div>
</div>
<div class="card"><div class="row"><h2>Latest orders</h2><span class="spacer"></span><a href="orders.php">All orders →</a></div>
<div class="table-wrap"><table><tr><th>Order</th><th>Date</th><th>Customer</th><th>Total</th><th>Payment</th><th>Shipping</th></tr>
<?php foreach ($recent as $o): ?>
<tr><td><a href="order.php?id=<?= (int) $o['id'] ?>">#<?= e($o['order_number']) ?></a></td><td><?= e(date('d M, h:i A', strtotime($o['created_at']))) ?></td>
<td><?= e($o['customer_full_name']) ?></td><td><?= inr($o['grand_total']) ?></td><td><?= badge($o['payment_status'], PAYMENT_STATUS_LABELS) ?></td><td><?= badge($o['shipment_status'], SHIPMENT_STATUS_LABELS) ?></td></tr>
<?php endforeach; if (!$recent): ?><tr><td colspan="6" class="muted">No orders yet.</td></tr><?php endif; ?>
</table></div></div>
<div class="card"><h2>Low stock (5 or fewer)</h2>
<?php if ($lowStock): ?><div class="table-wrap"><table><tr><th>Product</th><th>SKU</th><th>Stock</th></tr>
<?php foreach ($lowStock as $p): ?><tr><td><a href="product.php?id=<?= (int) $p['id'] ?>"><?= e($p['name']) ?></a></td><td><?= e($p['sku']) ?></td><td><?= (int) $p['qty'] ?></td></tr><?php endforeach; ?>
</table></div><?php else: ?><p class="muted">All products have enough stock.</p><?php endif; ?></div>
<?php page_end();
