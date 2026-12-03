<?php
declare(strict_types=1);

function cart_by_uuid(string $uuid, bool $mustBeActive = true): array
{
    $cart = row('SELECT * FROM carts WHERE uuid = ?', [$uuid]);
    if (!$cart) {
        throw new ApiError('Cart not found.', 404);
    }
    if ($mustBeActive && (int) $cart['status'] !== 1) {
        throw new ApiError('This cart has already been checked out.', 409);
    }
    return $cart;
}

function cart_items(array $cart): array
{
    $items = [];
    $products = catalog_products(true);
    foreach (rows('SELECT * FROM cart_items WHERE cart_id = ? ORDER BY id', [$cart['id']]) as $ci) {
        $p = $products[(int) $ci['product_id']] ?? null;
        if (!$p) {
            continue;
        }
        $qty = (int) $ci['qty'];
        $items[] = [
            'row' => $ci,
            'product' => $p,
            'qty' => $qty,
            'price' => (float) $p['price'],
            'line_total' => round((float) $p['price'] * $qty, 2),
            'weight' => (int) $p['weight_grams'] * $qty,
        ];
    }
    return $items;
}

function cart_create(array $input, ?array $customer): array
{
    $uuid = uuid4();
    q('INSERT INTO carts (uuid, customer_id, customer_full_name, customer_email, customer_phone) VALUES (?, ?, ?, ?, ?)', [
        $uuid,
        $customer['id'] ?? null,
        trim((string) ($input['customer_full_name'] ?? ($customer['full_name'] ?? ''))) ?: null,
        trim((string) ($input['customer_email'] ?? ($customer['email'] ?? ''))) ?: null,
        trim((string) ($input['customer_phone'] ?? ($customer['phone'] ?? ''))) ?: null,
    ]);
    $cart = cart_by_uuid($uuid);
    $added = [];
    foreach ((array) ($input['items'] ?? []) as $item) {
        if (is_array($item)) {
            $added[] = cart_add_item($cart, (string) ($item['sku'] ?? ''), (int) ($item['qty'] ?? $item['quantity'] ?? 1));
        }
    }
    return [$cart, $added];
}

function cart_add_item(array $cart, string $sku, int $qty): array
{
    $qty = max(1, $qty);
    $product = find_product_by_sku($sku);
    if (!$product) {
        throw new ApiError('Product "' . $sku . '" is not available.', 400);
    }
    $existing = row('SELECT * FROM cart_items WHERE cart_id = ? AND product_id = ?', [$cart['id'], $product['id']]);
    $newQty = $qty + (int) ($existing['qty'] ?? 0);
    if ($product['manage_stock'] && (int) $product['qty'] < $newQty) {
        throw new ApiError((int) $product['qty'] > 0
            ? 'Only ' . (int) $product['qty'] . ' units of ' . $product['name'] . ' are in stock.'
            : $product['name'] . ' is out of stock.', 400);
    }
    if ($existing) {
        q('UPDATE cart_items SET qty = ? WHERE id = ?', [$newQty, $existing['id']]);
        $itemUuid = $existing['uuid'];
    } else {
        $itemUuid = uuid4();
        q('INSERT INTO cart_items (uuid, cart_id, product_id, qty) VALUES (?, ?, ?, ?)', [$itemUuid, $cart['id'], $product['id'], $newQty]);
    }
    return [
        'uuid' => $itemUuid,
        'cartItemId' => $itemUuid,
        'sku' => $product['sku'],
        'productSku' => $product['sku'],
        'productName' => $product['name'],
        'qty' => $newQty,
        'productPrice' => money((float) $product['price']),
        'lineTotal' => money((float) $product['price'] * $newQty),
    ];
}

function coupon_check(string $code, float $subTotal, bool $forUse = false): array
{
    $c = row('SELECT * FROM coupons WHERE code = ?', [strtoupper(trim($code))]);
    if (!$c || (int) $c['status'] !== 1) {
        throw new ApiError('Invalid coupon code.', 400);
    }
    $now = date('Y-m-d H:i:s');
    if (($c['starts_at'] && $c['starts_at'] > $now) || ($c['ends_at'] && $c['ends_at'] < $now)) {
        throw new ApiError('This coupon has expired.', 400);
    }
    if ($c['usage_limit'] !== null && (int) $c['used_count'] >= (int) $c['usage_limit']) {
        throw new ApiError('This coupon has reached its usage limit.', 400);
    }
    if ($c['min_subtotal'] !== null && $subTotal < (float) $c['min_subtotal']) {
        throw new ApiError('Add items worth ₹' . number_format((float) $c['min_subtotal'], 0) . ' or more to use this coupon.', 400);
    }
    return $c;
}

function coupon_discount(array $c, float $subTotal): float
{
    $value = (float) $c['discount_value'];
    $discount = $c['discount_type'] === 'fixed' ? $value : $subTotal * $value / 100;
    if ($c['max_discount'] !== null && (float) $c['max_discount'] > 0) {
        $discount = min($discount, (float) $c['max_discount']);
    }
    return round(min($discount, $subTotal), 2);
}

function shipping_methods_for(float $subTotal, ?array $coupon, ?string $postcode = null): array
{
    $flat = (float) setting('shipping_flat_rate', '0');
    $freeAbove = setting('shipping_free_above');
    $isFree = ($freeAbove !== null && $freeAbove !== '' && $subTotal >= (float) $freeAbove) || ($coupon && (int) $coupon['free_shipping'] === 1);
    $methods = [];
    if ($isFree || $flat <= 0) {
        $methods[] = ['id' => 'free_shipping', 'code' => 'free_shipping', 'name' => 'Free Shipping', 'cost' => money(0)];
    }
    if ($flat > 0) {
        $methods[] = ['id' => 'standard', 'code' => 'standard', 'name' => 'Standard Shipping', 'cost' => money($flat)];
    }
    return $methods;
}

function cart_totals(array $cart): array
{
    $items = cart_items($cart);
    $subTotal = round(array_sum(array_column($items, 'line_total')), 2);
    $coupon = null;
    $discount = 0.0;
    if (!empty($cart['coupon'])) {
        try {
            $coupon = coupon_check($cart['coupon'], $subTotal);
            $discount = coupon_discount($coupon, $subTotal);
        } catch (ApiError) {
            q('UPDATE carts SET coupon = NULL WHERE id = ?', [$cart['id']]);
            $cart['coupon'] = null;
        }
    }
    $shippingAddress = $cart['shipping_address'] ? json_decode($cart['shipping_address'], true) : null;
    $methods = shipping_methods_for($subTotal, $coupon, $shippingAddress['postcode'] ?? null);
    $shippingFee = 0.0;
    $shippingName = null;
    $selected = null;
    foreach ($methods as $m) {
        if ($m['code'] === $cart['shipping_method_code']) {
            $selected = $m;
        }
    }
    if ($cart['shipping_method_code'] && !$selected && $methods) {
        // Selected method no longer valid (e.g. free shipping threshold not met): use the cheapest.
        usort($methods, static fn($a, $b) => $a['cost']['value'] <=> $b['cost']['value']);
        $selected = $methods[0];
    }
    if ($selected) {
        $shippingFee = (float) $selected['cost']['value'];
        $shippingName = $selected['name'];
    }
    $codFee = $cart['payment_method_code'] === 'cod' ? (float) setting('cod_fee', '0') : 0.0;
    $grand = max(0, round($subTotal - $discount + $shippingFee + $codFee, 2));
    return [
        'items' => $items,
        'coupon' => $cart['coupon'],
        'coupon_row' => $coupon,
        'sub_total' => $subTotal,
        'discount' => $discount,
        'shipping_fee' => $shippingFee + $codFee,
        'shipping_method' => $selected,
        'shipping_name' => $shippingName,
        'grand_total' => $grand,
        'total_qty' => array_sum(array_column($items, 'qty')),
        'total_weight' => array_sum(array_column($items, 'weight')),
    ];
}

function payment_methods(): array
{
    $methods = [];
    if (cfg('razorpay.key_id')) {
        $methods[] = ['code' => 'razorpay', 'name' => 'Pay online (UPI, Cards, Netbanking)'];
    }
    if (setting('cod_enabled') === '1') {
        $methods[] = ['code' => 'cod', 'name' => 'Cash on Delivery'];
    }
    return $methods;
}

function cart_gql(array $cart): array
{
    $t = cart_totals($cart);
    return [
        'cartId' => $cart['uuid'],
        'uuid' => $cart['uuid'],
        'coupon' => $t['coupon'],
        'customerEmail' => $cart['customer_email'],
        'customerFullName' => $cart['customer_full_name'],
        'totalQty' => $t['total_qty'],
        'subTotal' => money($t['sub_total']),
        'subTotalInclTax' => money($t['sub_total']),
        'discountAmount' => money($t['discount']),
        'shippingFeeInclTax' => money($t['shipping_fee']),
        'shippingFeeExclTax' => money($t['shipping_fee']),
        'totalTaxAmount' => money(0),
        'grandTotal' => money($t['grand_total']),
        'shippingMethod' => $t['shipping_method']['code'] ?? null,
        'shippingMethodName' => $t['shipping_name'],
        'paymentMethod' => $cart['payment_method_code'],
        'items' => array_map(static fn($i) => [
            'uuid' => $i['row']['uuid'],
            'cartItemId' => $i['row']['uuid'],
            'productSku' => $i['product']['sku'],
            'productName' => $i['product']['name'],
            'thumbnail' => asset_url($i['product']['images'][0] ?? null),
            'qty' => $i['qty'],
            'productPrice' => money($i['price']),
            'finalPrice' => money($i['price']),
            'lineTotal' => money($i['line_total']),
        ], $t['items']),
        'availableShippingMethods' => static function (array $args) use ($t): array {
            return shipping_methods_for($t['sub_total'], $t['coupon_row'], $args['postcode'] ?? null);
        },
        'availablePaymentMethods' => payment_methods(),
        'billingAddress' => address_gql($cart['billing_address'] ? json_decode($cart['billing_address'], true) : null),
        'shippingAddress' => address_gql($cart['shipping_address'] ? json_decode($cart['shipping_address'], true) : null),
    ];
}
