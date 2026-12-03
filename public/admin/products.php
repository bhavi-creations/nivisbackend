<?php
require __DIR__ . '/_layout.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf();
    $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
    $action = (string) ($_POST['bulk'] ?? '');
    if ($ids && in_array($action, ['enable', 'disable', 'delete'], true)) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        if ($action === 'delete') {
            foreach (rows("SELECT id FROM product_images WHERE product_id IN ($in)", $ids) as $img) {
                product_remove_image((int) $img['id']);
            }
            q("DELETE FROM products WHERE id IN ($in)", $ids);
        } else {
            q("UPDATE products SET status = ? WHERE id IN ($in)", [$action === 'enable' ? 1 : 0, ...$ids]);
        }
        flash(count($ids) . ' product(s) updated.');
    }
    redirect('products.php?' . http_build_query(array_intersect_key($_GET, ['q' => 1, 'cat' => 1])));
}

$search = trim((string) ($_GET['q'] ?? ''));
$catFilter = (int) ($_GET['cat'] ?? 0);
$products = catalog_products(true);
$cats = catalog_categories(true);
$list = array_filter($products, static function ($p) use ($search, $catFilter) {
    if ($search !== '' && stripos($p['name'] . ' ' . $p['sku'], $search) === false) {
        return false;
    }
    return !$catFilter || in_array($catFilter, $p['category_ids'], true);
});

page_start('Products', 'products.php');
?>
<div class="row"><h1>Products <span class="muted">(<?= count($list) ?>)</span></h1><span class="spacer"></span>
<a class="btn secondary" href="import.php">Bulk import</a><a class="btn" href="product.php">+ Add product</a></div>
<form class="row card" method="get" style="padding:12px">
  <input name="q" value="<?= e($search) ?>" placeholder="Search name or SKU" style="max-width:280px">
  <select name="cat" style="max-width:220px"><option value="0">All categories</option>
  <?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $catFilter === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
  <button class="btn secondary">Filter</button>
</form>
<form method="post"><?= csrf_field() ?>
<div class="row" style="margin-bottom:10px"><select name="bulk" style="max-width:200px"><option value="">Bulk action…</option><option value="enable">Show on website</option><option value="disable">Hide from website</option><option value="delete">Delete</option></select>
<button class="btn secondary small" onclick="return this.form.bulk.value!=='delete'||confirm('Delete the selected products permanently?')">Apply</button></div>
<div class="table-wrap"><table>
<tr><th><input type="checkbox" onclick="document.querySelectorAll('.pick').forEach(c=>c.checked=this.checked)" style="width:auto"></th><th></th><th>Name</th><th>SKU</th><th>Price</th><th>Stock</th><th>Categories</th><th>Status</th></tr>
<?php foreach ($list as $p): ?>
<tr><td><input class="pick" type="checkbox" name="ids[]" value="<?= (int) $p['id'] ?>" style="width:auto"></td>
<td><?php if ($p['images']): ?><img class="thumb" src="<?= e(asset_url($p['images'][0])) ?>" alt=""><?php else: ?><div class="thumb"></div><?php endif; ?></td>
<td><a href="product.php?id=<?= (int) $p['id'] ?>"><?= e($p['name']) ?></a></td><td><?= e($p['sku']) ?></td>
<td><?= inr($p['price']) ?><?php if ($p['mrp'] && $p['mrp'] > $p['price']): ?><br><s class="muted"><?= inr($p['mrp']) ?></s><?php endif; ?></td>
<td><?= $p['manage_stock'] ? (int) $p['qty'] : '∞' ?></td>
<td><?= e(implode(', ', array_map(static fn($id) => $cats[$id]['name'] ?? '', $p['category_ids']))) ?></td>
<td><?= $p['status'] ? '<span class="badge green">Live</span>' : '<span class="badge grey">Hidden</span>' ?></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="8" class="muted">No products yet. <a href="import.php">Import your product sheet</a> or add one.</td></tr><?php endif; ?>
</table></div></form>
<?php page_end();
