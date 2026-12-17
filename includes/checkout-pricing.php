<?php

// Server-side cart pricing: product prices, stock, coupons, shipping and tax.
// Every amount is computed here from the database, in paise; the storefront
// only sends product keys, quantities, a coupon code and the shopper's email.

require_once __DIR__ . '/catalog-api.php';
require_once __DIR__ . '/checkout-api.php';

const CHECKOUT_MAX_LINES = 50;
const CHECKOUT_MAX_QUANTITY = 99;
const CHECKOUT_TIMEZONE = 'Asia/Kolkata';

/**
 * Reads [{sku|slug|id, qty}] from the request into [key => quantity].
 * Lines with the same key are merged.
 */
function checkoutRequestedItems(mixed $items): array
{
    if (!is_array($items) || !array_is_list($items) || $items === []) {
        throw new CheckoutApiError('Your cart is empty.', 422);
    }
    if (count($items) > CHECKOUT_MAX_LINES) {
        throw new CheckoutApiError('Your cart has too many different products.', 422);
    }

    $requested = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            throw new InvalidArgumentException('Enter valid cart items.');
        }
        $key = '';
        foreach (['sku', 'slug', 'id'] as $field) {
            if (isset($item[$field]) && (is_string($item[$field]) || is_int($item[$field])) && trim((string) $item[$field]) !== '') {
                $key = trim((string) $item[$field]);
                break;
            }
        }
        $quantity = filter_var($item['qty'] ?? $item['quantity'] ?? null, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => CHECKOUT_MAX_QUANTITY]]);
        if ($key === '' || mb_strlen($key, 'UTF-8') > 190 || !mb_check_encoding($key, 'UTF-8') || $quantity === false) {
            throw new InvalidArgumentException('Enter valid cart items.');
        }
        $requested[$key] = min(CHECKOUT_MAX_QUANTITY, ($requested[$key] ?? 0) + $quantity);
    }
    return $requested;
}

/** Loads public products matching the requested keys (SKU or URL key). */
function checkoutLoadProducts(PDO $pdo, array $keys): array
{
    $placeholders = implode(',', array_fill(0, count($keys), '?'));
    $query = $pdo->prepare('SELECT ' . CATALOG_PRODUCT_FIELDS . ', p.no_shipping,
        (SELECT image_path FROM product_images WHERE product_id = p.id
            ORDER BY ' . CATALOG_IMAGE_ORDER . ' LIMIT 1) AS image_path
        ' . CATALOG_PUBLIC_PRODUCTS . " AND (p.sku IN ($placeholders) OR p.url_key IN ($placeholders))");
    $query->execute(array_merge($keys, $keys));
    return $query->fetchAll();
}

function checkoutStoreSettings(PDO $pdo): array
{
    $settings = $pdo->query('SELECT razorpay_enabled, cod_enabled, shipping_charge, free_shipping_enabled, free_shipping_minimum,
        show_regular_shipping_charge, tax_enabled, tax_rate, store_name FROM store_settings WHERE id = 1')->fetch();
    if ($settings === false) {
        throw new RuntimeException('Store settings are missing.');
    }
    return $settings;
}

function checkoutMoney(int $paise): string
{
    return number_format($paise / 100, 2, '.', '');
}

function checkoutKey(?string $value): string
{
    return mb_strtolower(trim((string) $value), 'UTF-8');
}

/**
 * Prices a cart. Returns the quote array the API sends back, plus private
 * '_lines', '_coupon' and '_paise' entries used when saving an order.
 */
function checkoutQuote(PDO $pdo, array $requested, string $couponCode = '', string $email = ''): array
{
    $settings = checkoutStoreSettings($pdo);
    $rows = checkoutLoadProducts($pdo, array_keys($requested));

    $lines = [];
    $unavailable = [];
    foreach ($requested as $key => $quantity) {
        $needle = checkoutKey((string) $key);
        $row = null;
        foreach ($rows as $candidate) {
            if (checkoutKey($candidate['sku']) === $needle || checkoutKey($candidate['url_key']) === $needle) {
                $row = $candidate;
                break;
            }
        }
        if ($row === null) {
            $unavailable[] = ['key' => (string) $key, 'reason' => 'This product is no longer available.'];
            continue;
        }

        $original = storePaise($row['price']);
        $unit = productSellingPrice($original, storePaise($row['discount_percent']));
        $managed = (bool) $row['manage_stock'];
        $available = $managed ? max(0, (int) $row['quantity']) : null;
        if ($row['stock_status'] !== 'in_stock' || ($managed && $available < 1)) {
            $unavailable[] = ['key' => (string) $key, 'name' => $row['product_name'], 'reason' => 'Out of stock.'];
            continue;
        }
        if ($managed && $quantity > $available) {
            $unavailable[] = ['key' => (string) $key, 'name' => $row['product_name'],
                'reason' => "Only $available left in stock.", 'available' => $available];
            continue;
        }

        $lines[] = [
            'key' => (string) $key,
            'product_id' => (int) $row['id'],
            'sku' => $row['sku'],
            'slug' => $row['url_key'],
            'name' => $row['product_name'],
            'image_path' => catalogApiImagePath($row['image_path']),
            'category_id' => (int) $row['category_id'],
            'category_slug' => $row['category_slug'],
            'category_name' => $row['category_name'],
            'no_shipping' => (bool) $row['no_shipping'],
            'manage_stock' => $managed,
            'quantity' => $quantity,
            'original_unit' => $original,
            'unit' => $unit,
            'line_total' => $unit * $quantity,
            'line_original' => $original * $quantity,
        ];
    }

    $subtotal = array_sum(array_column($lines, 'line_total'));
    $productDiscount = array_sum(array_column($lines, 'line_original')) - $subtotal;

    $coupon = null;
    $couponError = null;
    $couponDiscount = 0;
    if ($couponCode !== '' && $lines !== []) {
        try {
            [$coupon, $couponDiscount] = checkoutApplyCoupon($pdo, $couponCode, $lines, $subtotal, $email);
        } catch (CheckoutApiError $e) {
            $couponError = $e->getMessage();
        }
    } elseif ($couponCode !== '') {
        $couponError = 'Add an available product to use this coupon.';
    }

    // Shipping follows the admin's rules: free when the amount after the coupon
    // is above the free-shipping minimum, or when the coupon gives free shipping.
    $needsShipping = $lines !== [] && in_array(false, array_column($lines, 'no_shipping'), true);
    $regularShipping = $needsShipping ? storePaise($settings['shipping_charge']) : 0;
    $afterCoupon = $subtotal - $couponDiscount;
    $freeByAmount = (bool) $settings['free_shipping_enabled'] && $afterCoupon > storePaise($settings['free_shipping_minimum']);
    $freeByCoupon = $coupon !== null && $coupon['free_shipping'];
    $shipping = ($freeByAmount || $freeByCoupon) ? 0 : $regularShipping;

    // Tax is added on the discounted subtotal when the store enables it.
    $tax = (bool) $settings['tax_enabled']
        ? intdiv($afterCoupon * storePaise($settings['tax_rate']) + 5000, 10000)
        : 0;
    $grandTotal = $afterCoupon + $shipping + $tax;

    return [
        'currency' => 'INR',
        'items' => array_map(static fn(array $line): array => [
            'key' => $line['key'],
            'product_id' => (string) $line['product_id'],
            'sku' => $line['sku'],
            'slug' => $line['slug'],
            'name' => $line['name'],
            'image_path' => $line['image_path'],
            'quantity' => $line['quantity'],
            'original_price' => checkoutMoney($line['original_unit']),
            'unit_price' => checkoutMoney($line['unit']),
            'line_total' => checkoutMoney($line['line_total']),
        ], $lines),
        'unavailable' => $unavailable,
        'subtotal' => checkoutMoney($subtotal),
        'product_discount' => checkoutMoney($productDiscount),
        'coupon' => $coupon === null ? null : [
            'code' => $coupon['coupon_code'],
            'description' => $coupon['description'],
            'discount' => checkoutMoney($couponDiscount),
            'free_shipping' => $coupon['free_shipping'],
        ],
        'coupon_error' => $couponError,
        'coupon_discount' => checkoutMoney($couponDiscount),
        'shipping' => [
            'amount' => checkoutMoney($shipping),
            'regular_amount' => checkoutMoney($regularShipping),
            'show_regular' => (bool) $settings['show_regular_shipping_charge'],
            'free' => $needsShipping && $shipping === 0,
        ],
        'tax' => checkoutMoney($tax),
        'grand_total' => checkoutMoney($grandTotal),
        '_lines' => $lines,
        '_coupon' => $coupon,
        '_paise' => [
            'subtotal' => $subtotal,
            'product_discount' => $productDiscount,
            'coupon_discount' => $couponDiscount,
            'shipping' => $shipping,
            'shipping_discount' => $regularShipping - $shipping,
            'tax' => $tax,
            'grand_total' => $grandTotal,
        ],
    ];
}

/** Removes the private entries before a quote is sent to the browser. */
function checkoutPublicQuote(array $quote): array
{
    unset($quote['_lines'], $quote['_coupon'], $quote['_paise']);
    return $quote;
}

/**
 * Validates a coupon for this cart and returns [coupon row, discount in paise].
 * Throws CheckoutApiError with a shopper-facing reason when it does not apply.
 */
function checkoutApplyCoupon(PDO $pdo, string $code, array $lines, int $subtotal, string $email): array
{
    $query = $pdo->prepare('SELECT id, coupon_code, description, status, discount_type, discount_amount,
        start_date, end_date, free_shipping, minimum_purchase_amount, minimum_purchase_quantity,
        customer_purchase, buy_quantity, get_quantity, reward_product_id
        FROM coupons WHERE coupon_code = ? LIMIT 1');
    $query->execute([$code]);
    $coupon = $query->fetch();
    if ($coupon === false || !(bool) $coupon['status']) {
        throw new CheckoutApiError('This coupon code is not valid.');
    }
    $coupon['free_shipping'] = (bool) $coupon['free_shipping'];

    $today = (new DateTimeImmutable('now', new DateTimeZone(CHECKOUT_TIMEZONE)))->format('Y-m-d');
    if ($coupon['start_date'] !== null && $today < $coupon['start_date']) {
        throw new CheckoutApiError('This coupon is not active yet.');
    }
    if ($coupon['end_date'] !== null && $today > $coupon['end_date']) {
        throw new CheckoutApiError('This coupon has expired.');
    }

    $minimum = storePaise($coupon['minimum_purchase_amount']);
    if ($subtotal < $minimum) {
        throw new CheckoutApiError('Add ' . storeMoney($minimum - $subtotal) . ' more to use this coupon (minimum order '
            . storeMoney($minimum) . ').');
    }
    $quantity = array_sum(array_column($lines, 'quantity'));
    if ($quantity < (int) $coupon['minimum_purchase_quantity']) {
        throw new CheckoutApiError('This coupon needs at least ' . (int) $coupon['minimum_purchase_quantity'] . ' items in your cart.');
    }

    checkoutCouponCustomerRules($pdo, $coupon, checkoutKey($email));

    $conditions = $pdo->prepare('SELECT condition_key, condition_operator, condition_value, minimum_quantity
        FROM coupon_product_conditions WHERE coupon_id = ? ORDER BY id');
    $conditions->execute([$coupon['id']]);
    $conditions = $conditions->fetchAll();
    $eligible = checkoutEligibleLines($lines, $conditions);

    $type = $coupon['discount_type'];
    $amount = storePaise($coupon['discount_amount']);
    $isProductCoupon = in_array($type, ['fixed_product', 'percentage_product', 'buy_x_get_y'], true);
    if (($isProductCoupon || $conditions !== []) && $eligible === []) {
        throw new CheckoutApiError('This coupon does not apply to the products in your cart.');
    }

    $discount = match ($type) {
        'fixed_order' => $amount,
        // discount_amount is stored with 2 decimals, so storePaise() gives hundredths of a percent.
        'percentage_order' => intdiv($subtotal * min($amount, 10000) + 5000, 10000),
        'percentage_product' => intdiv(array_sum(array_column($eligible, 'line_total')) * min($amount, 10000) + 5000, 10000),
        'fixed_product' => array_sum(array_map(
            static fn(array $line): int => min($line['unit'], $amount) * $line['quantity'], $eligible)),
        'buy_x_get_y' => checkoutBuyXGetY($coupon, $lines, $eligible),
        default => throw new CheckoutApiError('This coupon code is not valid.'),
    };

    return [$coupon, min($subtotal, max(0, $discount))];
}

/** Applies customer-email, customer-group and previous-order rules. */
function checkoutCouponCustomerRules(PDO $pdo, array $coupon, string $email): void
{
    $emails = $pdo->prepare('SELECT customer_email FROM coupon_customer_emails WHERE coupon_id = ?');
    $emails->execute([$coupon['id']]);
    $emails = array_map('checkoutKey', $emails->fetchAll(PDO::FETCH_COLUMN));

    $groups = $pdo->prepare('SELECT g.group_name FROM coupon_customer_groups cg
        JOIN customer_groups g ON g.id = cg.customer_group_id WHERE cg.coupon_id = ?');
    $groups->execute([$coupon['id']]);
    $groups = array_map('checkoutKey', $groups->fetchAll(PDO::FETCH_COLUMN));

    $previousOrders = (int) $coupon['customer_purchase'];
    if ($emails === [] && $groups === [] && $previousOrders === 0) {
        return;
    }
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        throw new CheckoutApiError('Enter your email address in the shipping details to use this coupon.');
    }

    if ($emails !== [] && !in_array($email, $emails, true)) {
        throw new CheckoutApiError('This coupon is not available for your account.');
    }

    if ($groups !== []) {
        $customer = $pdo->prepare("SELECT customer_group FROM customers WHERE LOWER(email) = ? AND status = 'active' LIMIT 1");
        $customer->execute([$email]);
        $group = $customer->fetchColumn();
        if ($group === false || !in_array(checkoutKey((string) $group), $groups, true)) {
            throw new CheckoutApiError('This coupon is not available for your account.');
        }
    }

    if ($previousOrders > 0) {
        $orders = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE LOWER(customer_email) = ?
            AND (payment_status = 'captured' OR (payment_method = 'cod' AND order_status IN ('confirmed', 'processing', 'completed')))");
        $orders->execute([$email]);
        if ((int) $orders->fetchColumn() < $previousOrders) {
            throw new CheckoutApiError("This coupon is for customers with at least $previousOrders previous "
                . ($previousOrders === 1 ? 'order.' : 'orders.'));
        }
    }
}

/**
 * Lines that satisfy every product condition. An "equals" condition also needs
 * its minimum quantity across the cart; "not equals" excludes matching lines.
 */
function checkoutEligibleLines(array $lines, array $conditions): array
{
    if ($conditions === []) {
        return $lines;
    }

    $matches = static function (array $line, array $condition): bool {
        $value = checkoutKey($condition['condition_value']);
        $candidates = match ($condition['condition_key']) {
            'product' => [(string) $line['product_id'], $line['slug'], $line['name']],
            'category' => [(string) $line['category_id'], $line['category_slug'], $line['category_name']],
            'sku' => [$line['sku']],
            default => [],
        };
        return in_array($value, array_map('checkoutKey', $candidates), true);
    };

    foreach ($conditions as $condition) {
        if ($condition['condition_operator'] !== 'equals') {
            continue;
        }
        $quantity = array_sum(array_map(
            static fn(array $line): int => $matches($line, $condition) ? $line['quantity'] : 0, $lines));
        if ($quantity < max(1, (int) $condition['minimum_quantity'])) {
            return [];
        }
    }

    return array_values(array_filter($lines, static function (array $line) use ($conditions, $matches): bool {
        foreach ($conditions as $condition) {
            $isMatch = $matches($line, $condition);
            if ($condition['condition_operator'] === 'equals' ? !$isMatch : $isMatch) {
                return false;
            }
        }
        return true;
    }));
}

/**
 * Buy X Get Y. When the reward is a different product, every X eligible units
 * make Y reward units free. When the reward is itself eligible (e.g. buy 1 get 1
 * of the same serum), every X + Y units make Y of them free.
 */
function checkoutBuyXGetY(array $coupon, array $lines, array $eligible): int
{
    $buy = max(1, (int) $coupon['buy_quantity']);
    $get = max(1, (int) $coupon['get_quantity']);
    $rewardId = (int) $coupon['reward_product_id'];

    $reward = null;
    foreach ($lines as $line) {
        if ($line['product_id'] === $rewardId) {
            $reward = $line;
            break;
        }
    }
    if ($reward === null) {
        throw new CheckoutApiError('Add the free gift product to your cart to use this coupon.');
    }

    $eligibleQuantity = array_sum(array_column($eligible, 'quantity'));
    $rewardIsEligible = in_array($rewardId, array_column($eligible, 'product_id'), true);
    $sets = intdiv($eligibleQuantity, $rewardIsEligible ? $buy + $get : $buy);
    if ($sets < 1) {
        $needed = $rewardIsEligible ? $buy + $get : $buy;
        throw new CheckoutApiError("Add $needed eligible items to your cart to use this coupon.");
    }
    return min($sets * $get, $reward['quantity']) * $reward['unit'];
}
