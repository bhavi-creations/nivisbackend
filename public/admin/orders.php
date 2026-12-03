<?php
require __DIR__ . '/_layout.php';
require_admin();

$status = (string) ($_GET['status'] ?? '');
$search = trim((string) ($_GET['q'] ?? ''));
$customer = (int) ($_GET['customer'] ?? 0);
$where = ['1=1'];
$params = [];
$filters = [
    '' => 'All', 'to_ship' => 'To ship', 'unpaid' => 'Payment pending', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'problem' => 'Shiprocket problem', 'canceled' => 'Canceled',
];
switch ($status) {
    case 'to_ship': $where[] = "payment_status IN ('paid','cod') AND status NOT IN ('canceled','delivered','completed') AND shipment_status IN ('pending','created')"; break;
    case 'unpaid': $where[] = "payment_status = 'pending' AND status <> 'canceled'"; break;
    case 'shipped': $where[] = "shipment_status = 'shipped'"; break;
    case 'delivered': $where[] = "shipment_status = 'delivered'"; break;
    case 'problem': $where[] = "shiprocket_error IS NOT NULL AND shiprocket_order_id IS NULL AND status <> 'canceled'"; break;
    case 'canceled': $where[] = "status = 'canceled'"; break;
}
if ($search !== '') {
    $where[] = '(order_number = ? OR customer_full_name LIKE ? OR customer_email LIKE ? OR customer_phone LIKE ? OR shiprocket_awb = ?)';
    array_push($params, ltrim($search, '#'), "%$search%", "%$search%", "%$search%", $search);
}
if ($customer) {
    $where[] = 'customer_id = ?';
    $params[] = $customer;
}
$orders = rows('SELECT * FROM orders WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT 300', $params);

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="orders-' . date('Y-m-d') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Order', 'Date', 'Customer', 'Email', 'Phone', 'Items', 'Subtotal', 'Discount', 'Shipping', 'Total', 'Payment', 'Order status', 'Shipment', 'AWB', 'Courier', 'City', 'PIN']);
    foreach ($orders as $o) {
        $ship = json_decode((string) $o['shipping_address'], true) ?: [];
        $items = implode('; ', array_map(static fn($i) => $i['product_name'] . ' x' . $i['qty'], rows('SELECT product_name, qty FROM order_items WHERE order_id = ?', [$o['id']])));
        fputcsv($out, [$o['order_number'], $o['created_at'], $o['customer_full_name'], $o['customer_email'], $o['customer_phone'], $items, $o['sub_total'], $o['discount_amount'],
            $o['shipping_fee'], $o['grand_total'], $o['payment_status'], $o['status'], $o['shipment_status'], $o['shiprocket_awb'], $o['shiprocket_courier'], $ship['city'] ?? '', $ship['postcode'] ?? '']);
    }
    exit;
}

page_start('Orders', 'orders.php');
?>
<div class="row"><h1>Orders</h1><span class="spacer"></span><a class="btn secondary small" href="?<?= e(http_build_query(['status' => $status, 'q' => $search, 'customer' => $customer ?: null, 'export' => 1])) ?>">Download CSV</a></div>
<div class="row" style="margin-bottom:12px"><?php foreach ($filters as $k => $label): ?>
<a class="btn small <?= $status === $k ? '' : 'secondary' ?>" href="?status=<?= e($k) ?>"><?= e($label) ?></a><?php endforeach; ?></div>
<form class="row card" style="padding:12px"><input type="hidden" name="status" value="<?= e($status) ?>">
<input name="q" value="<?= e($search) ?>" placeholder="Order #, name, email, phone or AWB" style="max-width:320px"><button class="btn secondary">Search</button></form>
<div class="table-wrap"><table><tr><th>Order</th><th>Date</th><th>Customer</th><th>Items</th><th>Total</th><th>Payment</th><th>Status</th><th>Shipping</th></tr>
<?php foreach ($orders as $o): ?>
<tr><td><a href="order.php?id=<?= (int) $o['id'] ?>"><b>#<?= e($o['order_number']) ?></b></a></td><td><?= e(date('d M Y, h:i A', strtotime($o['created_at']))) ?></td>
<td><?= e($o['customer_full_name']) ?><br><span class="muted"><?= e($o['customer_phone']) ?></span></td><td><?= (int) $o['total_qty'] ?></td><td><?= inr($o['grand_total']) ?></td>
<td><?= badge($o['payment_status'], PAYMENT_STATUS_LABELS) ?></td><td><?= badge($o['status'], ORDER_STATUS_LABELS) ?></td>
<td><?= badge($o['shipment_status'], SHIPMENT_STATUS_LABELS) ?><?= $o['shiprocket_error'] && !$o['shiprocket_order_id'] ? ' <span class="badge red">!</span>' : '' ?></td></tr>
<?php endforeach; if (!$orders): ?><tr><td colspan="8" class="muted">No orders found.</td></tr><?php endif; ?></table></div>
<?php page_end();
