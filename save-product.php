<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/catalog-post.php';
require_once __DIR__ . '/includes/admin-records.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $oversizedEdit = adminRecordId($_GET['id'] ?? null);
    $formPage = $oversizedEdit === false ? 'new-product.php' : adminRecordEditUrl('product', $oversizedEdit);
    catalogReturn($formPage, 'error', 'The product form exceeds the server upload limit.');
}
requireCatalogPost();

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/admin-rich-text.php';
require_once __DIR__ . '/includes/store-pricing.php';

$uploadedPaths = [];
$input = $_POST;
$checkbox = ['0', '1'];
$editId = isset($input['id']) ? adminRecordId($input['id']) : null;
if ($editId === false) {
    adminRecordNotFound('products.php');
}
$formPage = $editId === null ? 'new-product.php' : adminRecordEditUrl('product', $editId);

try {
    $name = catalogPostText($input, 'product_name', 'product name', 255);
    $sku = catalogPostText($input, 'sku', 'SKU', 120);
    $urlKey = catalogPostText($input, 'url_key', 'URL key', 190);
    $metaTitle = catalogPostText($input, 'meta_title', 'meta title', 255);
    if ($name === '' || $sku === '' || $metaTitle === '') {
        throw new InvalidArgumentException('Enter the product name, SKU and meta title.');
    }
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $urlKey)) {
        throw new InvalidArgumentException('Use lowercase letters, numbers and hyphens for the URL key.');
    }

    $price = catalogPostDecimal($input['price'] ?? '', 'price');
    $categoryId = catalogPostInteger($input['category_id'] ?? null, 'category', 1, PHP_INT_MAX);
    $taxClassId = catalogPostInteger($input['tax_class_id'] ?? null, 'tax class', 1);
    $attributeGroupId = catalogPostInteger($input['attribute_group_id'] ?? null, 'attribute group', 1, PHP_INT_MAX);
    $manageStock = catalogPostChoice($input, 'manage_stock', 'stock management setting', $checkbox);
    $noShipping = catalogPostChoice($input, 'no_shipping', 'shipping setting', $checkbox, '0');
    $quantity = $manageStock === '1' ? catalogPostInteger($input['quantity'] ?? null, 'quantity') : 0;
    $weight = $noShipping === '1' ? null : catalogPostDecimal($input['weight'] ?? '', 'weight', 7, 3);
    $description = catalogPostText($input, 'description', 'description', 500000);
    if ($description !== '') {
        $description = sanitizeAdminRichText($description);
    }
    $metaDescription = catalogPostText($input, 'meta_description', 'meta description', 5000);
    $status = catalogPostChoice($input, 'status', 'status', $checkbox);
    $visibility = catalogPostChoice($input, 'visibility', 'visibility', ['catalog_search', 'hidden']);
    $stockStatus = catalogPostChoice($input, 'stock_status', 'stock status', ['in_stock', 'out_of_stock']);
    $color = catalogPostText($input, 'color', 'color', 50);
    $size = catalogPostText($input, 'size', 'size', 50);

    $pdo->beginTransaction();
    $catalogDiscount = storeCatalogDiscount($pdo, true) ?? NIVIS_DEFAULT_PRODUCT_DISCOUNT;
    $existingProduct = $editId === null ? null : adminRecordFind($pdo, 'product', $editId, true);
    if ($editId !== null && $existingProduct === null) {
        $pdo->rollBack();
        adminRecordNotFound('products.php');
    }
    $effectiveDiscount = $existingProduct['discount_percent'] ?? $catalogDiscount;
    $submittedDiscount = catalogPostDecimal($input['discount_percent'] ?? $effectiveDiscount, 'discount percentage', 3);
    if (storePaise($submittedDiscount) > 10000) {
        throw new InvalidArgumentException('Enter a discount percentage between 0 and 100.');
    }
    $originalDiscount = catalogPostDecimal($input['original_discount_percent'] ?? $effectiveDiscount, 'discount percentage', 3);
    $discountChanged = isset($input['discount_percent']) && storePaise($submittedDiscount) !== storePaise($originalDiscount);
    $discountPercent = $discountChanged ? $submittedDiscount : $effectiveDiscount;
    $discountIsOverride = $discountChanged ? 1 : (int) ($existingProduct['discount_is_override'] ?? 0);

    $references = [
        ['SELECT id FROM categories WHERE id = ? AND deleted_at IS NULL FOR UPDATE', $categoryId, 'category'],
        ['SELECT id FROM product_tax_classes WHERE id = ?', $taxClassId, 'tax class'],
        ['SELECT id FROM attribute_groups WHERE id = ?', $attributeGroupId, 'attribute group'],
    ];
    foreach ($references as [$sql, $id, $label]) {
        if ($label === 'category' && $id === (int) ($existingProduct['category_id'] ?? 0)) {
            continue;
        }
        $check = $pdo->prepare($sql);
        $check->execute([$id]);
        if (!$check->fetchColumn()) {
            throw new InvalidArgumentException("Select an existing $label.");
        }
    }

    $productValues = [
        $name, $sku, $price, $discountPercent, $discountIsOverride, $categoryId, $taxClassId, $description, $urlKey, $metaTitle,
        $metaDescription, $status, $visibility, $manageStock, $stockStatus, $quantity,
        $noShipping, $weight, $attributeGroupId, $color === '' ? null : $color, $size === '' ? null : $size,
    ];
    if ($editId === null) {
        $stmt = $pdo->prepare('INSERT INTO products (
            product_name, sku, price, discount_percent, discount_is_override, category_id, tax_class_id, description, url_key, meta_title,
            meta_description, status, visibility, manage_stock, stock_status, quantity, no_shipping,
            weight, attribute_group_id, color, size
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute($productValues);
        $productId = $pdo->lastInsertId();
    } else {
        $stmt = $pdo->prepare('UPDATE products SET
            product_name = ?, sku = ?, price = ?, discount_percent = ?, discount_is_override = ?, category_id = ?, tax_class_id = ?, description = ?,
            url_key = ?, meta_title = ?, meta_description = ?, status = ?, visibility = ?, manage_stock = ?,
            stock_status = ?, quantity = ?, no_shipping = ?, weight = ?, attribute_group_id = ?, color = ?, size = ?
            WHERE id = ?');
        $stmt->execute([...$productValues, $editId]);
        $productId = $editId;
    }

    $files = $_FILES['product_images'] ?? [];
    $imageErrors = $files['error'] ?? [];
    if (!is_array($imageErrors) || count($imageErrors) > 10) {
        throw new InvalidArgumentException('Select up to 10 product images.');
    }
    if ($editId !== null && ($input['replace_images'] ?? null) === '1') {
        if (array_diff($imageErrors, [UPLOAD_ERR_NO_FILE]) === []) {
            throw new InvalidArgumentException('Select replacement images for the gallery.');
        }
        $pdo->prepare('DELETE FROM product_images WHERE product_id = ?')->execute([$productId]);
    }

    $directory = __DIR__ . '/uploads/products';
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mimeType = new finfo(FILEINFO_MIME_TYPE);
    $saveImage = $pdo->prepare(
        'INSERT INTO product_images (product_id, image_path, sort_order, is_primary) VALUES (?, ?, ?, ?)'
    );
    $imageOrder = $pdo->prepare('SELECT MAX(sort_order), COALESCE(MAX(is_primary), 0) FROM product_images WHERE product_id = ?');
    $imageOrder->execute([$productId]);
    [$lastPosition, $hasPrimary] = $imageOrder->fetch(PDO::FETCH_NUM);
    $position = $lastPosition === null ? 0 : (int) $lastPosition + 1;
    foreach ($imageErrors as $index => $error) {
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $tempPath = $files['tmp_name'][$index] ?? null;
        if ($error !== UPLOAD_ERR_OK || !is_string($tempPath) || !is_uploaded_file($tempPath)
            || ($files['size'][$index] ?? 0) > 10 * 1024 * 1024) {
            throw new InvalidArgumentException('Each product image must upload successfully and be 10 MB or smaller.');
        }
        $extension = $extensions[$mimeType->file($tempPath)] ?? null;
        $dimensions = $extension === null ? false : @getimagesize($tempPath);
        if ($dimensions === false || max($dimensions[0], $dimensions[1]) > 6000) {
            throw new InvalidArgumentException('Use JPG, PNG or WebP images up to 6,000 pixels on each side.');
        }
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create the product image directory.');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $destination = $directory . '/' . $filename;
        if (!move_uploaded_file($tempPath, $destination)) {
            throw new RuntimeException('Could not write the product image.');
        }
        $uploadedPaths[] = $destination;
        $saveImage->execute([$productId, 'uploads/products/' . $filename, $position, (int) !$hasPrimary]);
        $position++;
        $hasPrimary = true;
    }

    $pdo->commit();
    catalogReturn('products.php', 'success', $editId === null ? 'Product saved.' : 'Product updated.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach ($uploadedPaths as $path) {
        unlink($path);
    }

    if ($e instanceof InvalidArgumentException) {
        $message = $e->getMessage();
    } elseif ($e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
        $message = 'The SKU or URL key is already in use.';
    } else {
        error_log('NIVIS product save failed: ' . $e->getMessage());
        $message = 'Could not save the product. Try again.';
    }
    catalogReturn($formPage, 'error', $message);
}
