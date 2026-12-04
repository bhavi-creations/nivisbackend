<span class="shipping-price">
    <del data-shipping-regular<?= $shippingShowRegular && $shippingRegular > $shippingPayable ? '' : ' hidden' ?>>
        <?= headerEscape(storeMoney($shippingRegular, $shippingCurrency ?? 'INR')) ?>
    </del>
    <strong data-shipping-payable<?= $shippingPayable === 0 ? ' class="shipping-price-free"' : '' ?>>
        <?= headerEscape(storeMoney($shippingPayable, $shippingCurrency ?? 'INR')) ?>
    </strong>
</span>
