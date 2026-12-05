<?php
$previewOriginal = storePaise($previewProduct['price'] ?? 0);
$previewPercent = storePaise($previewProduct['discount_percent'] ?? NIVIS_DEFAULT_PRODUCT_DISCOUNT);
$previewSelling = productSellingPrice($previewOriginal, $previewPercent);
?>
<div class="product-price-preview" data-product-price-preview aria-live="polite"<?= empty($hideProductPricePreview) ? '' : ' hidden' ?>>
    <div>
        <span>Original price</span>
        <strong data-price-original><?= storeMoney($previewOriginal) ?></strong>
    </div>
    <div>
        <span>Discount</span>
        <strong data-price-discount><?= storeMoney($previewOriginal - $previewSelling) ?></strong>
    </div>
    <div>
        <span>Selling price</span>
        <strong data-price-selling><?= storeMoney($previewSelling) ?></strong>
    </div>
</div>
