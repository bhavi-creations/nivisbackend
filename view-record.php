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
        'full_name' => 'Name', 'email' => 'Email', 'phone' => 'Mobile number', 'status' => 'Status',
        'address_line' => 'Address', 'city' => 'City', 'state' => 'State', 'postcode' => 'PIN code',
        'customer_group' => 'Customer group', 'gender' => 'Gender', 'date_of_birth' => 'Date of birth',
        'email_verified_at' => 'Email verified', 'last_login_at' => 'Last sign-in',
    ],
    'order' => [
        'order_number' => 'Order number', 'customer_name' => 'Customer name', 'customer_email' => 'Email',
        'customer_phone' => 'Phone', 'order_status' => 'Order status', 'payment_method' => 'Payment method',
        'payment_status' => 'Payment status', 'shipment_status' => 'Shipment status',
        'billing_address' => 'Billing address', 'shipping_address' => 'Shipping address',
        'subtotal' => 'Subtotal after product discounts', 'product_discount' => 'Product discount', 'coupon_code' => 'Coupon',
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
$orderItems = [];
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
    $stmt = $pdo->prepare('SELECT product_name, sku, quantity, original_price, unit_price, line_total
        FROM order_items WHERE order_id = ? ORDER BY id');
    $stmt->execute([$id]);
    $orderItems = $stmt->fetchAll();

    $shippingPayable = storePaise($record['shipping_amount']);
    $shippingRegular = $shippingPayable + storePaise($record['shipping_discount']);
    $shippingCurrency = $record['currency'];
    $shippingSetting = $pdo->query('SELECT show_regular_shipping_charge FROM store_settings WHERE id = 1')->fetchColumn();
    $shippingShowRegular = $shippingSetting === false || (bool) $shippingSetting;
    $record['payment_method'] = adminOrderPaymentLabel($record['payment_method']);
    foreach (['subtotal', 'product_discount', 'coupon_discount', 'shipping_discount', 'tax_amount', 'grand_total'] as $field) {
        $record[$field] = storeMoney(storePaise($record[$field]), $record['currency']);
    }
    foreach (['billing_address', 'shipping_address'] as $field) {
        $address = json_decode((string) $record[$field], true);
        if (is_array($address)) {
            if (isset($address['address_1'])) {
                $address['state'] = ($address['state_name'] ?? '') ?: ($address['state'] ?? '');
                if (($address['country'] ?? '') === 'IN') {
                    $address['country'] = 'India';
                }
                unset($address['state_name']);
            }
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
$productOrigins = [
    'dashboard' => ['dashboard.php#recentProductsTitle', 'Back to dashboard'],
    'discounts' => ['discounts.php', 'Back to discounts'],
];
$origin = $_GET['from'] ?? '';
$backUrl = $entity['page'];
$backLabel = match ($type) {
    'customer' => 'Back to customer signups',
    'order' => 'Back to orders',
    default => 'Back to list',
};
if ($type === 'product' && is_string($origin) && isset($productOrigins[$origin])) {
    [$backUrl, $backLabel] = $productOrigins[$origin];
}
$fields = $details[$type] + ['created_at' => 'Created'];
$wideFields = array_flip(['description', 'meta_description', 'options', 'address_line', 'billing_address',
    'shipping_address', 'customer_note', 'admin_note']);
$fields = array_diff_key($fields, $wideFields) + array_intersect_key($fields, $wideFields);
$adminPageOverride = ['name' => $entity['name'] . ' Details', 'section' => $entity['section'], 'parent' => $entity['page']];
require __DIR__ . '/header.php';
?>
<section class="admin-record" aria-labelledby="recordTitle">
    <header class="admin-record-header">
        <div>
            <a class="admin-record-back" href="<?= headerEscape($backUrl) ?>">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> <?= headerEscape($backLabel) ?>
            </a>
            <h1 id="recordTitle"><?= headerEscape($adminPage['name']) ?></h1>
        </div>
        <?php if ($editUrl !== null): ?>
            <a class="admin-primary-button" href="<?= headerEscape($editUrl) ?>">Edit <?= headerEscape($entity['name']) ?></a>
        <?php endif; ?>
    </header>
    <div class="admin-record-panel">
        <?php if ($type === 'order'): ?>
            <section aria-labelledby="orderedItemsTitle" class="mb-4">
                <h2 class="h5 mb-3" id="orderedItemsTitle">Ordered items</h2>
                <?php if ($orderItems === []): ?>
                    <p class="text-muted mb-0">No saved items for this order.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">Product</th><th scope="col">SKU</th><th scope="col">Qty</th>
                                    <th scope="col" class="text-end">MRP</th><th scope="col" class="text-end">Unit price</th>
                                    <th scope="col" class="text-end">Line total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orderItems as $item): ?>
                                    <tr>
                                        <th scope="row"><?= headerEscape($item['product_name']) ?></th>
                                        <td><?= headerEscape($item['sku']) ?></td>
                                        <td><?= (int) $item['quantity'] ?></td>
                                        <?php foreach (['original_price', 'unit_price', 'line_total'] as $amount): ?>
                                            <td class="text-end text-nowrap"><?= headerEscape(storeMoney(storePaise($item[$amount]), $record['currency'])) ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
        <?php if ($images): ?>
            <div class="admin-record-gallery" style="--gallery-image-count: <?= count($images) ?>"
                 role="group" aria-label="<?= headerEscape($entity['name']) ?> images">
                <?php foreach ($images as $index => $image): ?>
                    <img src="<?= headerEscape($image) ?>" alt="<?= headerEscape($entity['name']) ?> image <?= $index + 1 ?>"
                         width="128" height="128">
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <dl class="admin-record-fields">
            <?php foreach ($fields as $field => $label): ?>
                <?php
                $value = $record[$field] ?? '';
                if ($field === 'description' && $type === 'product') {
                    $paragraphs = preg_replace('~<(?:br\b[^>]*|/(?:p|li|h[1-6]|blockquote|tr))>~i', "\n", (string) $value);
                    $value = trim(html_entity_decode(strip_tags($paragraphs), ENT_QUOTES, 'UTF-8'));
                }
                if ($field === 'status' && in_array($type, ['product', 'category'], true)) {
                    $value = (int) $value === 1 ? 'Active' : 'Inactive';
                } elseif (in_array($field, ['manage_stock', 'no_shipping', 'include_in_menu', 'show_products', 'is_required', 'is_filterable', 'display_on_frontend'], true)) {
                    $value = (int) $value === 1 ? 'Yes' : 'No';
                } elseif (in_array($field, ['product_type', 'visibility', 'stock_status', 'order_status', 'payment_status', 'shipment_status', 'attribute_type', 'status'], true)) {
                    $value = ucfirst(str_replace('_', ' ', (string) $value));
                }
                $fieldLayout = match (true) {
                    $field === 'sku' => 'admin-record-field-sku',
                    isset($wideFields[$field]) => 'admin-record-field-wide',
                    default => '',
                };
                ?>
                <div<?= $fieldLayout !== '' ? ' class="' . $fieldLayout . '"' : '' ?>>
                    <dt><?= headerEscape($label) ?></dt>
                    <dd>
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
