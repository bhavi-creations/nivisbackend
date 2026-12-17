<?php

// POST { order_number, razorpay_order_id, razorpay_payment_id, razorpay_signature }
// Verifies the Razorpay checkout signature, confirms the payment with Razorpay
// (capturing it if it is only authorized), then marks the order paid, reduces
// stock and counts the coupon use. Safe to call again for the same payment.
// -> { order_number, payment_status, grand_total }

require_once __DIR__ . '/../includes/checkout-pricing.php';
require_once __DIR__ . '/../includes/razorpay-gateway.php';

checkoutApiRun(static function (array $input): array {
    $orderNumber = checkoutApiString($input, 'order_number', 50);
    $gatewayOrderId = checkoutApiString($input, 'razorpay_order_id', 150);
    $paymentId = checkoutApiString($input, 'razorpay_payment_id', 150);
    $signature = checkoutApiString($input, 'razorpay_signature', 256);

    require __DIR__ . '/../includes/db.php';

    $find = $pdo->prepare('SELECT id, order_number, coupon_code, grand_total, currency, payment_status,
        razorpay_order_id, razorpay_payment_id FROM orders WHERE order_number = ? LIMIT 1');
    $find->execute([$orderNumber]);
    $order = $find->fetch();
    if ($order === false || !hash_equals((string) $order['razorpay_order_id'], $gatewayOrderId)) {
        throw new CheckoutApiError('This payment does not match the order.', 404);
    }
    $paid = static fn(array $order): array => [
        'order_number' => $order['order_number'],
        'payment_status' => 'captured',
        'grand_total' => $order['grand_total'],
    ];
    if ($order['payment_status'] === 'captured') {
        if (hash_equals((string) $order['razorpay_payment_id'], $paymentId)) {
            return $paid($order);
        }
        throw new CheckoutApiError('This order has already been paid.', 409);
    }
    if ($order['payment_status'] !== 'pending') {
        throw new CheckoutApiError('This order can no longer be paid. Please place a new order.', 409);
    }

    if (!razorpaySignatureValid($gatewayOrderId, $paymentId, $signature)) {
        throw new CheckoutApiError('The payment could not be verified.', 422);
    }

    // The signature proves the payment belongs to this Razorpay order; confirm
    // its amount and status with Razorpay before treating the order as paid.
    $amount = storePaise($order['grand_total']);
    $gateway = static function (string $method, string $path, ?array $payload = null) use ($orderNumber): array {
        try {
            return razorpayRequest($method, $path, $payload);
        } catch (RuntimeException $e) {
            error_log('NIVIS payment ' . $orderNumber . ': ' . $e->getMessage());
            throw new CheckoutApiError('Payment confirmation is pending. Please retry in a moment.', 502);
        }
    };
    $payment = $gateway('GET', 'payments/' . rawurlencode($paymentId));
    if (($payment['order_id'] ?? '') !== $gatewayOrderId || (int) ($payment['amount'] ?? 0) !== $amount
        || strtoupper((string) ($payment['currency'] ?? '')) !== $order['currency']) {
        error_log('NIVIS payment ' . $orderNumber . ': Razorpay payment ' . $paymentId . ' does not match the order.');
        throw new CheckoutApiError('The payment does not match the order total.', 422);
    }
    if (($payment['status'] ?? '') === 'authorized') {
        $payment = $gateway('POST', 'payments/' . rawurlencode($paymentId) . '/capture',
            ['amount' => $amount, 'currency' => $order['currency']]);
    }
    if (($payment['status'] ?? '') !== 'captured') {
        throw new CheckoutApiError('The payment was not completed.', 422);
    }

    $pdo->beginTransaction();
    try {
        $markPaid = $pdo->prepare("UPDATE orders SET payment_status = 'captured', order_status = 'confirmed',
            razorpay_payment_id = ? WHERE id = ? AND payment_status = 'pending'");
        $markPaid->execute([$paymentId, $order['id']]);
        if ($markPaid->rowCount() === 1) {
            $pdo->prepare('UPDATE products p JOIN order_items i ON i.product_id = p.id
                SET p.quantity = GREATEST(CAST(p.quantity AS SIGNED) - i.quantity, 0)
                WHERE i.order_id = ? AND p.manage_stock = 1')->execute([$order['id']]);
            if ($order['coupon_code'] !== null) {
                $pdo->prepare('UPDATE coupons SET used_times = used_times + 1 WHERE coupon_code = ?')
                    ->execute([$order['coupon_code']]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return $paid($order);
});
