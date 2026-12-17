<?php

require_once __DIR__ . '/store-pricing.php';

const NIVIS_DATABASE_ERROR_JSON = true;

const CATALOG_PRODUCT_FIELDS = 'p.id, p.product_name, p.sku, p.url_key, p.price, p.discount_percent,
    p.manage_stock, p.stock_status, p.quantity, c.id AS category_id, c.category_name, c.slug AS category_slug';

const CATALOG_PUBLIC_PRODUCTS = "FROM products p
    JOIN categories c ON c.id = p.category_id AND c.status = 1 AND c.deleted_at IS NULL
    WHERE p.status = 1 AND p.visibility = 'catalog_search' AND p.deleted_at IS NULL";

const CATALOG_IMAGE_ORDER = 'is_primary DESC, sort_order ASC, id ASC';

function catalogApiRespond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
    exit;
}

function catalogApiRun(callable $load): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, OPTIONS');

    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($method === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
    if ($method !== 'GET') {
        header('Allow: GET, OPTIONS');
        catalogApiRespond(['error' => 'Method not allowed.'], 405);
    }

    try {
        catalogApiRespond($load());
    } catch (InvalidArgumentException $e) {
        catalogApiRespond(['error' => $e->getMessage()], 400);
    } catch (Throwable $e) {
        error_log('NIVIS catalog API error: ' . $e->getMessage());
        catalogApiRespond(['error' => 'Could not load the catalog.'], 500);
    }
}

function catalogApiText(string $key, int $maxLength): string
{
    $value = $_GET[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $maxLength) {
        throw new InvalidArgumentException("Enter a valid $key.");
    }
    return trim($value);
}

function catalogApiImagePath(?string $path): ?string
{
    if ($path === null || !preg_match('~^uploads/(?:products|categories)/[^/\\\\]+\.(?:jpe?g|png|webp)$~iD', $path)) {
        return null;
    }
    return dirname($path) . '/' . rawurlencode(basename($path));
}

function catalogApiProduct(array $product): array
{
    $selling = productSellingPrice(storePaise($product['price']), storePaise($product['discount_percent']));
    return [
        'id' => (string) $product['id'],
        'name' => $product['product_name'],
        'sku' => $product['sku'],
        'slug' => $product['url_key'],
        'currency' => 'INR',
        'original_price' => $product['price'],
        'discount_percent' => $product['discount_percent'],
        'selling_price' => number_format($selling / 100, 2, '.', ''),
        'in_stock' => $product['stock_status'] === 'in_stock'
            && (!(bool) $product['manage_stock'] || (int) $product['quantity'] > 0),
        'image_path' => catalogApiImagePath($product['image_path'] ?? null),
        'category' => [
            'id' => (string) $product['category_id'],
            'name' => $product['category_name'],
            'slug' => $product['category_slug'],
        ],
    ];
}

/** Plain-text excerpt of admin rich text for product cards, cut at a word boundary. */
function catalogApiExcerpt(string $html, int $maxLength = 160): string
{
    $text = html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/li|\/h[1-6])\b[^>]*>/i', ' ', $html) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    if (mb_strlen($text, 'UTF-8') <= $maxLength) {
        return $text;
    }
    $cut = mb_substr($text, 0, $maxLength, 'UTF-8');
    $space = mb_strrpos($cut, ' ', 0, 'UTF-8');
    return rtrim($space !== false && $space > $maxLength / 2 ? mb_substr($cut, 0, $space, 'UTF-8') : $cut, " ,.;:-") . '…';
}

/** Product weight in kg as a plain decimal string ("0.2"), or null when not set. */
function catalogApiWeight(mixed $weight): ?string
{
    if ($weight === null || !is_numeric($weight) || (float) $weight <= 0) {
        return null;
    }
    return rtrim(rtrim(number_format((float) $weight, 3, '.', ''), '0'), '.');
}
