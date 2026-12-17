<?php

require_once __DIR__ . '/../includes/catalog-api.php';

catalogApiRun(static function (): array {
    require __DIR__ . '/../includes/db.php';

    $query = $pdo->query('SELECT id, category_name, slug, description, category_image,
        parent_id, include_in_menu, show_products
        FROM categories WHERE status = 1 AND deleted_at IS NULL
        ORDER BY sort_order, category_name, id');

    $categories = [];
    foreach ($query as $row) {
        $categories[] = [
            'id' => (string) $row['id'],
            'name' => $row['category_name'],
            'slug' => $row['slug'],
            'description' => $row['description'],
            'image_path' => catalogApiImagePath($row['category_image']),
            'parent_id' => $row['parent_id'] === null ? null : (string) $row['parent_id'],
            'include_in_menu' => (bool) $row['include_in_menu'],
            'show_products' => (bool) $row['show_products'],
        ];
    }
    return ['categories' => $categories];
});
