<?php

// Public list of the coupons the storefront may advertise (navbar offer strip, checkout hint).
// Only active coupons inside their date range, and never ones limited to specific customer emails.

require_once __DIR__ . '/../includes/checkout-pricing.php';

catalogApiRun(static function (): array {
    require __DIR__ . '/../includes/db.php';

    $today = (new DateTimeImmutable('now', new DateTimeZone(CHECKOUT_TIMEZONE)))->format('Y-m-d');
    $query = $pdo->prepare("SELECT c.coupon_code, c.description, c.discount_type, c.discount_amount, c.end_date,
            c.free_shipping, c.minimum_purchase_amount, c.minimum_purchase_quantity, c.buy_quantity, c.get_quantity
        FROM coupons c
        WHERE c.status = 1
          AND (c.start_date IS NULL OR c.start_date <= :today_start)
          AND (c.end_date IS NULL OR c.end_date >= :today_end)
          AND NOT EXISTS (SELECT 1 FROM coupon_customer_emails e WHERE e.coupon_id = c.id)
        ORDER BY c.created_at DESC, c.id DESC
        LIMIT 5");
    $query->execute([':today_start' => $today, ':today_end' => $today]);

    $coupons = [];
    foreach ($query->fetchAll() as $coupon) {
        $code = trim((string) $coupon['coupon_code']);
        if ($code === '') {
            continue;
        }
        $minimum = storePaise($coupon['minimum_purchase_amount']);
        $coupons[] = [
            'code' => $code,
            'description' => trim((string) ($coupon['description'] ?? '')),
            'label' => couponOfferLabel($coupon, $minimum),
            'discount_type' => $coupon['discount_type'],
            'discount_amount' => $coupon['discount_amount'],
            'free_shipping' => (bool) $coupon['free_shipping'],
            'minimum_purchase_amount' => $coupon['minimum_purchase_amount'],
            'minimum_purchase_quantity' => (int) $coupon['minimum_purchase_quantity'],
            'ends_on' => $coupon['end_date'],
        ];
    }

    $settings = $pdo->query('SELECT free_shipping_enabled, free_shipping_minimum FROM store_settings ORDER BY id LIMIT 1')->fetch();

    return [
        'coupons' => $coupons,
        'free_shipping' => [
            'enabled' => (bool) ($settings['free_shipping_enabled'] ?? false),
            'minimum' => $settings['free_shipping_minimum'] ?? null,
        ],
    ];
});

/** Short shopper-facing offer line, e.g. "10% OFF ON ALL ORDERS" or "BUY 2 GET 1 FREE". */
function couponOfferLabel(array $coupon, int $minimumPaise): string
{
    $amount = (float) $coupon['discount_amount'];
    $value = rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
    $label = match ($coupon['discount_type']) {
        'percentage_order' => $value . '% OFF ON ALL ORDERS',
        'percentage_product' => $value . '% OFF ON SELECTED PRODUCTS',
        'fixed_order' => '₹' . $value . ' OFF ON YOUR ORDER',
        'fixed_product' => '₹' . $value . ' OFF ON SELECTED PRODUCTS',
        'buy_x_get_y' => 'BUY ' . (int) $coupon['buy_quantity'] . ' GET ' . (int) $coupon['get_quantity'] . ' FREE',
        default => 'SPECIAL OFFER',
    };
    if ($amount <= 0 && $coupon['discount_type'] !== 'buy_x_get_y') {
        $label = (bool) $coupon['free_shipping'] ? 'FREE SHIPPING' : 'SPECIAL OFFER';
    } elseif ((bool) $coupon['free_shipping']) {
        $label .= ' + FREE SHIPPING';
    }
    if ($minimumPaise > 0) {
        $label .= ' ABOVE ' . str_replace('.00', '', storeMoney($minimumPaise));
    }
    return str_starts_with($label, 'BUY ') ? $label : 'GET ' . $label;
}
