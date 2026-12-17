<?php

require_once __DIR__ . '/../includes/catalog-api.php';
require_once __DIR__ . '/../includes/admin-rich-text.php';

catalogApiRun(static function (): array {
    $slug = catalogApiText('slug', 190);
    $sku = catalogApiText('sku', 120);
    if (($slug === '') === ($sku === '')) {
        throw new InvalidArgumentException('Provide either a product slug or a SKU.');
    }

    require __DIR__ . '/../includes/db.php';

    $field = $slug !== '' ? 'p.url_key' : 'p.sku';
    $query = $pdo->prepare('SELECT ' . CATALOG_PRODUCT_FIELDS . ',
        p.description, p.meta_title, p.meta_description, p.color, p.size, p.weight, p.product_type
        ' . CATALOG_PUBLIC_PRODUCTS . " AND $field = ? LIMIT 1");
    $query->execute([$slug !== '' ? $slug : $sku]);
    $row = $query->fetch();
    if ($row === false) {
        catalogApiRespond(['error' => 'Product not found.'], 404);
    }

    $gallery = $pdo->prepare('SELECT image_path FROM product_images WHERE product_id = ?
        ORDER BY ' . CATALOG_IMAGE_ORDER);
    $gallery->execute([$row['id']]);
    $images = [];
    foreach ($gallery->fetchAll(PDO::FETCH_COLUMN) as $path) {
        $image = catalogApiImagePath($path);
        if ($image !== null) {
            $images[] = $image;
        }
    }

    return ['product' => array_merge(catalogApiProduct($row), [
        'image_path' => $images[0] ?? null,
        'images' => $images,
        'description_html' => sanitizeAdminRichText($row['description'] ?? ''),
        'meta_title' => $row['meta_title'],
        'meta_description' => $row['meta_description'],
        'color' => $row['color'],
        'size' => $row['size'],
        'weight' => catalogApiWeight($row['weight'] ?? null),
        'product_type' => $row['product_type'],
    ])];
});
