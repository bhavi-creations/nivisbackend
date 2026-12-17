<?php

// POST { items: [{ sku|slug, qty }], coupon?, email? }
// -> { quote, payment_methods }

require_once __DIR__ . '/../includes/checkout-pricing.php';
require_once __DIR__ . '/../includes/razorpay-gateway.php';

checkoutApiRun(static function (array $input): array {
    $requested = checkoutRequestedItems($input['items'] ?? null);
    $coupon = checkoutApiString($input, 'coupon', 50, false);
    $email = checkoutApiString($input, 'email', 254, false);

    require __DIR__ . '/../includes/db.php';

    $settings = checkoutStoreSettings($pdo);
    return [
        'quote' => checkoutPublicQuote(checkoutQuote($pdo, $requested, $coupon, $email)),
        'payment_methods' => [
            'razorpay' => (bool) $settings['razorpay_enabled'] && razorpayKeys() !== null,
            'cod' => (bool) $settings['cod_enabled'],
        ],
    ];
});
