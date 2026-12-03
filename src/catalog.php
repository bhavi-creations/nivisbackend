<?php
declare(strict_types=1);

/** All active categories keyed by id. */
function catalog_categories(bool $includeDisabled = false): array
{
    static $cache = [];
    $key = $includeDisabled ? 'all' : 'active';
    if (!isset($cache[$key])) {
        $cache[$key] = [];
        $sql = 'SELECT * FROM categories' . ($includeDisabled ? '' : ' WHERE status = 1') . ' ORDER BY sort_order, name';
        foreach (rows($sql) as $c) {
            $cache[$key][(int) $c['id']] = $c;
        }
    }
    return $cache[$key];
}

/** Raw product rows with images, categories and attributes attached. */
function catalog_products(bool $includeDisabled = false): array
{
    static $cache = [];
    $key = $includeDisabled ? 'all' : 'active';
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $products = [];
    $sql = 'SELECT * FROM products' . ($includeDisabled ? '' : ' WHERE status = 1') . ' ORDER BY sort_order, id';
    foreach (rows($sql) as $p) {
        $p['images'] = [];
        $p['category_ids'] = [];
        $p['primary_category_id'] = null;
        $p['attributes'] = [];
        $products[(int) $p['id']] = $p;
    }
    if ($products) {
        foreach (rows('SELECT product_id, path FROM product_images ORDER BY sort_order, id') as $img) {
            if (isset($products[(int) $img['product_id']])) {
                $products[(int) $img['product_id']]['images'][] = $img['path'];
            }
        }
        foreach (rows('SELECT product_id, category_id, is_primary FROM product_categories ORDER BY is_primary DESC, category_id') as $pc) {
            $pid = (int) $pc['product_id'];
            if (isset($products[$pid])) {
                $products[$pid]['category_ids'][] = (int) $pc['category_id'];
                if ($products[$pid]['primary_category_id'] === null) {
                    $products[$pid]['primary_category_id'] = (int) $pc['category_id'];
                }
            }
        }
        foreach (rows('SELECT product_id, code, name, value FROM product_attributes ORDER BY id') as $a) {
            if (isset($products[(int) $a['product_id']])) {
                $products[(int) $a['product_id']]['attributes'][] = $a;
            }
        }
    }
    return $cache[$key] = $products;
}

function category_gql(array $c, bool $withProducts = true): array
{
    $cats = catalog_categories();
    $parent = isset($c['parent_id'], $cats[(int) $c['parent_id']]) ? $cats[(int) $c['parent_id']] : null;
    $out = [
        '__scalar' => $c['name'],
        'id' => (int) $c['id'],
        'categoryId' => (int) $c['id'],
        'uuid' => $c['uuid'],
        'name' => $c['name'],
        'url_key' => $c['url_key'],
        'urlKey' => $c['url_key'],
        'description' => $c['description'],
        'parent_id' => $parent ? (int) $parent['id'] : null,
        'parentId' => $parent ? (int) $parent['id'] : null,
        'parent' => $parent ? category_gql($parent, false) : null,
        'url' => '/' . $c['url_key'],
    ];
    if ($withProducts) {
        $out['products'] = static function () use ($c): array {
            $items = [];
            foreach (catalog_products() as $p) {
                if (in_array((int) $c['id'], $p['category_ids'], true)) {
                    $items[] = product_gql($p, (int) $c['id']);
                }
            }
            return ['items' => $items, 'total' => count($items)];
        };
    }
    return $out;
}

/** A product in the EverShop-like shape, seen through one of its categories. */
function product_gql(array $p, ?int $categoryId = null): array
{
    $cats = catalog_categories();
    $categoryId ??= $p['primary_category_id'];
    $category = $categoryId !== null && isset($cats[$categoryId]) ? category_gql($cats[$categoryId], false) : null;
    $price = (float) $p['price'];
    $mrp = $p['mrp'] !== null && (float) $p['mrp'] > $price ? (float) $p['mrp'] : null;
    $images = array_map('asset_url', $p['images']);
    $primary = $images[0] ?? null;
    $secondary = $images[1] ?? $primary;

    $attributes = [];
    foreach (['concern' => 'Skin Concern', 'ingredient' => 'Ingredient', 'product_type' => 'Product Type', 'size' => 'Size'] as $code => $label) {
        if (!empty($p[$code])) {
            $attributes[] = ['attributeCode' => $code, 'attributeName' => $label, 'optionText' => $p[$code], 'optionId' => null];
        }
    }
    foreach ($p['attributes'] as $a) {
        $attributes[] = ['attributeCode' => $a['code'], 'attributeName' => $a['name'], 'optionText' => $a['value'], 'optionId' => null];
    }
    $priceText = '₹' . number_format($price, 2);
    $stars = $p['stars'] !== null ? (float) $p['stars'] : 4.0;
    $inStock = !$p['manage_stock'] || (int) $p['qty'] > 0;

    return [
        'id' => $p['sku'],
        'productId' => (int) $p['id'],
        'uuid' => $p['uuid'],
        'sku' => $p['sku'],
        'name' => $p['name'],
        'subtitle' => $p['subtitle'] ?: $p['short_description'],
        'shortDescription' => $p['short_description'],
        'description' => $p['description'] ?: $p['short_description'],
        'urlKey' => $p['url_key'],
        'url_key' => $p['url_key'],
        'url' => '/' . $p['url_key'],
        'link' => $p['link'] ?: null,
        'price' => [
            '__scalar' => $priceText,
            'regular' => money($price),
            'special' => money($price),
            'mrp' => $mrp !== null ? money($mrp) : null,
        ],
        'originalPrice' => '₹' . number_format($mrp ?? $price, 2),
        'image' => $primary ? ['url' => $primary, 'alt' => $p['name'], 'path' => $primary] : null,
        'gallery' => array_map(static fn($u) => ['url' => $u, 'alt' => $p['name']], $images),
        'primaryImage' => $primary,
        'secondaryImage' => $secondary,
        'imageUrl' => $primary,
        'attributeIndex' => $attributes,
        'category' => $category,
        'concern' => $p['concern'] ?: ($category['name'] ?? null),
        'ingredient' => $p['ingredient'],
        'ingredients' => $p['ingredient'],
        'type' => $p['product_type'],
        'size' => $p['size'],
        'stars' => str_repeat('★', (int) round($stars)) . str_repeat('☆', 5 - (int) round($stars)),
        'rating' => $stars,
        'reviewsCount' => $p['reviews_count'] ?? 0,
        'boughtTag' => $p['bought_tag'],
        'weight' => ['value' => (int) $p['weight_grams'], 'unit' => 'g'],
        'inventory' => ['isInStock' => $inStock, 'qty' => (int) $p['qty']],
        'stock' => ['__scalar' => $inStock ? 'in_stock' : 'out_of_stock', 'qty' => (int) $p['qty']],
        'status' => (int) $p['status'],
    ];
}

/** One row per (product, category) pair, as the storefront expects. */
function products_listing(array $filters): array
{
    $page = 1;
    $limit = null;
    $categoryFilter = null;
    $keyword = null;
    foreach ($filters as $f) {
        if (!is_array($f)) {
            continue;
        }
        $key = strtolower((string) ($f['key'] ?? ''));
        $value = (string) ($f['value'] ?? '');
        if ($key === 'page') {
            $page = max(1, (int) $value);
        } elseif ($key === 'limit') {
            $limit = max(1, min(500, (int) $value));
        } elseif ($key === 'category' || $key === 'cat') {
            $categoryFilter = $value;
        } elseif ($key === 'keyword' || $key === 'name' || $key === 'q') {
            $keyword = strtolower($value);
        }
    }

    $cats = catalog_categories();
    $catIds = null;
    if ($categoryFilter !== null && $categoryFilter !== '') {
        $catIds = [];
        foreach (preg_split('/\s*,\s*/', $categoryFilter) as $needle) {
            foreach ($cats as $c) {
                if ((string) $c['id'] === $needle || strcasecmp($c['url_key'], $needle) === 0 || slugify($c['name']) === slugify($needle)) {
                    $catIds[] = (int) $c['id'];
                }
            }
        }
    }

    $rows = [];
    foreach (catalog_products() as $p) {
        if ($keyword !== null && $keyword !== '' && !str_contains(strtolower($p['name'] . ' ' . $p['sku'] . ' ' . $p['url_key']), $keyword)) {
            continue;
        }
        $pCats = $p['category_ids'] ?: [null];
        foreach ($pCats as $cid) {
            if ($catIds !== null && !in_array($cid, $catIds, true)) {
                continue;
            }
            $rows[] = [$p, $cid];
        }
    }
    $total = count($rows);
    if ($limit !== null) {
        $rows = array_slice($rows, ($page - 1) * $limit, $limit);
    }
    return [
        'items' => array_map(static fn($r) => product_gql($r[0], $r[1]), $rows),
        'total' => $total,
        'currentPage' => $page,
        'currentFilters' => $filters,
    ];
}

function find_product_by_sku(string $sku): ?array
{
    $needle = strtolower(trim($sku));
    foreach (catalog_products() as $p) {
        if (strtolower($p['sku']) === $needle || strtolower($p['url_key']) === $needle || (string) $p['id'] === $needle || strtolower($p['uuid']) === $needle) {
            return $p;
        }
    }
    return null;
}

function products_by_category_slug(string $slug): array
{
    $slug = slugify($slug);
    $out = [];
    foreach (catalog_categories() as $c) {
        if ($c['url_key'] !== $slug && slugify($c['name']) !== $slug) {
            continue;
        }
        foreach (catalog_products() as $p) {
            if (in_array((int) $c['id'], $p['category_ids'], true)) {
                $out[] = product_gql($p, (int) $c['id']);
            }
        }
    }
    return $out;
}
