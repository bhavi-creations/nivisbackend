<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/admin-records.php';
require_once __DIR__ . '/includes/catalog-post.php';
require_once __DIR__ . '/includes/store-pricing.php';

$type = $_GET['type'] ?? '';
$savePages = [
    'product' => 'save-product.php',
    'category' => 'save-category.php',
    'attribute' => 'save-attribute.php',
    'coupon' => 'save-coupon.php',
    'collection' => 'edit-record.php?type=collection',
    'widget' => 'edit-record.php?type=widget',
];
if (!is_string($type) || !isset($savePages[$type])) {
    adminRecordNotFound();
}

$entity = adminRecordTypes()[$type];
$id = isset($_GET['id']) ? adminRecordId($_GET['id']) : null;
$canCreate = in_array($type, ['collection', 'widget'], true);
if ($id === false || ($id === null && !$canCreate)) {
    adminRecordNotFound($entity['page']);
}

$formAction = $savePages[$type];
if ($id !== null && ($canCreate || $type === 'product')) {
    $formAction .= ($canCreate ? '&' : '?') . 'id=' . $id;
}
$record = $id === null ? [] : adminRecordFind($pdo, $type, $id);
if ($record === null) {
    adminRecordNotFound($entity['page']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canCreate) {
        header('Allow: GET');
        http_response_code(405);
        exit('Method not allowed.');
    }
    requireCatalogPost();
    $returnPage = $formAction;

    try {
        if ($type === 'collection') {
            $name = catalogPostText($_POST, 'collection_name', 'collection name', 255);
            $code = catalogPostText($_POST, 'code', 'collection code', 150);
            if ($name === '' || $code === '') {
                throw new InvalidArgumentException('Enter a collection name and code.');
            }
            $sql = $id === null
                ? 'INSERT INTO collections (collection_name, code) VALUES (?, ?)'
                : 'UPDATE collections SET collection_name = ?, code = ? WHERE id = ? AND deleted_at IS NULL';
            $values = [$name, $code];
        } else {
            $name = catalogPostText($_POST, 'name', 'widget name', 255);
            $widgetType = catalogPostText($_POST, 'type', 'widget type', 100);
            $status = catalogPostChoice($_POST, 'status', 'status', ['active', 'inactive']);
            $sortOrder = catalogPostInteger($_POST['sort_order'] ?? '0', 'sort order');
            $settings = catalogPostText($_POST, 'settings', 'settings', 50000);
            if ($name === '' || $widgetType === '') {
                throw new InvalidArgumentException('Enter a widget name and type.');
            }
            if ($settings !== '') {
                json_decode($settings, false, 512, JSON_THROW_ON_ERROR);
            }
            $sql = $id === null
                ? 'INSERT INTO widgets (name, type, status, sort_order, settings) VALUES (?, ?, ?, ?, ?)'
                : 'UPDATE widgets SET name = ?, type = ?, status = ?, sort_order = ?, settings = ? WHERE id = ?';
            $values = [$name, $widgetType, $status, $sortOrder, $settings === '' ? null : $settings];
        }

        if ($id !== null) {
            $pdo->beginTransaction();
            if (adminRecordFind($pdo, $type, $id, true) === null) {
                $pdo->rollBack();
                adminRecordNotFound($entity['page']);
            }
            $values[] = $id;
        }
        $pdo->prepare($sql)->execute($values);
        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
        $message = $entity['name'] . ($id === null ? ' created.' : ' updated.');
        if ($type === 'widget') {
            catalogReturn($entity['page'], 'widget_message', $message);
        }
        catalogReturn($entity['page'], 'success', $message);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $message = 'Could not save the ' . strtolower($entity['name']) . '. Try again.';
        if ($e instanceof InvalidArgumentException) {
            $message = $e->getMessage();
        } elseif ($e instanceof JsonException) {
            $message = 'Enter valid JSON for the widget settings.';
        } elseif ($e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062 && $type === 'collection') {
            $message = 'That collection code is already in use.';
        } else {
            error_log($e->getMessage());
        }
        catalogReturn($returnPage, 'error', $message);
    }
}

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$statusOptions = ['1' => 'Active', '0' => 'Inactive'];
$yesNo = ['1' => 'Yes', '0' => 'No'];
$images = [];
$couponConditions = [];
$couponGroups = [];
$assignedGroups = [];
$formAttributes = '';

switch ($type) {
    case 'product':
        $loadStorePricing = true;
        $previewProduct = $record;
        $stmt = $pdo->prepare('SELECT id, category_name FROM categories WHERE deleted_at IS NULL OR id = ? ORDER BY category_name');
        $stmt->execute([$record['category_id']]);
        $categories = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $taxClasses = $pdo->query('SELECT id, class_name FROM product_tax_classes ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
        $groups = $pdo->query('SELECT id, group_name FROM attribute_groups ORDER BY group_name')->fetchAll(PDO::FETCH_KEY_PAIR);
        $stmt = $pdo->prepare('SELECT image_path FROM product_images WHERE product_id = ? ORDER BY sort_order, id');
        $stmt->execute([$id]);
        $images = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $fields = [
            'product_name' => ['Product name', 'text', 255], 'sku' => ['SKU', 'text', 120],
            'price' => ['Price / MRP', 'number', '0.01'], 'discount_percent' => ['Discount (%)', 'number', '0.01'],
            'category_id' => ['Category', 'select', $categories],
            'tax_class_id' => ['Tax class', 'select', $taxClasses], 'attribute_group_id' => ['Attribute group', 'select', $groups],
            'status' => ['Status', 'select', $statusOptions],
            'visibility' => ['Visibility', 'select', ['catalog_search' => 'Catalog and search', 'hidden' => 'Hidden']],
            'manage_stock' => ['Manage stock', 'select', $yesNo],
            'stock_status' => ['Stock status', 'select', ['in_stock' => 'In stock', 'out_of_stock' => 'Out of stock']],
            'quantity' => ['Quantity', 'number', '1'], 'no_shipping' => ['No shipping', 'select', $yesNo],
            'weight' => ['Weight (kg)', 'number', '0.001'], 'color' => ['Color', 'text', 50], 'size' => ['Size', 'text', 50],
            'description' => ['Description (HTML supported)', 'textarea', 500000],
            'url_key' => ['URL key', 'text', 190], 'meta_title' => ['Meta title', 'text', 255],
            'meta_description' => ['Meta description', 'textarea', 5000],
        ];
        $required = ['product_name', 'sku', 'price', 'discount_percent', 'category_id', 'tax_class_id', 'attribute_group_id', 'url_key', 'meta_title'];
        $formAttributes = 'multipart/form-data';
        break;

    case 'category':
        $stmt = $pdo->prepare(
            'SELECT id, category_name FROM categories WHERE id <> ? AND deleted_at IS NULL
             AND (status = 1 OR id = ?) ORDER BY category_name'
        );
        $stmt->execute([$id, $record['parent_id']]);
        $parents = ['' => 'No parent'] + $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $fields = [
            'category_name' => ['Category name', 'text', 255], 'slug' => ['URL key', 'text', 255],
            'parent_id' => ['Parent category', 'select', $parents], 'status' => ['Status', 'select', $statusOptions],
            'include_in_menu' => ['Include in menu', 'select', $yesNo], 'show_products' => ['Show products', 'select', $yesNo],
            'description' => ['Description', 'textarea', 60000], 'meta_title' => ['Meta title', 'text', 255],
            'meta_description' => ['Meta description', 'textarea', 60000],
        ];
        $required = ['category_name', 'slug', 'meta_title', 'meta_description'];
        $images = $record['category_image'] ? [$record['category_image']] : [];
        $formAttributes = 'multipart/form-data';
        break;

    case 'attribute':
        $stmt = $pdo->prepare('SELECT option_label FROM attribute_options WHERE attribute_id = ? ORDER BY sort_order, id');
        $stmt->execute([$id]);
        $record['option_list'] = implode("\n", $stmt->fetchAll(PDO::FETCH_COLUMN));
        $types = [
            'select' => 'Select', 'multiselect' => 'Multiple select', 'text' => 'Text', 'textarea' => 'Long text',
            'number' => 'Number', 'boolean' => 'Yes or no', 'date' => 'Date',
        ];
        $fields = [
            'attribute_name' => ['Attribute name', 'text', 255], 'attribute_code' => ['Code', 'text', 150],
            'group_name' => ['Group', 'text', 150], 'attribute_type' => ['Type', 'select', $types],
            'is_required' => ['Required', 'select', $yesNo], 'is_filterable' => ['Filterable', 'select', $yesNo],
            'display_on_frontend' => ['Show on storefront', 'select', $yesNo], 'sort_order' => ['Sort order', 'number', '1'],
            'option_list' => ['Select options, one per line', 'textarea', 50000],
        ];
        $required = ['attribute_name', 'attribute_code', 'group_name', 'sort_order'];
        break;

    case 'coupon':
        $stmt = $pdo->prepare(
            'SELECT condition_key AS `key`, condition_operator AS operator, condition_value AS value, minimum_quantity
             FROM coupon_product_conditions WHERE coupon_id = ? ORDER BY id'
        );
        $stmt->execute([$id]);
        $couponConditions = $stmt->fetchAll();
        $stmt = $pdo->prepare('SELECT customer_group_id FROM coupon_customer_groups WHERE coupon_id = ?');
        $stmt->execute([$id]);
        $assignedGroups = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $couponGroups = $pdo->query('SELECT id, group_name FROM customer_groups ORDER BY group_name')->fetchAll(PDO::FETCH_KEY_PAIR);
        $stmt = $pdo->prepare('SELECT customer_email FROM coupon_customer_emails WHERE coupon_id = ? ORDER BY id');
        $stmt->execute([$id]);
        $record['customer_email_list'] = implode("\n", $stmt->fetchAll(PDO::FETCH_COLUMN));
        $fields = [
            'coupon_code' => ['Coupon code', 'text', 50], 'status' => ['Status', 'select', $statusOptions],
            'description' => ['Description', 'textarea', 10000],
            'discount_type' => ['Discount type', 'select', [
                'fixed_order' => 'Fixed amount off order', 'percentage_order' => 'Percentage off order',
                'fixed_product' => 'Fixed amount off product', 'percentage_product' => 'Percentage off product',
                'buy_x_get_y' => 'Buy X Get Y',
            ]],
            'discount_amount' => ['Discount amount', 'number', '0.01'], 'free_shipping' => ['Free shipping', 'select', $yesNo],
            'start_date' => ['Start date', 'date', null], 'end_date' => ['End date', 'date', null],
            'minimum_purchase_amount' => ['Minimum purchase amount', 'number', '0.01'],
            'minimum_purchase_quantity' => ['Minimum purchase quantity', 'number', '1'],
            'customer_purchase' => ['Minimum previous orders', 'number', '1'],
            'buy_quantity' => ['Buy quantity', 'number', '1'], 'get_quantity' => ['Reward quantity', 'number', '1'],
            'reward_product_id' => ['Reward product ID', 'number', '1'],
            'customer_email_list' => ['Customer email restrictions, one per line', 'textarea', 50000],
        ];
        $required = ['coupon_code', 'description'];
        break;

    case 'collection':
        $fields = ['collection_name' => ['Collection name', 'text', 255], 'code' => ['Code', 'text', 150]];
        $required = ['collection_name', 'code'];
        break;

    case 'widget':
        $record += ['status' => 'active', 'sort_order' => 0];
        $fields = [
            'name' => ['Widget name', 'text', 255], 'type' => ['Widget type', 'text', 100],
            'status' => ['Status', 'select', ['active' => 'Active', 'inactive' => 'Inactive']],
            'sort_order' => ['Sort order', 'number', '1'], 'settings' => ['Settings (JSON)', 'textarea', 50000],
        ];
        $required = ['name', 'type', 'sort_order'];
        break;
}

$adminPageOverride = [
    'name' => ($id === null ? 'New ' : 'Edit ') . $entity['name'],
    'section' => $entity['section'],
    'parent' => $entity['page'],
];
require __DIR__ . '/header.php';
?>
<section class="container-xl py-4">
    <a href="<?= headerEscape($entity['page']) ?>">Back to list</a>
    <h1 class="h3 mt-2 mb-4"><?= headerEscape($adminPage['name']) ?></h1>
    <?php require __DIR__ . '/includes/catalog-flash.php'; ?>
    <form method="post" action="<?= headerEscape($formAction) ?>" class="card border-0 shadow-sm p-4"
          <?= $formAttributes !== '' ? 'enctype="multipart/form-data"' : '' ?>>
        <input type="hidden" name="csrf_token" value="<?= headerEscape($_SESSION['csrf_token']) ?>">
        <?php if ($id !== null): ?>
            <input type="hidden" name="id" value="<?= $id ?>">
        <?php endif; ?>
        <?php if ($type === 'product'): ?>
            <input type="hidden" name="original_discount_percent" value="<?= headerEscape($record['discount_percent']) ?>">
        <?php endif; ?>
        <div class="row g-3">
            <?php foreach ($fields as $field => [$label, $inputType, $setting]): ?>
                <?php
                $value = (string) ($record[$field] ?? '');
                $requiredAttr = in_array($field, $required, true) ? 'required' : '';
                ?>
                <div class="<?= $inputType === 'textarea' ? 'col-12' : 'col-md-6' ?>">
                    <label for="field-<?= $field ?>" class="form-label"><?= headerEscape($label) ?></label>
                    <?php if ($inputType === 'select'): ?>
                        <select class="form-select" id="field-<?= $field ?>" name="<?= $field ?>" <?= $requiredAttr ?>>
                            <?php foreach ($setting as $key => $option): ?>
                                <option value="<?= headerEscape($key) ?>" <?= (string) $key === $value ? 'selected' : '' ?>>
                                    <?= headerEscape($option) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php elseif ($inputType === 'textarea'): ?>
                        <textarea class="form-control" id="field-<?= $field ?>" name="<?= $field ?>" rows="4"
                                  maxlength="<?= $setting ?>" <?= $requiredAttr ?>><?= headerEscape($value) ?></textarea>
                    <?php else: ?>
                        <input class="form-control" id="field-<?= $field ?>" name="<?= $field ?>" type="<?= $inputType ?>"
                               value="<?= headerEscape($value) ?>" <?= $requiredAttr ?>
                               <?php if ($inputType === 'number'): ?>min="0" step="<?= headerEscape($setting) ?>"
                                   <?php if ($field === 'discount_percent'): ?>max="100"<?php endif; ?>
                                   <?php if ($field === 'price'): ?>max="9999999999.99"<?php endif; ?>
                               <?php elseif ($inputType === 'text'): ?>maxlength="<?= $setting ?>"<?php endif; ?>>
                    <?php endif; ?>
                </div>
                <?php if ($type === 'product' && $field === 'discount_percent'): ?>
                    <div class="col-12"><?php require __DIR__ . '/includes/product-price-preview.php'; ?></div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <?php if ($type === 'product' || $type === 'category'): ?>
            <div class="mt-4">
                <?php if ($images): ?>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <?php foreach ($images as $image): ?>
                            <img src="<?= headerEscape($image) ?>" alt="<?= headerEscape($entity['name']) ?> image"
                                 class="rounded border object-fit-cover" width="80" height="80">
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($type === 'product'): ?>
                    <label for="record-images" class="form-label">Add product images</label>
                    <input class="form-control" id="record-images" type="file" name="product_images[]" multiple
                           accept="image/jpeg,image/png,image/webp">
                    <p class="form-text mb-0">Add up to 10 images per save.</p>
                    <div class="form-check mt-3">
                        <input class="form-check-input" id="record-replace" type="checkbox" name="replace_images" value="1">
                        <label class="form-check-label" for="record-replace">Replace the gallery with the selected images</label>
                    </div>
                <?php else: ?>
                    <label for="record-images" class="form-label"><?= $images ? 'Replace category image' : 'Category image' ?></label>
                    <input class="form-control" id="record-images" type="file" name="category_image"
                           accept="image/jpeg,image/png,image/webp">
                <?php endif; ?>
            </div>
        <?php elseif ($type === 'coupon'): ?>
            <?php require __DIR__ . '/includes/coupon-edit-fields.php'; ?>
        <?php endif; ?>
        <div class="d-flex justify-content-end flex-wrap gap-2 mt-4">
            <a href="<?= headerEscape($entity['page']) ?>" class="btn btn-outline-secondary">Cancel</a>
            <button class="btn btn-dark" type="submit"><?= $id === null ? 'Create ' . headerEscape($entity['name']) : 'Save changes' ?></button>
        </div>
    </form>
</section>
<?php require __DIR__ . '/footer.php'; ?>
