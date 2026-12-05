<?php

require_once __DIR__ . '/includes/store-pricing.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

$sku = $_GET['sku'] ?? '';
if (!is_string($sku) || !mb_check_encoding($sku, 'UTF-8') || mb_strlen(trim($sku), 'UTF-8') > 120 || trim($sku) === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Enter a valid product SKU.']);
    exit;
}

require_once __DIR__ . '/includes/db.php';

$query = $pdo->prepare("SELECT sku, price, discount_percent FROM products
    WHERE sku = ? AND deleted_at IS NULL AND status = 1 AND visibility = 'catalog_search'");
$query->execute([trim($sku)]);
$product = $query->fetch();
if ($product === false) {
    http_response_code(404);
    echo json_encode(['error' => 'Product not found.']);
    exit;
}

$original = storePaise($product['price']);
$discount = storePaise($product['discount_percent']);
echo json_encode([
    'sku' => $product['sku'],
    'currency' => 'INR',
    'original_price' => $product['price'],
    'discount_percent' => $product['discount_percent'],
    'selling_price' => number_format(productSellingPrice($original, $discount) / 100, 2, '.', ''),
]);
