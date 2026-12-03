<?php
require __DIR__ . '/_layout.php';
require_admin();

$id = (int) ($_GET['id'] ?? 0);
$product = $id ? (catalog_products(true)[$id] ?? null) : null;
if ($id && !$product) {
    flash('Product not found.', 'err');
    redirect('products.php');
}
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf();
    if (isset($_POST['remove_image'])) {
        product_remove_image((int) $_POST['remove_image']);
        flash('Image removed.');
        redirect('product.php?id=' . $id);
    }
    if (isset($_POST['image_order']) && $id) {
        foreach (array_values(array_filter(array_map('intval', explode(',', (string) $_POST['image_order'])))) as $i => $imgId) {
            q('UPDATE product_images SET sort_order = ? WHERE id = ? AND product_id = ?', [$i, $imgId, $id]);
        }
    }
    $data = array_intersect_key($_POST, array_flip(['sku', 'name', 'url_key', 'subtitle', 'short_description', 'description', 'price', 'mrp', 'qty',
        'weight_grams', 'concern', 'ingredient', 'product_type', 'size', 'stars', 'reviews_count', 'bought_tag', 'link', 'sort_order']));
    $data['manage_stock'] = isset($_POST['manage_stock']) ? 1 : 0;
    $data['status'] = isset($_POST['status']) ? 1 : 0;
    $data['categories'] = array_merge((array) ($_POST['categories'] ?? []), array_filter(array_map('trim', explode(',', (string) ($_POST['new_categories'] ?? '')))));
    try {
        $savedId = product_save($data, $id ?: null);
        q('DELETE FROM product_attributes WHERE product_id = ?', [$savedId]);
        foreach ((array) ($_POST['attr_name'] ?? []) as $i => $name) {
            $name = trim((string) $name);
            $value = trim((string) ($_POST['attr_value'][$i] ?? ''));
            if ($name !== '' && $value !== '') {
                q('INSERT INTO product_attributes (product_id, code, name, value) VALUES (?, ?, ?, ?)', [$savedId, str_replace('-', '_', slugify($name)), $name, $value]);
            }
        }
        $files = $_FILES['images'] ?? null;
        if ($files && is_array($files['name'])) {
            foreach ($files['name'] as $i => $origName) {
                if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                if ($files['error'][$i] !== UPLOAD_ERR_OK) {
                    $errors[] = $origName . ' could not be uploaded (too large?).';
                    continue;
                }
                try {
                    product_add_image_file($savedId, $files['tmp_name'][$i], $origName);
                } catch (ApiError $e) {
                    $errors[] = $e->getMessage();
                }
            }
        }
        foreach (array_filter(array_map('trim', preg_split('/\R/', (string) ($_POST['image_urls'] ?? '')))) as $url) {
            if (preg_match('#^https://#i', $url)) {
                q('INSERT INTO product_images (product_id, path, sort_order) VALUES (?, ?, 999)', [$savedId, $url]);
            }
        }
        flash($errors ? 'Saved, but: ' . implode(' ', $errors) : 'Product saved.', $errors ? 'err' : 'ok');
        redirect('product.php?id=' . $savedId);
    } catch (ApiError $e) {
        $errors[] = $e->getMessage();
        $product = array_merge($product ?? ['images' => [], 'category_ids' => [], 'attributes' => []], $data);
    }
}

$p = $product ?? ['sku' => '', 'name' => '', 'url_key' => '', 'subtitle' => '', 'short_description' => '', 'description' => '', 'price' => '', 'mrp' => '',
    'qty' => 0, 'manage_stock' => 1, 'weight_grams' => 200, 'concern' => '', 'ingredient' => '', 'product_type' => '', 'size' => '', 'stars' => '4.5',
    'reviews_count' => '', 'bought_tag' => '', 'link' => '', 'status' => 1, 'sort_order' => 0, 'images' => [], 'category_ids' => [], 'attributes' => []];
$images = $id ? rows('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order, id', [$id]) : [];
$cats = catalog_categories(true);
$f = static fn($k) => e($p[$k] ?? '');

page_start($id ? $p['name'] : 'Add product', 'products.php');
?>
<div class="row"><h1><?= $id ? e($p['name']) : 'Add product' ?></h1><span class="spacer"></span><a href="products.php">← All products</a></div>
<?php foreach ($errors as $err): ?><div class="flash err"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
<div class="card"><h2>Basic details</h2><div class="grid">
  <div class="field"><label>Product name *</label><input name="name" value="<?= $f('name') ?>" required></div>
  <div class="field"><label>SKU * <span class="hint">unique product code</span></label><input name="sku" value="<?= $f('sku') ?>" required></div>
  <div class="field"><label>URL key <span class="hint">leave empty to create from name</span></label><input name="url_key" value="<?= $f('url_key') ?>"></div>
  <div class="field"><label>Selling price (₹) *</label><input name="price" type="number" step="0.01" min="0" value="<?= $f('price') ?>" required></div>
  <div class="field"><label>MRP (₹) <span class="hint">optional, for reference</span></label><input name="mrp" type="number" step="0.01" min="0" value="<?= $f('mrp') ?>"></div>
  <div class="field"><label>Stock quantity</label><input name="qty" type="number" value="<?= (int) $p['qty'] ?>"></div>
  <div class="field"><label>Weight (grams) <span class="hint">used by Shiprocket</span></label><input name="weight_grams" type="number" min="1" value="<?= $f('weight_grams') ?>"></div>
  <div class="field"><label>Sort order</label><input name="sort_order" type="number" value="<?= (int) $p['sort_order'] ?>"></div>
</div>
<div class="checks"><label><input type="checkbox" name="status" <?= $p['status'] ? 'checked' : '' ?>> Show on website</label>
<label><input type="checkbox" name="manage_stock" <?= $p['manage_stock'] ? 'checked' : '' ?>> Track stock (stop sales at 0)</label></div></div>

<div class="card"><h2>Categories</h2><div class="checks">
<?php foreach ($cats as $c): ?><label><input type="checkbox" name="categories[]" value="<?= (int) $c['id'] ?>" <?= in_array((int) $c['id'], $p['category_ids'], true) ? 'checked' : '' ?>> <?= e($c['name']) ?></label><?php endforeach; ?>
</div><div class="field" style="margin-top:10px"><label>New categories <span class="hint">comma separated, created automatically</span></label><input name="new_categories"></div>
<p class="hint">The main category is the first ticked one in this list.</p></div>

<div class="card"><h2>Description</h2>
  <div class="field"><label>Subtitle / one-line summary</label><input name="subtitle" value="<?= $f('subtitle') ?>"></div>
  <div class="field"><label>Short description</label><textarea name="short_description"><?= $f('short_description') ?></textarea></div>
  <div class="field"><label>Full description <span class="hint">HTML allowed</span></label><textarea name="description" style="min-height:160px"><?= $f('description') ?></textarea></div>
</div>

<div class="card"><h2>Filters & badges</h2><div class="grid">
  <div class="field"><label>Skin concern</label><input name="concern" value="<?= $f('concern') ?>" placeholder="Acne, Brightening…"></div>
  <div class="field"><label>Key ingredient</label><input name="ingredient" value="<?= $f('ingredient') ?>" placeholder="Niacinamide"></div>
  <div class="field"><label>Product type</label><input name="product_type" value="<?= $f('product_type') ?>" placeholder="Serum, Face Wash…"></div>
  <div class="field"><label>Size</label><input name="size" value="<?= $f('size') ?>" placeholder="30 ml"></div>
  <div class="field"><label>Star rating (0–5)</label><input name="stars" type="number" step="0.1" min="0" max="5" value="<?= $f('stars') ?>"></div>
  <div class="field"><label>Review count</label><input name="reviews_count" type="number" min="0" value="<?= $f('reviews_count') ?>"></div>
  <div class="field"><label>Badge text</label><input name="bought_tag" value="<?= $f('bought_tag') ?>" placeholder="196+ bought in past month"></div>
  <div class="field"><label>Custom page link <span class="hint">optional</span></label><input name="link" value="<?= $f('link') ?>" placeholder="vitamin_c_brightening_serum.php"></div>
</div>
<h2 style="margin-top:8px">Extra attributes</h2>
<?php $attrs = $p['attributes'] ?: []; $attrs[] = ['name' => '', 'value' => '']; $attrs[] = ['name' => '', 'value' => '']; foreach ($attrs as $a): ?>
<div class="row" style="margin-bottom:6px"><input name="attr_name[]" value="<?= e($a['name']) ?>" placeholder="Name (e.g. Skin type)" style="max-width:240px"><input name="attr_value[]" value="<?= e($a['value']) ?>" placeholder="Value (e.g. Oily)"></div>
<?php endforeach; ?></div>

<div class="card"><h2>Images</h2>
<?php if ($images): ?><div class="imgs" id="imgs"><?php foreach ($images as $i => $img): ?>
<figure data-id="<?= (int) $img['id'] ?>"><img src="<?= e(asset_url($img['path'])) ?>" alt=""><br>
<?= $i === 0 ? '<b>Main</b>' : '<button type="button" class="btn secondary small" onclick="makeMain(this)">Make main</button>' ?>
<button class="btn danger small" name="remove_image" value="<?= (int) $img['id'] ?>" formnovalidate onclick="return confirm('Remove this image?')">✕</button></figure>
<?php endforeach; ?></div><input type="hidden" name="image_order" id="image_order"><?php endif; ?>
<div class="field" style="margin-top:12px"><label>Upload images <span class="hint">you can pick several; max 8 MB each</span></label><input type="file" name="images[]" multiple accept="image/*"></div>
<div class="field"><label>Or image links <span class="hint">one https:// link per line</span></label><textarea name="image_urls" style="min-height:50px"></textarea></div>
</div>
<button class="btn">Save product</button>
</form>
<script>
function makeMain(btn){const fig=btn.closest('figure'),box=document.getElementById('imgs');box.prepend(fig);
document.getElementById('image_order').value=[...box.children].map(f=>f.dataset.id).join(',');btn.closest('form').submit();}
</script>
<?php page_end();
