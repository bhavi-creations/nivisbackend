<?php
require __DIR__ . '/_layout.php';
require_admin();

$id = (int) ($_GET['id'] ?? 0);
$o = row('SELECT * FROM orders WHERE id = ?', [$id]);
if (!$o) {
    flash('Order not found.', 'err');
    redirect('orders.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        switch ($action) {
            case 'shiprocket':
                shiprocket_create_order($o);
                flash('Order sent to Shiprocket.');
                break;
            case 'sync':
                shiprocket_sync($o);
                flash('Tracking updated from Shiprocket.');
                break;
            case 'status':
                $new = (string) ($_POST['status'] ?? '');
                if ($new === 'canceled') {
                    order_cancel($o, trim((string) ($_POST['note'] ?? '')) ?: 'by admin');
                } elseif (isset(ORDER_STATUS_LABELS[$new]) && $new !== $o['status']) {
                    q('UPDATE orders SET status = ? WHERE id = ?', [$new, $id]);
                    order_activity($id, 'Status changed to ' . ORDER_STATUS_LABELS[$new] . ' by admin.');
                }
                if (in_array($_POST['shipment_status'] ?? '', array_keys(SHIPMENT_STATUS_LABELS), true) && $_POST['shipment_status'] !== $o['shipment_status']) {
                    q('UPDATE orders SET shipment_status = ? WHERE id = ?', [$_POST['shipment_status'], $id]);
                    order_activity($id, 'Shipment status set to ' . SHIPMENT_STATUS_LABELS[$_POST['shipment_status']] . ' by admin.');
                }
                if (trim((string) ($_POST['note'] ?? '')) !== '' && $new !== 'canceled') {
                    order_activity($id, 'Note: ' . trim((string) $_POST['note']));
                }
                flash('Order updated.');
                break;
            case 'mark_paid':
                $ref = trim((string) ($_POST['payment_ref'] ?? ''));
                if ($ref === '') {
                    throw new ApiError('Enter the Razorpay payment ID (pay_...) after checking it in the Razorpay dashboard.');
                }
                order_mark_paid($o, $ref, 'Marked paid by admin (payment ' . $ref . ').');
                flash('Order marked as paid.');
                break;
        }
    } catch (Throwable $e) {
        flash($e->getMessage(), 'err');
    }
    redirect('order.php?id=' . $id);
}

$items = rows('SELECT * FROM order_items WHERE order_id = ?', [$id]);
$acts = rows('SELECT * FROM order_activities WHERE order_id = ? ORDER BY id DESC', [$id]);
$ship = json_decode((string) $o['shipping_address'], true) ?: [];
$bill = json_decode((string) $o['billing_address'], true) ?: [];
$addr = static fn(array $a) => e(implode(', ', array_filter([$a['full_name'] ?? '', $a['address_1'] ?? '', $a['address_2'] ?? '', $a['city'] ?? '',
    province_name($a['country'] ?? 'IN', (string) ($a['province'] ?? '')), $a['postcode'] ?? '']))) . '<br>📞 ' . e($a['telephone'] ?? '') . (!empty($a['email']) ? ' · ' . e($a['email']) : '');
page_start('Order #' . $o['order_number'], 'orders.php');
?>
<div class="row"><h1>Order #<?= e($o['order_number']) ?></h1><?= badge($o['payment_status'], PAYMENT_STATUS_LABELS) ?> <?= badge($o['status'], ORDER_STATUS_LABELS) ?> <?= badge($o['shipment_status'], SHIPMENT_STATUS_LABELS) ?>
<span class="spacer"></span><a href="orders.php">← All orders</a></div>
<p class="muted">Placed <?= e(date('d M Y, h:i A', strtotime($o['created_at']))) ?> · <?= e($o['payment_method_name']) ?><?= $o['razorpay_payment_id'] ? ' · ' . e($o['razorpay_payment_id']) : '' ?></p>
<div class="grid">
<div class="card"><h2>Customer</h2><p><b><?= e($o['customer_full_name']) ?></b><br><?= e($o['customer_email']) ?><br><?= e($o['customer_phone']) ?></p></div>
<div class="card"><h2>Ship to</h2><p><?= $addr($ship) ?></p></div>
<div class="card"><h2>Bill to</h2><p><?= $addr($bill) ?></p></div>
</div>
<div class="card"><h2>Items</h2><div class="table-wrap"><table><tr><th></th><th>Product</th><th>SKU</th><th>Qty</th><th>Price</th><th>Total</th></tr>
<?php foreach ($items as $i): ?><tr><td><?php if ($i['thumbnail']): ?><img class="thumb" src="<?= e(asset_url($i['thumbnail'])) ?>" alt=""><?php endif; ?></td>
<td><?= e($i['product_name']) ?></td><td><?= e($i['product_sku']) ?></td><td><?= (int) $i['qty'] ?></td><td><?= inr($i['price']) ?></td><td><?= inr($i['line_total']) ?></td></tr><?php endforeach; ?>
<tr><td colspan="5" style="text-align:right">Subtotal</td><td><?= inr($o['sub_total']) ?></td></tr>
<?php if ((float) $o['discount_amount'] > 0): ?><tr><td colspan="5" style="text-align:right">Discount <?= $o['coupon'] ? '(' . e($o['coupon']) . ')' : '' ?></td><td>− <?= inr($o['discount_amount']) ?></td></tr><?php endif; ?>
<tr><td colspan="5" style="text-align:right">Shipping (<?= e($o['shipping_method_name']) ?>)</td><td><?= inr($o['shipping_fee']) ?></td></tr>
<tr><td colspan="5" style="text-align:right"><b>Total</b></td><td><b><?= inr($o['grand_total']) ?></b></td></tr></table></div></div>

<div class="grid">
<div class="card"><h2>Shiprocket</h2>
<?php if ($o['shiprocket_order_id']): ?>
<p>Shiprocket order <b><?= e($o['shiprocket_order_id']) ?></b><br>AWB: <b><?= e($o['shiprocket_awb'] ?: 'not assigned yet') ?></b><br>Courier: <?= e($o['shiprocket_courier'] ?: '—') ?><br>Status: <?= e($o['shiprocket_status'] ?: '—') ?></p>
<?php if ($o['shiprocket_awb']): ?><p><a href="https://shiprocket.co/tracking/<?= e(rawurlencode($o['shiprocket_awb'])) ?>" target="_blank" rel="noopener">Open tracking page ↗</a></p><?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sync"><button class="btn secondary">Refresh tracking</button></form>
<p class="hint">Assign courier and print the label inside the Shiprocket panel. Tracking refreshes automatically every hour if the cron job is set up.</p>
<?php else: ?>
<?php if ($o['shiprocket_error']): ?><div class="flash err"><?= e($o['shiprocket_error']) ?></div><?php endif; ?>
<?php if (in_array($o['payment_status'], ['paid', 'cod'], true) && $o['status'] !== 'canceled'): ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="shiprocket"><button class="btn">Send to Shiprocket</button></form>
<?php else: ?><p class="muted">Sent to Shiprocket after payment is received.</p><?php endif; ?>
<?php endif; ?></div>

<form class="card" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="status"><h2>Update order</h2>
<div class="field"><label>Order status</label><select name="status"><?php foreach (ORDER_STATUS_LABELS as $k => $l): ?><option value="<?= $k ?>" <?= $o['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
<div class="field"><label>Shipment status</label><select name="shipment_status"><?php foreach (SHIPMENT_STATUS_LABELS as $k => $l): ?><option value="<?= $k ?>" <?= $o['shipment_status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
<div class="field"><label>Note <span class="hint">saved in the history below</span></label><input name="note"></div>
<button class="btn" onclick="return this.form.status.value!=='canceled'||confirm('Cancel this order? Stock will be added back. Refund the payment in Razorpay separately.')">Save</button></form>

<?php if ($o['payment_status'] === 'pending' && $o['status'] !== 'canceled'): ?>
<form class="card" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="mark_paid"><h2>Payment not confirmed?</h2>
<p class="hint">If Razorpay shows this payment as captured but the order still says pending, enter the payment ID here.</p>
<div class="field"><input name="payment_ref" placeholder="pay_XXXXXXXXXXXX"></div><button class="btn secondary">Mark as paid</button></form>
<?php endif; ?>
</div>
<div class="card"><h2>History</h2><?php foreach ($acts as $a): ?><p><span class="muted"><?= e(date('d M, h:i A', strtotime($a['created_at']))) ?></span> — <?= e($a['comment']) ?></p><?php endforeach; ?></div>
<?php page_end();
