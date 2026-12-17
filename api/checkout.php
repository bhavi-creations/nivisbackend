<?php

// POST {
//   items: [{ sku|slug, qty }], coupon?, expected_total?, payment_method?, request_id?,
//   customer: { full_name, email, phone },
//   address: { address_1, address_2?, city, state, postcode, country }
// }
// Re-prices the cart and saves the order and items. COD orders are confirmed on
// submission. Online orders are confirmed after payment verification.

require_once __DIR__ . '/../includes/checkout-pricing.php';
require_once __DIR__ . '/../includes/razorpay-gateway.php';

function checkoutCodResult(PDO $pdo, string $orderNumber): ?array
{
    $find = $pdo->prepare("SELECT order_number, payment_method, payment_status, order_status, grand_total, currency
        FROM orders WHERE order_number = ? AND payment_method = 'cod'");
    $find->execute([$orderNumber]);
    return $find->fetch() ?: null;
}

checkoutApiRun(static function (array $input): array {
    $requested = checkoutRequestedItems($input['items'] ?? null);
    $couponCode = checkoutApiString($input, 'coupon', 50, false);
    $paymentMethod = checkoutApiString($input, 'payment_method', 20, false) ?: 'razorpay';
    if (!in_array($paymentMethod, ['razorpay', 'cod'], true)) {
        throw new CheckoutApiError('Select an available payment method.');
    }
    $cashOnDelivery = $paymentMethod === 'cod';
    $customer = is_array($input['customer'] ?? null) ? $input['customer'] : [];
    $address = is_array($input['address'] ?? null) ? $input['address'] : [];

    $name = checkoutApiString($customer, 'full_name', 255);
    $email = checkoutApiString($customer, 'email', 254);
    $phone = preg_replace('/[\s-]+/', '', checkoutApiString($customer, 'phone', 30));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        throw new CheckoutApiError('Enter a valid email address.');
    }
    if (!preg_match('/^(?:\+91)?[6-9][0-9]{9}$/', $phone)) {
        throw new CheckoutApiError('Enter a valid 10-digit mobile number.');
    }
    $phone = substr($phone, -10);

    $shippingAddress = [
        'full_name' => $name,
        'address_1' => checkoutApiString($address, 'address_1', 255),
        'address_2' => checkoutApiString($address, 'address_2', 255, false),
        'city' => checkoutApiString($address, 'city', 150),
        'state' => checkoutApiString($address, 'state', 150),
        'state_name' => checkoutApiString($address, 'state_name', 150, false),
        'postcode' => checkoutApiString($address, 'postcode', 10),
        'country' => strtoupper(checkoutApiString($address, 'country', 2, false) ?: 'IN'),
        'phone' => $phone,
        'email' => $email,
    ];
    if ($shippingAddress['country'] !== 'IN') {
        throw new CheckoutApiError('We currently ship only within India.');
    }
    if (!preg_match('/^[1-9][0-9]{5}$/', $shippingAddress['postcode'])) {
        throw new CheckoutApiError('Enter a valid 6-digit pincode.');
    }

    require __DIR__ . '/../includes/db.php';

    $codOrderNumber = null;
    if ($cashOnDelivery) {
        $submission = checkoutApiString($input, 'request_id', 36);
        if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $submission)) {
            throw new CheckoutApiError('Review your cart and try checkout again.');
        }
        $sortedItems = $requested;
        ksort($sortedItems);
        $identity = json_encode([strtolower($submission), $sortedItems, checkoutKey($couponCode), $shippingAddress], JSON_THROW_ON_ERROR);
        $codOrderNumber = 'NV-COD-' . strtoupper(substr(hash('sha256', $identity), 0, 24));
        $previous = checkoutCodResult($pdo, $codOrderNumber);
        if ($previous !== null) {
            return $previous;
        }
    }

    $settings = checkoutStoreSettings($pdo);
    $keys = null;
    if ($cashOnDelivery) {
        if (!(bool) $settings['cod_enabled']) {
            throw new CheckoutApiError('Cash on delivery is unavailable. Select another payment method.', 409);
        }
    } else {
        $keys = razorpayKeys();
        if (!(bool) $settings['razorpay_enabled'] || $keys === null) {
            throw new CheckoutApiError('Online payment is not available right now. Please try again later.', 503);
        }
    }

    $orderId = null;
    $orderNumber = '';
    $money = static fn(int $paise): string => checkoutMoney($paise);
    $pdo->beginTransaction();
    try {
        $quote = checkoutQuote($pdo, $requested, $couponCode, $email);
        $public = checkoutPublicQuote($quote);
        if ($quote['unavailable'] !== []) {
            throw new CheckoutApiError('Some products in your cart are not available. Please review your cart.', 409, ['quote' => $public]);
        }
        if ($couponCode !== '' && $quote['coupon_error'] !== null) {
            throw new CheckoutApiError($quote['coupon_error'], 422, ['quote' => $public]);
        }
        $paise = $quote['_paise'];
        $total = $paise['grand_total'];
        if ($total < 100) {
            throw new CheckoutApiError('The order total must be at least ₹1.', 422, ['quote' => $public]);
        }
        $expected = $input['expected_total'] ?? null;
        if ($expected !== null && (!is_numeric($expected) || storePaise($expected) !== $total)) {
            throw new CheckoutApiError('Prices in your cart have changed. Please review the new total.', 409, ['quote' => $public]);
        }

        $insertOrder = $pdo->prepare('INSERT INTO orders (order_number, customer_name, customer_email, customer_phone,
            billing_address, shipping_address, subtotal, product_discount, coupon_code, coupon_discount,
            shipping_amount, shipping_discount, tax_amount, grand_total, currency, payment_method, order_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $addressJson = json_encode($shippingAddress, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        for ($attempt = 0; $attempt < 5 && $orderId === null; $attempt++) {
            $orderNumber = $codOrderNumber ?? ('NV' . (new DateTimeImmutable('now', new DateTimeZone(CHECKOUT_TIMEZONE)))->format('ymd')
                . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)));
            try {
                $insertOrder->execute([
                    $orderNumber, $name, $email, $phone, $addressJson, $addressJson,
                    $money($paise['subtotal']), $money($paise['product_discount']),
                    $quote['_coupon']['coupon_code'] ?? null, $money($paise['coupon_discount']),
                    $money($paise['shipping']), $money($paise['shipping_discount']), $money($paise['tax']),
                    $money($total), 'INR', $paymentMethod, $cashOnDelivery ? 'confirmed' : 'pending',
                ]);
                $orderId = (int) $pdo->lastInsertId();
            } catch (PDOException $e) {
                if ($cashOnDelivery || ($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
            }
        }
        if ($orderId === null) {
            throw new RuntimeException('Could not create a unique order number.');
        }

        $insertItem = $pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name, sku, quantity,
            original_price, unit_price, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($quote['_lines'] as $line) {
            $insertItem->execute([$orderId, $line['product_id'], $line['name'], $line['sku'], $line['quantity'],
                $money($line['original_unit']), $money($line['unit']), $money($line['line_total'])]);
        }
        if ($cashOnDelivery) {
            $stock = [];
            foreach ($quote['_lines'] as $line) {
                if ($line['manage_stock']) {
                    $stock[$line['product_id']] = ($stock[$line['product_id']] ?? 0) + $line['quantity'];
                }
            }
            ksort($stock);
            $decrement = $pdo->prepare("UPDATE products SET quantity = quantity - ?
                WHERE id = ? AND quantity >= ? AND manage_stock = 1 AND stock_status = 'in_stock'
                AND status = 1 AND visibility = 'catalog_search' AND deleted_at IS NULL");
            foreach ($stock as $productId => $quantity) {
                $decrement->execute([$quantity, $productId, $quantity]);
                if ($decrement->rowCount() !== 1) {
                    throw new CheckoutApiError('Stock has changed. Please review your cart.', 409);
                }
            }
            if ($quote['_coupon'] !== null) {
                $pdo->prepare('UPDATE coupons SET used_times = used_times + 1 WHERE id = ?')->execute([$quote['_coupon']['id']]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($codOrderNumber !== null) {
            $previous = checkoutCodResult($pdo, $codOrderNumber);
            if ($previous !== null) {
                return $previous;
            }
        }
        throw $e;
    }

    if ($cashOnDelivery) {
        return [
            'order_number' => $orderNumber, 'payment_method' => 'cod', 'payment_status' => 'pending',
            'order_status' => 'confirmed', 'grand_total' => $money($total), 'currency' => 'INR', 'quote' => $public,
        ];
    }

    try {
        $gatewayOrder = razorpayRequest('POST', 'orders', [
            'amount' => $total,
            'currency' => 'INR',
            'receipt' => $orderNumber,
            'notes' => ['order_number' => $orderNumber],
        ]);
    } catch (RuntimeException $e) {
        error_log('NIVIS checkout ' . $orderNumber . ': ' . $e->getMessage());
        $pdo->prepare("UPDATE orders SET payment_status = 'failed', order_status = 'canceled' WHERE id = ?")->execute([$orderId]);
        throw new CheckoutApiError('Could not start the payment. Please try again.', 502);
    }
    if (($gatewayOrder['id'] ?? '') === '' || (int) ($gatewayOrder['amount'] ?? 0) !== $total) {
        error_log('NIVIS checkout ' . $orderNumber . ': unexpected Razorpay order response.');
        $pdo->prepare("UPDATE orders SET payment_status = 'failed', order_status = 'canceled' WHERE id = ?")->execute([$orderId]);
        throw new CheckoutApiError('Could not start the payment. Please try again.', 502);
    }
    $pdo->prepare('UPDATE orders SET razorpay_order_id = ? WHERE id = ?')->execute([$gatewayOrder['id'], $orderId]);

    return [
        'order_number' => $orderNumber,
        'payment' => [
            'provider' => 'razorpay',
            'key_id' => $keys['id'],
            'order_id' => $gatewayOrder['id'],
            'amount' => $total,
            'currency' => 'INR',
            'name' => $settings['store_name'] ?: 'Nivis Labs',
        ],
        'quote' => $public,
    ];
});
