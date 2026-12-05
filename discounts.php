<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/admin-records.php';
require_once __DIR__ . '/includes/catalog-post.php';
require_once __DIR__ . '/includes/store-pricing.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCatalogPost();
    $productId = adminRecordId($_POST['product_id'] ?? null);
    if ($productId === false) {
        catalogReturn('discounts.php', 'error', 'Select a product.');
    }

    $returnPage = 'discounts.php?product_id=' . $productId;
    try {
        $percent = catalogPostDecimal($_POST['discount_percent'] ?? '', 'discount percentage', 3);
        if (storePaise($percent) > 10000) {
            throw new InvalidArgumentException('Enter a discount percentage between 0 and 100.');
        }

        $pdo->beginTransaction();
        if (adminRecordFind($pdo, 'product', $productId, true) === null) {
            $pdo->rollBack();
            catalogReturn('discounts.php', 'error', 'That product is no longer available.');
        }

        $update = $pdo->prepare('UPDATE products SET discount_percent = ? WHERE id = ?');
        $update->execute([$percent, $productId]);
        $pdo->commit();
        catalogReturn($returnPage, 'success', 'Product discount saved.');
    } catch (InvalidArgumentException $e) {
        catalogReturn($returnPage, 'error', $e->getMessage());
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());
        catalogReturn($returnPage, 'error', 'Could not save the product discount. Try again.');
    }
}

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$products = $pdo->query(
    'SELECT id, product_name, sku, price, discount_percent
     FROM products WHERE deleted_at IS NULL ORDER BY product_name, id'
)->fetchAll(PDO::FETCH_UNIQUE);
$selectedId = adminRecordId($_GET['product_id'] ?? null);
$previewProduct = $products[$selectedId] ?? null;
$hideProductPricePreview = $previewProduct === null;
$loadStorePricing = true;

require __DIR__ . '/header.php';
?>
<section class="product-page discounts-page">
    <div class="container-fluid">
        <div class="product-page-header">
            <div>
                <h1>Discounts</h1>
                <p>Apply a percentage discount to a product’s original price.</p>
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
                <form action="discounts.php" method="post">
                    <input type="hidden" name="csrf_token" value="<?= headerEscape($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="price" value="<?= headerEscape($previewProduct['price'] ?? '') ?>" disabled>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-8">
                            <label class="form-label" for="discountProduct">Product</label>
                            <select id="discountProduct" name="product_id" class="form-select" data-price-product required>
                                <option value="">Select a product</option>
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
                                   value="<?= headerEscape($previewProduct['discount_percent'] ?? '') ?>">
                            <div class="form-text" id="discountHelp">Set to 0 to remove the discount.</div>
                        </div>
                    </div>

                    <?php require __DIR__ . '/includes/product-price-preview.php'; ?>

                    <button class="product-page-primary-btn mt-3" type="submit">Save Discount</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php require __DIR__ . '/footer.php'; ?>
