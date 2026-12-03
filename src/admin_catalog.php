<?php
declare(strict_types=1);

const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'];

function catalog_dir(): string
{
    return BACKEND_ROOT . '/public/assets/catalog';
}

/** Find a category by name/url key, creating it when missing. */
function category_ensure(string $name): int
{
    $name = trim($name);
    $key = slugify($name);
    $c = row('SELECT id FROM categories WHERE url_key = ? OR name = ?', [$key, $name]);
    if ($c) {
        return (int) $c['id'];
    }
    q('INSERT INTO categories (uuid, name, url_key) VALUES (?, ?, ?)', [uuid4(), $name, $key]);
    return (int) db()->lastInsertId();
}

function unique_url_key(string $wanted, ?int $exceptId = null): string
{
    $base = slugify($wanted) ?: 'product';
    $key = $base;
    $n = 2;
    while (row('SELECT id FROM products WHERE url_key = ?' . ($exceptId ? ' AND id <> ' . $exceptId : ''), [$key])) {
        $key = $base . '-' . $n++;
    }
    return $key;
}

/**
 * Create or update a product. $d uses the column names of the products table,
 * plus optional 'categories' (list of category ids or names; the first one is primary).
 */
function product_save(array $d, ?int $id = null): int
{
    $fields = ['sku', 'name', 'url_key', 'subtitle', 'short_description', 'description', 'price', 'mrp', 'qty', 'manage_stock',
        'weight_grams', 'concern', 'ingredient', 'product_type', 'size', 'stars', 'reviews_count', 'bought_tag', 'link', 'status', 'sort_order'];
    $d['sku'] = trim((string) ($d['sku'] ?? ''));
    $d['name'] = trim((string) ($d['name'] ?? ''));
    if ($d['sku'] === '' || $d['name'] === '') {
        throw new ApiError('SKU and product name are required.');
    }
    if (!is_numeric($d['price'] ?? null) || (float) $d['price'] < 0) {
        throw new ApiError('Enter a valid price for ' . $d['name'] . '.');
    }
    $dup = row('SELECT id FROM products WHERE sku = ?' . ($id ? ' AND id <> ' . (int) $id : ''), [$d['sku']]);
    if ($dup) {
        throw new ApiError('Another product already uses SKU ' . $d['sku'] . '.');
    }
    $d['url_key'] = unique_url_key(trim((string) ($d['url_key'] ?? '')) ?: $d['name'], $id);
    $nullable = static fn($v) => ($v === '' || $v === null) ? null : $v;
    $values = [];
    foreach ($fields as $f) {
        if (!array_key_exists($f, $d) && $id) {
            continue;
        }
        $v = $d[$f] ?? null;
        $v = match ($f) {
            'price' => round((float) $v, 2),
            'mrp', 'stars' => $nullable($v) === null ? null : (float) $v,
            'qty', 'sort_order' => (int) ($v ?? 0),
            'reviews_count' => $nullable($v) === null ? null : (int) $v,
            'weight_grams' => max(1, (int) ($v ?: 200)),
            'manage_stock', 'status' => $v === null ? 1 : (int) (bool) $v,
            default => $nullable(is_string($v) ? trim($v) : $v),
        };
        $values[$f] = $v;
    }
    if ($id) {
        $sets = implode(', ', array_map(static fn($f) => "$f = ?", array_keys($values)));
        q("UPDATE products SET $sets WHERE id = ?", [...array_values($values), $id]);
    } else {
        $values['uuid'] = uuid4();
        $cols = implode(', ', array_keys($values));
        $marks = implode(', ', array_fill(0, count($values), '?'));
        q("INSERT INTO products ($cols) VALUES ($marks)", array_values($values));
        $id = (int) db()->lastInsertId();
    }
    if (array_key_exists('categories', $d)) {
        q('DELETE FROM product_categories WHERE product_id = ?', [$id]);
        $first = true;
        foreach (array_unique(array_filter(array_map('strval', (array) $d['categories']), 'strlen')) as $c) {
            $cid = ctype_digit($c) && row('SELECT id FROM categories WHERE id = ?', [(int) $c]) ? (int) $c : category_ensure($c);
            q('INSERT IGNORE INTO product_categories (product_id, category_id, is_primary) VALUES (?, ?, ?)', [$id, $cid, $first ? 1 : 0]);
            $first = false;
        }
    }
    return $id;
}

/** Store an uploaded/local image file for a product and return its public path. */
function product_add_image_file(int $productId, string $tmpPath, string $originalName): string
{
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($ext, IMAGE_EXTENSIONS, true)) {
        throw new ApiError($originalName . ': only JPG, PNG, WEBP, GIF or AVIF images are allowed.');
    }
    if (@getimagesize($tmpPath) === false && $ext !== 'avif') {
        throw new ApiError($originalName . ' is not a valid image.');
    }
    if (filesize($tmpPath) > 8 * 1024 * 1024) {
        throw new ApiError($originalName . ' is larger than 8 MB.');
    }
    $dir = catalog_dir() . '/' . $productId;
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new ApiError('The image folder is not writable on the server.');
    }
    $name = (slugify(pathinfo($originalName, PATHINFO_FILENAME)) ?: 'image') . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
    $ok = is_uploaded_file($tmpPath) ? move_uploaded_file($tmpPath, "$dir/$name") : copy($tmpPath, "$dir/$name");
    if (!$ok) {
        throw new ApiError('Could not save ' . $originalName . '.');
    }
    $path = "/assets/catalog/$productId/$name";
    $next = (int) (row('SELECT COALESCE(MAX(sort_order), -1) + 1 n FROM product_images WHERE product_id = ?', [$productId])['n']);
    q('INSERT INTO product_images (product_id, path, sort_order) VALUES (?, ?, ?)', [$productId, $path, $next]);
    return $path;
}

function product_remove_image(int $imageId): void
{
    $img = row('SELECT * FROM product_images WHERE id = ?', [$imageId]);
    if (!$img) {
        return;
    }
    q('DELETE FROM product_images WHERE id = ?', [$imageId]);
    if (str_starts_with($img['path'], '/assets/catalog/')) {
        $file = BACKEND_ROOT . '/public' . $img['path'];
        if (is_file($file) && !row('SELECT id FROM product_images WHERE path = ?', [$img['path']])) {
            @unlink($file);
        }
    }
}
