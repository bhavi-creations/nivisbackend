<?php
require __DIR__ . '/_layout.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    if (isset($_POST['delete'])) {
        q('DELETE FROM coupons WHERE id = ?', [$id]);
        flash('Coupon deleted.');
        redirect('coupons.php');
    }
    $code = strtoupper(preg_replace('/\s+/', '', (string) ($_POST['code'] ?? '')));
    $num = static fn($k) => ($_POST[$k] ?? '') === '' ? null : (float) $_POST[$k];
    $date = static fn($k) => ($_POST[$k] ?? '') === '' ? null : date('Y-m-d H:i:s', strtotime((string) $_POST[$k]));
    $vals = [$code, trim((string) ($_POST['description'] ?? '')), ($_POST['discount_type'] ?? '') === 'fixed' ? 'fixed' : 'percent',
        (float) ($_POST['discount_value'] ?? 0), $num('max_discount'), $num('min_subtotal'), isset($_POST['free_shipping']) ? 1 : 0,
        ($_POST['usage_limit'] ?? '') === '' ? null : (int) $_POST['usage_limit'], $date('starts_at'), $date('ends_at'), isset($_POST['status']) ? 1 : 0];
    if ($code === '') {
        flash('Enter a coupon code.', 'err');
    } elseif (row('SELECT id FROM coupons WHERE code = ? AND id <> ?', [$code, $id])) {
        flash('Coupon ' . $code . ' already exists.', 'err');
    } elseif ($id) {
        q('UPDATE coupons SET code=?, description=?, discount_type=?, discount_value=?, max_discount=?, min_subtotal=?, free_shipping=?, usage_limit=?, starts_at=?, ends_at=?, status=? WHERE id=?', [...$vals, $id]);
        flash('Coupon saved.');
    } else {
        q('INSERT INTO coupons (code, description, discount_type, discount_value, max_discount, min_subtotal, free_shipping, usage_limit, starts_at, ends_at, status) VALUES (?,?,?,?,?,?,?,?,?,?,?)', $vals);
        flash('Coupon created.');
    }
    redirect('coupons.php');
}

$edit = isset($_GET['id']) ? row('SELECT * FROM coupons WHERE id = ?', [(int) $_GET['id']]) : null;
$c = $edit ?? ['id' => 0, 'code' => '', 'description' => '', 'discount_type' => 'percent', 'discount_value' => 10, 'max_discount' => '', 'min_subtotal' => '',
    'free_shipping' => 0, 'usage_limit' => '', 'starts_at' => '', 'ends_at' => '', 'status' => 1];
$dt = static fn($v) => $v ? date('Y-m-d\TH:i', strtotime($v)) : '';
page_start('Coupons', 'coupons.php');
?>
<h1>Coupons</h1>
<div class="table-wrap" style="margin-bottom:18px"><table><tr><th>Code</th><th>Discount</th><th>Conditions</th><th>Used</th><th>Valid</th><th>Status</th></tr>
<?php foreach (rows('SELECT * FROM coupons ORDER BY id DESC') as $r): ?>
<tr><td><a href="coupons.php?id=<?= (int) $r['id'] ?>"><b><?= e($r['code']) ?></b></a><br><span class="muted"><?= e($r['description']) ?></span></td>
<td><?= $r['discount_type'] === 'fixed' ? inr($r['discount_value']) : (float) $r['discount_value'] . '%' ?><?= $r['max_discount'] ? ' (max ' . inr($r['max_discount']) . ')' : '' ?><?= $r['free_shipping'] ? ' + free shipping' : '' ?></td>
<td><?= $r['min_subtotal'] ? 'Min. ' . inr($r['min_subtotal']) : '—' ?></td><td><?= (int) $r['used_count'] ?><?= $r['usage_limit'] ? ' / ' . (int) $r['usage_limit'] : '' ?></td>
<td><?= $r['starts_at'] ? e(date('d M Y', strtotime($r['starts_at']))) : 'Now' ?> – <?= $r['ends_at'] ? e(date('d M Y', strtotime($r['ends_at']))) : 'No end' ?></td>
<td><?= $r['status'] ? '<span class="badge green">Active</span>' : '<span class="badge grey">Off</span>' ?></td></tr>
<?php endforeach; ?></table></div>
<form class="card" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
<h2><?= $edit ? 'Edit ' . e($c['code']) : 'New coupon' ?></h2>
<div class="grid">
<div class="field"><label>Code *</label><input name="code" value="<?= e($c['code']) ?>" required placeholder="WELCOME10"></div>
<div class="field"><label>Description</label><input name="description" value="<?= e($c['description']) ?>"></div>
<div class="field"><label>Type</label><select name="discount_type"><option value="percent">Percentage %</option><option value="fixed" <?= $c['discount_type'] === 'fixed' ? 'selected' : '' ?>>Fixed amount ₹</option></select></div>
<div class="field"><label>Discount value</label><input name="discount_value" type="number" step="0.01" min="0" value="<?= e($c['discount_value']) ?>"></div>
<div class="field"><label>Maximum discount ₹ <span class="hint">for % coupons</span></label><input name="max_discount" type="number" step="0.01" value="<?= e($c['max_discount']) ?>"></div>
<div class="field"><label>Minimum cart value ₹</label><input name="min_subtotal" type="number" step="0.01" value="<?= e($c['min_subtotal']) ?>"></div>
<div class="field"><label>Total uses allowed</label><input name="usage_limit" type="number" value="<?= e($c['usage_limit']) ?>" placeholder="Unlimited"></div>
<div class="field"><label>Starts</label><input name="starts_at" type="datetime-local" value="<?= $dt($c['starts_at']) ?>"></div>
<div class="field"><label>Ends</label><input name="ends_at" type="datetime-local" value="<?= $dt($c['ends_at']) ?>"></div>
</div>
<div class="checks field"><label><input type="checkbox" name="free_shipping" <?= $c['free_shipping'] ? 'checked' : '' ?>> Also gives free shipping</label>
<label><input type="checkbox" name="status" <?= $c['status'] ? 'checked' : '' ?>> Active</label></div>
<div class="row"><button class="btn">Save coupon</button><?php if ($edit): ?><a href="coupons.php">Cancel</a><span class="spacer"></span><button class="btn danger" name="delete" value="1" onclick="return confirm('Delete this coupon?')">Delete</button><?php endif; ?></div>
</form>
<?php page_end();
