<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/admin-records.php';
require_once __DIR__ . '/includes/catalog-post.php';
require_once __DIR__ . '/includes/store-pricing.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCatalogPost();
    $selection = $_POST['product_id'] ?? null;
    $allProducts = $selection === 'all';
    $action = $_POST['discount_action'] ?? 'save';
    if (!in_array($action, ['save', 'delete_discount', 'use_catalog_rate'], true)) {
        catalogReturn('discounts.php', 'error', 'Select a valid discount action.');
    }
    $useCatalogRate = $action === 'use_catalog_rate';
    $productId = $allProducts ? null : adminRecordId($selection);
    if ($productId === false || ($allProducts && $action !== 'save')) {
        catalogReturn('discounts.php', 'error', 'Select a product or All products.');
    }

    $returnPage = 'discounts.php?product_id=' . ($allProducts ? 'all' : $productId);
    try {
        $percent = '0.00';
        if ($action === 'save') {
            $percent = catalogPostDecimal($_POST['discount_percent'] ?? '', 'discount percentage', 3);
            if (storePaise($percent) > 10000) {
                throw new InvalidArgumentException('Enter a discount percentage between 0 and 100.');
            }
        }

        $pdo->beginTransaction();
        $catalogRate = storeCatalogDiscount($pdo, true);
        if ($allProducts) {
            $pdo->prepare('UPDATE store_settings SET catalog_discount_percent = ? WHERE id = 1')->execute([$percent]);
            $update = $pdo->prepare('UPDATE products SET discount_percent = ? WHERE deleted_at IS NULL AND discount_is_override = 0');
            $update->execute([$percent]);
            $pdo->commit();
            catalogReturn($returnPage, 'success', 'All-products discount saved.');
        }

        if (adminRecordFind($pdo, 'product', $productId, true) === null) {
            $pdo->rollBack();
            catalogReturn('discounts.php', 'error', 'That product is no longer available.');
        }

        if ($useCatalogRate && $catalogRate === null) {
            $pdo->rollBack();
            catalogReturn($returnPage, 'error', 'Save an all-products discount first.');
        }
        $update = $pdo->prepare('UPDATE products SET discount_percent = ?, discount_is_override = ? WHERE id = ?');
        $update->execute([$useCatalogRate ? $catalogRate : $percent, $useCatalogRate ? 0 : 1, $productId]);
        $pdo->commit();
        catalogReturn($returnPage, 'success', match ($action) {
            'delete_discount' => 'Product discount removed. The applied discount is 0%.',
            'use_catalog_rate' => 'Product now uses the all-products discount.',
            default => 'Product-specific discount saved.',
        });
    } catch (InvalidArgumentException $e) {
        catalogReturn($returnPage, 'error', $e->getMessage());
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());
        catalogReturn($returnPage, 'error', 'Could not save the discount. Try again.');
    }
}

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$catalogRate = storeCatalogDiscount($pdo);
$products = $pdo->query(
    'SELECT id, product_name, sku, price, discount_percent, discount_is_override
     FROM products WHERE deleted_at IS NULL ORDER BY product_name, id'
)->fetchAll(PDO::FETCH_UNIQUE);
$selection = $_GET['product_id'] ?? null;
$selectedId = adminRecordId($selection);
$previewProduct = $products[$selectedId] ?? null;
$savedPercent = $selection === 'all' ? $catalogRate : ($previewProduct['discount_percent'] ?? null);
$hideProductPricePreview = $previewProduct === null;
$loadStorePricing = true;

require __DIR__ . '/header.php';
?>
<section class="product-page discounts-page">
    <div class="container-fluid">
        <div class="product-page-header">
            <div>
                <h1>Discounts</h1>
                <p>Apply a percentage discount to one product or all products.</p>
            </div>
        </div>

        <?php require __DIR__ . '/includes/catalog-flash.php'; ?>

        <div class="product-page-card">
            <?php if ($products === []): ?>
                <div class="product-page-empty">
                    <h2 class="h5">Add a product to set a discount</h2>
                    <a class="product-page-primary-btn" href="new-product.php">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> New Product
                    </a>
                </div>
            <?php else: ?>
                <form id="discountEditor" action="discounts.php" method="post">
                    <input type="hidden" name="csrf_token" value="<?= headerEscape($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="price" value="<?= headerEscape($previewProduct['price'] ?? '') ?>" disabled>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-8">
                            <label class="form-label" for="discountProduct">Product</label>
                            <select id="discountProduct" name="product_id" class="form-select" data-price-product required>
                                <option value="">Select a product</option>
                                <option value="all" data-discount="<?= headerEscape($catalogRate ?? '') ?>"<?= $selection === 'all' ? ' selected' : '' ?>>All products</option>
                                <?php foreach ($products as $id => $product): ?>
                                    <option value="<?= (int) $id ?>" data-price="<?= headerEscape($product['price']) ?>"
                                            data-discount="<?= headerEscape($product['discount_percent']) ?>"
                                            <?= $id === $selectedId ? 'selected' : '' ?>>
                                        <?= headerEscape($product['product_name'] . ' (' . $product['sku'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-sm-4">
                            <label class="form-label" for="discountPercent">Discount (%)</label>
                            <input id="discountPercent" name="discount_percent" class="form-control" type="number"
                                   min="0" max="100" step="0.01" required aria-describedby="discountHelp"
                                   value="<?= headerEscape($savedPercent ?? '') ?>">
                            <div class="form-text" id="discountHelp">Use 0% for full price.</div>
                        </div>
                    </div>

                    <?php require __DIR__ . '/includes/product-price-preview.php'; ?>

                    <button class="product-page-primary-btn mt-3" type="submit">Save Discount</button>
                </form>
            <?php endif; ?>
        </div>

        <section class="product-page-card mt-4" aria-labelledby="currentDiscountsTitle">
            <h2 id="currentDiscountsTitle" class="h5 mb-3">Current discounts</h2>
            <p class="mb-1">All-products discount <strong><?= $catalogRate === null ? '—' : headerEscape(storePercent(storePaise($catalogRate))) ?></strong></p>
            <p class="small text-muted<?= $products === [] ? ' mb-0' : '' ?>">Product-specific discounts take priority.</p>
            <?php if ($products !== []): ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Product</th>
                                <th scope="col">Applied discount</th>
                                <th scope="col">Source</th>
                                <th scope="col">Selling price</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $id => $product): ?>
                                <?php
                                $rate = storePaise($product['discount_percent']);
                                $isOverride = (bool) $product['discount_is_override'];
                                $source = $isOverride ? 'Product-specific' : ($catalogRate === null ? 'Existing rate' : 'All products');
                                ?>
                                <tr>
                                    <th scope="row">
                                        <?= headerEscape($product['product_name']) ?>
                                        <small class="d-block text-muted fw-normal"><?= headerEscape($product['sku']) ?></small>
                                    </th>
                                    <td><?= headerEscape(storePercent($rate)) ?></td>
                                    <td><?= headerEscape($source) ?></td>
                                    <td class="text-nowrap"><?= headerEscape(storeMoney(productSellingPrice(storePaise($product['price']), $rate))) ?></td>
                                    <td>
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <a class="btn btn-sm btn-outline-secondary"
                                               href="view-record.php?type=product&amp;id=<?= (int) $id ?>&amp;from=discounts">View</a>
                                            <a class="btn btn-sm btn-outline-primary"
                                               href="discounts.php?product_id=<?= (int) $id ?>#discountEditor">Edit</a>
                                            <form action="discounts.php" method="post" class="d-flex flex-wrap gap-2">
                                                <input type="hidden" name="csrf_token" value="<?= headerEscape($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="product_id" value="<?= (int) $id ?>">
                                                <button class="btn btn-sm btn-outline-danger" type="submit" name="discount_action"
                                                        value="delete_discount" <?= $rate === 0 ? 'disabled' : '' ?>
                                                        aria-label="Delete discount for <?= headerEscape($product['product_name']) ?>">Delete</button>
                                                <?php if ($catalogRate !== null && $isOverride): ?>
                                                    <button class="btn btn-sm btn-outline-secondary" type="submit" name="discount_action"
                                                            value="use_catalog_rate">Use all-products rate</button>
                                                <?php endif; ?>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</section>
<?php require __DIR__ . '/footer.php'; ?>
