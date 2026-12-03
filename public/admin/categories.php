<?php
require __DIR__ . '/_layout.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    if (isset($_POST['delete'])) {
        q('DELETE FROM categories WHERE id = ?', [$id]);
        flash('Category deleted. Its products were kept.');
    } else {
        $name = trim((string) ($_POST['name'] ?? ''));
        $key = slugify(trim((string) ($_POST['url_key'] ?? '')) ?: $name);
        $parent = (int) ($_POST['parent_id'] ?? 0) ?: null;
        if ($name === '' || $key === '') {
            flash('Enter a category name.', 'err');
        } elseif (row('SELECT id FROM categories WHERE url_key = ? AND id <> ?', [$key, $id])) {
            flash('Another category already uses the URL key "' . $key . '".', 'err');
        } elseif ($id) {
            q('UPDATE categories SET name = ?, url_key = ?, parent_id = ?, sort_order = ?, status = ? WHERE id = ?',
                [$name, $key, $parent === $id ? null : $parent, (int) ($_POST['sort_order'] ?? 0), isset($_POST['status']) ? 1 : 0, $id]);
            flash('Category saved.');
        } else {
            q('INSERT INTO categories (uuid, name, url_key, parent_id, sort_order) VALUES (?, ?, ?, ?, ?)', [uuid4(), $name, $key, $parent, (int) ($_POST['sort_order'] ?? 0)]);
            flash('Category added.');
        }
    }
    redirect('categories.php');
}

$cats = catalog_categories(true);
$counts = [];
foreach (rows('SELECT category_id, COUNT(*) n FROM product_categories GROUP BY category_id') as $r) {
    $counts[(int) $r['category_id']] = (int) $r['n'];
}
$parentOptions = static function (?int $selected, int $self = 0) use ($cats): string {
    $html = '<option value="0">— none —</option>';
    foreach ($cats as $c) {
        if ((int) $c['id'] !== $self) {
            $html .= '<option value="' . (int) $c['id'] . '"' . ($selected === (int) $c['id'] ? ' selected' : '') . '>' . e($c['name']) . '</option>';
        }
    }
    return $html;
};
page_start('Categories', 'categories.php');
?>
<h1>Categories</h1>
<p class="muted">The URL key must match the category links the website uses (for example <code>skin-care</code>, <code>acne</code>, <code>sunscreen</code>).</p>
<?php foreach ($cats as $c): ?><form id="f<?= (int) $c['id'] ?>" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"></form><?php endforeach; ?>
<form id="fnew" method="post"><?= csrf_field() ?></form>
<div class="table-wrap"><table><tr><th>Name</th><th>URL key</th><th>Parent</th><th>Order</th><th>Live</th><th>Products</th><th></th></tr>
<?php foreach ($cats as $c): $fid = 'f' . (int) $c['id']; ?>
<tr><td><input form="<?= $fid ?>" name="name" value="<?= e($c['name']) ?>"></td><td><input form="<?= $fid ?>" name="url_key" value="<?= e($c['url_key']) ?>"></td>
<td><select form="<?= $fid ?>" name="parent_id"><?= $parentOptions($c['parent_id'] ? (int) $c['parent_id'] : null, (int) $c['id']) ?></select></td>
<td><input form="<?= $fid ?>" name="sort_order" type="number" value="<?= (int) $c['sort_order'] ?>" style="width:70px"></td>
<td><input form="<?= $fid ?>" type="checkbox" name="status" <?= $c['status'] ? 'checked' : '' ?> style="width:auto"></td>
<td><a href="products.php?cat=<?= (int) $c['id'] ?>"><?= $counts[(int) $c['id']] ?? 0 ?></a></td>
<td class="row"><button form="<?= $fid ?>" class="btn small">Save</button><button form="<?= $fid ?>" class="btn danger small" name="delete" value="1" onclick="return confirm('Delete this category?')">Delete</button></td></tr>
<?php endforeach; ?>
<tr><td><input form="fnew" name="name" placeholder="New category name" required></td><td><input form="fnew" name="url_key" placeholder="auto"></td>
<td><select form="fnew" name="parent_id"><?= $parentOptions(null) ?></select></td><td><input form="fnew" name="sort_order" type="number" value="0" style="width:70px"></td><td></td><td></td>
<td><button form="fnew" class="btn small">+ Add</button></td></tr>
</table></div>
<?php page_end();
