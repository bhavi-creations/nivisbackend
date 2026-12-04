<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/admin-records.php';
require_once __DIR__ . '/includes/store-pricing.php';

$type = $_GET['type'] ?? '';
$entities = adminRecordTypes();
$details = [
    'product' => [
        'product_name' => 'Product name', 'sku' => 'SKU', 'price' => 'Original price / MRP',
        'discount_percent' => 'Discount', 'selling_price' => 'Selling price',
        'product_type' => 'Product type', 'status' => 'Status', 'visibility' => 'Visibility',
        'category_name' => 'Category', 'tax_class_name' => 'Tax class', 'group_name' => 'Attribute group',
        'manage_stock' => 'Manage stock', 'stock_status' => 'Stock status', 'quantity' => 'Quantity',
        'no_shipping' => 'No shipping', 'weight' => 'Weight (kg)', 'color' => 'Color', 'size' => 'Size',
        'description' => 'Description', 'url_key' => 'URL key', 'meta_title' => 'Meta title',
        'meta_description' => 'Meta description',
    ],
    'category' => [
        'category_name' => 'Category name', 'slug' => 'URL key', 'description' => 'Description',
        'parent_name' => 'Parent category', 'status' => 'Status', 'include_in_menu' => 'Include in menu',
        'show_products' => 'Show products', 'meta_title' => 'Meta title', 'meta_description' => 'Meta description',
    ],
    'collection' => ['collection_name' => 'Collection name', 'code' => 'Code'],
    'attribute' => [
        'attribute_name' => 'Attribute name', 'attribute_code' => 'Code', 'group_name' => 'Group',
        'attribute_type' => 'Type', 'is_required' => 'Required', 'is_filterable' => 'Filterable',
        'display_on_frontend' => 'Show on storefront', 'sort_order' => 'Sort order', 'options' => 'Options',
    ],
    'customer' => [
        'full_name' => 'Name', 'email' => 'Email', 'phone' => 'Phone', 'status' => 'Status',
        'customer_group' => 'Customer group', 'gender' => 'Gender', 'date_of_birth' => 'Date of birth',
        'email_verified_at' => 'Email verified', 'last_login_at' => 'Last sign-in',
    ],
    'order' => [
        'order_number' => 'Order number', 'customer_name' => 'Customer name', 'customer_email' => 'Email',
        'customer_phone' => 'Phone', 'order_status' => 'Order status', 'payment_method' => 'Payment method',
        'payment_status' => 'Payment status', 'shipment_status' => 'Shipment status',
        'billing_address' => 'Billing address', 'shipping_address' => 'Shipping address',
        'subtotal' => 'Subtotal', 'product_discount' => 'Product discount', 'coupon_code' => 'Coupon',
        'coupon_discount' => 'Coupon discount', 'shipping_amount' => 'Shipping charge',
        'shipping_discount' => 'Shipping discount', 'tax_amount' => 'Tax', 'grand_total' => 'Grand total',
        'currency' => 'Currency', 'awb_number' => 'AWB number', 'courier_name' => 'Courier',
        'tracking_url' => 'Tracking URL', 'customer_note' => 'Customer note', 'admin_note' => 'Admin note',
    ],
];

if (!is_string($type) || !isset($details[$type])) {
    adminRecordNotFound();
}

$entity = $entities[$type];
$id = adminRecordId($_GET['id'] ?? null);
$record = $id === false ? null : adminRecordFind($pdo, $type, $id);
if ($record === null) {
    adminRecordNotFound($entity['page']);
}

$images = [];
if ($type === 'product') {
    $originalPrice = storePaise($record['price']);
    $discount = storePaise($record['discount_percent']);
    $record['selling_price'] = storeMoney(productSellingPrice($originalPrice, $discount));
    $record['price'] = storeMoney($originalPrice);
    $record['discount_percent'] = storePercent($discount);
    $stmt = $pdo->prepare(
        'SELECT c.category_name, t.class_name AS tax_class_name, a.group_name
         FROM products p
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN product_tax_classes t ON t.id = p.tax_class_id
         LEFT JOIN attribute_groups a ON a.id = p.attribute_group_id
         WHERE p.id = ?'
    );
    $stmt->execute([$id]);
    $record += $stmt->fetch() ?: [];

    $stmt = $pdo->prepare('SELECT image_path FROM product_images WHERE product_id = ? ORDER BY sort_order, id');
    $stmt->execute([$id]);
    $images = $stmt->fetchAll(PDO::FETCH_COLUMN);
} elseif ($type === 'category') {
    if ($record['parent_id'] !== null) {
        $parent = adminRecordFind($pdo, 'category', (int) $record['parent_id']);
        $record['parent_name'] = $parent['category_name'] ?? '';
    }
    $images = $record['category_image'] ? [$record['category_image']] : [];
} elseif ($type === 'attribute') {
    $stmt = $pdo->prepare('SELECT option_label FROM attribute_options WHERE attribute_id = ? ORDER BY sort_order, id');
    $stmt->execute([$id]);
    $record['options'] = implode("\n", $stmt->fetchAll(PDO::FETCH_COLUMN));
} elseif ($type === 'order') {
    $shippingRegular = storePaise($record['shipping_amount']);
    $shippingPayable = max(0, $shippingRegular - storePaise($record['shipping_discount']));
    $shippingCurrency = $record['currency'];
    $shippingSetting = $pdo->query('SELECT show_regular_shipping_charge FROM store_settings WHERE id = 1')->fetchColumn();
    $shippingShowRegular = $shippingSetting === false || (bool) $shippingSetting;
    foreach (['billing_address', 'shipping_address'] as $field) {
        $address = json_decode((string) $record[$field], true);
        if (is_array($address)) {
            $lines = [];
            array_walk_recursive($address, static function ($value) use (&$lines): void {
                if (is_scalar($value) && $value !== '') {
                    $lines[] = (string) $value;
                }
            });
            $record[$field] = implode("\n", $lines);
        }
    }
}

$editUrl = in_array($type, ['product', 'category', 'collection', 'attribute'], true)
    ? adminRecordEditUrl($type, $id) : null;
$adminPageOverride = ['name' => $entity['name'] . ' Details', 'section' => $entity['section'], 'parent' => $entity['page']];
require __DIR__ . '/header.php';
?>
<section class="container-xl py-4">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
        <div>
            <a href="<?= headerEscape($entity['page']) ?>">Back to list</a>
            <h1 class="h3 mb-0 mt-2"><?= headerEscape($adminPage['name']) ?></h1>
        </div>
        <?php if ($editUrl !== null): ?>
            <a class="btn btn-dark" href="<?= headerEscape($editUrl) ?>">Edit <?= headerEscape($entity['name']) ?></a>
        <?php endif; ?>
    </div>
    <div class="card border-0 shadow-sm p-4">
        <?php if ($images): ?>
            <div class="d-flex flex-wrap gap-3 mb-4">
                <?php foreach ($images as $image): ?>
                    <img src="<?= headerEscape($image) ?>" alt="<?= headerEscape($entity['name']) ?> image"
                         class="rounded border object-fit-cover" width="108" height="108">
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <dl class="row gx-4 gy-3 mb-0">
            <?php foreach ($details[$type] + ['created_at' => 'Created'] as $field => $label): ?>
                <?php
                $value = $record[$field] ?? '';
                if ($field === 'description' && $type === 'product') {
                    $value = html_entity_decode(strip_tags((string) $value), ENT_QUOTES, 'UTF-8');
                }
                if ($field === 'status' && in_array($type, ['product', 'category'], true)) {
                    $value = (int) $value === 1 ? 'Active' : 'Inactive';
                } elseif (in_array($field, ['manage_stock', 'no_shipping', 'include_in_menu', 'show_products', 'is_required', 'is_filterable', 'display_on_frontend'], true)) {
                    $value = (int) $value === 1 ? 'Yes' : 'No';
                } elseif (in_array($field, ['product_type', 'visibility', 'stock_status', 'order_status', 'payment_status', 'shipment_status', 'attribute_type', 'status'], true)) {
                    $value = ucfirst(str_replace('_', ' ', (string) $value));
                }
                ?>
                <div class="col-sm-6 col-lg-4">
                    <dt><?= headerEscape($label) ?></dt>
                    <dd class="text-break mb-0">
                        <?php if ($type === 'order' && $field === 'shipping_amount'): ?>
                            <?php require __DIR__ . '/includes/shipping-price.php'; ?>
                        <?php else: ?>
                            <?= $value === '' ? '—' : nl2br(headerEscape($value)) ?>
                        <?php endif; ?>
                    </dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </div>
</section>
<?php require __DIR__ . '/footer.php'; ?>
