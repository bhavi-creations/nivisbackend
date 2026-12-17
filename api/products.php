<?php

require_once __DIR__ . '/../includes/catalog-api.php';

catalogApiRun(static function (): array {
    $maxLimit = 100;
    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => intdiv(PHP_INT_MAX, $maxLimit)],
    ]);
    $limit = filter_var($_GET['limit'] ?? 24, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => $maxLimit],
    ]);
    if ($page === false || $limit === false) {
        throw new InvalidArgumentException('Use a positive page number and a limit between 1 and 100.');
    }

    $category = catalogApiText('category', 255);
    $search = catalogApiText('q', 120);
    $where = CATALOG_PUBLIC_PRODUCTS;
    $params = [];
    if ($category !== '') {
        $where .= ' AND c.slug = :category AND c.show_products = 1';
        $params[':category'] = $category;
    }
    if ($search !== '') {
        $where .= " AND (p.product_name LIKE :name ESCAPE '!' OR p.sku LIKE :sku ESCAPE '!')";
        $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $params[':name'] = $pattern;
        $params[':sku'] = $pattern;
    }

    require __DIR__ . '/../includes/db.php';

    $query = $pdo->prepare('SELECT ' . CATALOG_PRODUCT_FIELDS . ', p.description, p.size, p.color, p.weight,
        (SELECT image_path FROM product_images WHERE product_id = p.id
            ORDER BY ' . CATALOG_IMAGE_ORDER . ' LIMIT 1) AS image_path
        ' . $where . '
        ORDER BY p.id DESC LIMIT :limit OFFSET :offset');
    foreach ($params as $key => $value) {
        $query->bindValue($key, $value, PDO::PARAM_STR);
    }
    $query->bindValue(':limit', $limit + 1, PDO::PARAM_INT);
    $query->bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
    $query->execute();
    $rows = $query->fetchAll();
    $hasMore = count($rows) > $limit;
    $rows = array_slice($rows, 0, $limit);

    // Every gallery image for this page's products, in one query, so listings
    // (e.g. the home spotlight cards) can slide through them.
    $galleries = [];
    if ($rows !== []) {
        $ids = array_map(static fn(array $row): int => (int) $row['id'], $rows);
        $gallery = $pdo->prepare('SELECT product_id, image_path FROM product_images
            WHERE product_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
            ORDER BY product_id, ' . CATALOG_IMAGE_ORDER);
        $gallery->execute($ids);
        foreach ($gallery->fetchAll() as $image) {
            $path = catalogApiImagePath($image['image_path']);
            if ($path !== null) {
                $galleries[(int) $image['product_id']][] = $path;
            }
        }
    }

    return [
        'products' => array_map(static function (array $row) use ($galleries): array {
            $product = catalogApiProduct($row);
            $images = $galleries[(int) $row['id']] ?? [];
            $product['images'] = $images !== [] ? $images : array_values(array_filter([$product['image_path']]));
            // Card details: a plain-text description excerpt, and size / colour when set.
            $product['short_description'] = catalogApiExcerpt($row['description'] ?? '');
            $product['size'] = $row['size'] !== null && trim($row['size']) !== '' ? trim($row['size']) : null;
            $product['color'] = $row['color'] !== null && trim($row['color']) !== '' ? trim($row['color']) : null;
            $product['weight'] = catalogApiWeight($row['weight'] ?? null);
            return $product;
        }, $rows),
        'pagination' => ['page' => $page, 'limit' => $limit, 'has_more' => $hasMore],
    ];
});
