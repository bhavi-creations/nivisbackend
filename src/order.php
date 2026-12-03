<?php
declare(strict_types=1);

const ORDER_STATUS_LABELS = [
    'new' => 'New', 'processing' => 'Processing', 'shipped' => 'Shipped', 'delivered' => 'Delivered',
    'completed' => 'Completed', 'canceled' => 'Canceled',
];
const PAYMENT_STATUS_LABELS = [
    'pending' => 'Pending', 'paid' => 'Paid', 'failed' => 'Failed', 'refunded' => 'Refunded', 'cod' => 'Cash on Delivery',
];
const SHIPMENT_STATUS_LABELS = [
    'pending' => 'Pending', 'created' => 'Ready to ship', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'canceled' => 'Canceled',
];

function order_activity(int $orderId, string $comment): void
{
    q('INSERT INTO order_activities (order_id, comment) VALUES (?, ?)', [$orderId, mb_substr($comment, 0, 500)]);
}

function order_by_uuid(string $uuid): array
{
    $o = row('SELECT * FROM orders WHERE uuid = ?', [$uuid]);
    if (!$o) {
        throw new ApiError('Order not found.', 404);
    }
    return $o;
}

function cart_checkout(array $cart, array $in): array
{
    $t = cart_totals($cart);
    if (!$t['items']) {
        throw new ApiError('Your cart is empty.', 400);
    }
    $billing = $cart['billing_address'] ? json_decode($cart['billing_address'], true) : null;
    $shipping = $cart['shipping_address'] ? json_decode($cart['shipping_address'], true) : $billing;
    if (!$billing || !$shipping) {
        throw new ApiError('Please add the billing and shipping address.', 400);
    }
    if (!$t['shipping_method']) {
        throw new ApiError('Please choose a shipping method.', 400);
    }
    $payment = $cart['payment_method_code'];
    if (!$payment || !in_array($payment, array_column(payment_methods(), 'code'), true)) {
        throw new ApiError('Please choose a payment method.', 400);
    }
    $customer = current_customer();
    $email = trim((string) ($in['customer']['email'] ?? '')) ?: ($cart['customer_email'] ?: ($billing['email'] ?? ($customer['email'] ?? '')));
    $name = $cart['customer_full_name'] ?: ($billing['full_name'] ?? ($customer['full_name'] ?? ''));
    $phone = $cart['customer_phone'] ?: ($shipping['telephone'] ?? ($billing['telephone'] ?? ''));

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Lock stock rows and re-check availability.
        foreach ($t['items'] as $i) {
            $p = row('SELECT id, name, qty, manage_stock, status FROM products WHERE id = ? FOR UPDATE', [$i['product']['id']]);
            if (!$p || (int) $p['status'] !== 1) {
                throw new ApiError($i['product']['name'] . ' is no longer available.', 409);
            }
            if ($p['manage_stock'] && (int) $p['qty'] < $i['qty']) {
                throw new ApiError('Only ' . max(0, (int) $p['qty']) . ' units of ' . $p['name'] . ' are in stock.', 409);
            }
        }
        $uuid = uuid4();
        q('INSERT INTO orders (uuid, order_number, cart_id, customer_id, customer_full_name, customer_email, customer_phone, coupon, sub_total, discount_amount, shipping_fee, grand_total, total_qty, total_weight_grams, shipping_method_code, shipping_method_name, payment_method_code, payment_method_name, billing_address, shipping_address, payment_status)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $uuid, 'TMP-' . substr($uuid, 0, 12), $cart['id'], $customer['id'] ?? $cart['customer_id'], $name, $email ?: null, $phone ?: null, $t['coupon'],
            $t['sub_total'], $t['discount'], $t['shipping_fee'], $t['grand_total'], $t['total_qty'], $t['total_weight'],
            $t['shipping_method']['code'], $t['shipping_name'], $payment, $cart['payment_method_name'] ?: $payment,
            json_encode($billing, JSON_UNESCAPED_UNICODE), json_encode($shipping, JSON_UNESCAPED_UNICODE), $payment === 'cod' ? 'cod' : 'pending',
        ]);
        $orderId = (int) $pdo->lastInsertId();
        $orderNumber = (string) (10000 + $orderId);
        q('UPDATE orders SET order_number = ? WHERE id = ?', [$orderNumber, $orderId]);
        foreach ($t['items'] as $i) {
            q('INSERT INTO order_items (order_id, product_id, product_sku, product_name, thumbnail, qty, price, line_total, weight_grams) VALUES (?,?,?,?,?,?,?,?,?)', [
                $orderId, $i['product']['id'], $i['product']['sku'], $i['product']['name'], $i['product']['images'][0] ?? null,
                $i['qty'], $i['price'], $i['line_total'], $i['weight'],
            ]);
            // Stock is reserved now; it is returned if the order is canceled.
            q('UPDATE products SET qty = qty - ? WHERE id = ? AND manage_stock = 1', [$i['qty'], $i['product']['id']]);
        }
        if ($t['coupon']) {
            q('UPDATE coupons SET used_count = used_count + 1 WHERE code = ?', [$t['coupon']]);
        }
        q('UPDATE carts SET status = 0 WHERE id = ?', [$cart['id']]);
        order_activity($orderId, 'Order placed (' . ($payment === 'cod' ? 'Cash on Delivery' : 'awaiting online payment') . ').');
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    $order = row('SELECT * FROM orders WHERE id = ?', [$orderId]);
    // A retried checkout replaces this shopper's earlier unpaid attempts, so their stock is not held twice.
    if ($email || $phone) {
        foreach (rows("SELECT * FROM orders WHERE id <> ? AND payment_status = 'pending' AND status = 'new' AND created_at > NOW() - INTERVAL 3 HOUR
                       AND ((? <> '' AND customer_email = ?) OR (? <> '' AND customer_phone = ?))", [$orderId, (string) $email, (string) $email, (string) $phone, (string) $phone]) as $old) {
            order_cancel($old, 'replaced by a new checkout attempt (#' . $order['order_number'] . ')');
        }
    }
    if ($payment === 'cod') {
        q("UPDATE orders SET status = 'processing' WHERE id = ?", [$orderId]);
        $order['status'] = 'processing';
        order_after_confirmed($order);
    }
    return ['uuid' => $order['uuid'], 'order_number' => $order['order_number'], 'orderNumber' => $order['order_number'], 'grand_total' => (float) $order['grand_total']];
}

/** Runs once an order is confirmed (online payment captured, or COD placed). */
function order_after_confirmed(array $order): void
{
    if (cfg('shiprocket.auto_create', true) && cfg('shiprocket.email')) {
        try {
            shiprocket_create_order($order);
        } catch (Throwable $e) {
            q('UPDATE orders SET shiprocket_error = ? WHERE id = ?', [mb_substr($e->getMessage(), 0, 500), $order['id']]);
            order_activity((int) $order['id'], 'Shiprocket order not created: ' . $e->getMessage());
            log_line('shiprocket', 'Order ' . $order['order_number'] . ': ' . $e->getMessage());
        }
    }
    if ($order['customer_email']) {
        $items = rows('SELECT product_name, qty, line_total FROM order_items WHERE order_id = ?', [$order['id']]);
        $lines = implode("\n", array_map(static fn($i) => "- {$i['product_name']} x {$i['qty']}: ₹" . number_format((float) $i['line_total'], 2), $items));
        send_mail($order['customer_email'], (string) $order['customer_full_name'], 'Your Nivis Labs order #' . $order['order_number'],
            "Hello {$order['customer_full_name']},\n\nThank you for your order #{$order['order_number']}.\n\n{$lines}\n\nTotal: ₹" . number_format((float) $order['grand_total'], 2)
            . "\n\nWe will message you when it ships. Track it any time from your account on " . cfg('store_url') . "\n\nNivis Labs");
    }
}

function order_mark_paid(array $order, string $razorpayPaymentId, string $note): array
{
    $pdo = db();
    $pdo->beginTransaction();
    $locked = row('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$order['id']]);
    if ($locked['payment_status'] === 'paid') {
        $pdo->commit();
        return $locked;
    }
    if ($locked['status'] === 'canceled') {
        // Paid after the unpaid order was auto-canceled: reserve the stock again.
        foreach (rows('SELECT product_id, qty FROM order_items WHERE order_id = ?', [$order['id']]) as $i) {
            if ($i['product_id']) {
                q('UPDATE products SET qty = qty - ? WHERE id = ? AND manage_stock = 1', [$i['qty'], $i['product_id']]);
            }
        }
        q("UPDATE orders SET status = 'new' WHERE id = ?", [$order['id']]);
        order_activity((int) $order['id'], 'Payment arrived after automatic cancel; order reopened. Check stock.');
    }
    q("UPDATE orders SET payment_status = 'paid', status = IF(status = 'new', 'processing', status), razorpay_payment_id = ? WHERE id = ?", [$razorpayPaymentId, $order['id']]);
    order_activity((int) $order['id'], $note);
    $pdo->commit();
    $paid = row('SELECT * FROM orders WHERE id = ?', [$order['id']]);
    order_after_confirmed($paid);
    return row('SELECT * FROM orders WHERE id = ?', [$order['id']]);
}

function order_cancel(array $order, string $reason): void
{
    if ($order['status'] === 'canceled') {
        return;
    }
    foreach (rows('SELECT product_id, qty FROM order_items WHERE order_id = ?', [$order['id']]) as $i) {
        if ($i['product_id']) {
            q('UPDATE products SET qty = qty + ? WHERE id = ? AND manage_stock = 1', [$i['qty'], $i['product_id']]);
        }
    }
    if ($order['coupon']) {
        q('UPDATE coupons SET used_count = GREATEST(used_count - 1, 0) WHERE code = ?', [$order['coupon']]);
    }
    q("UPDATE orders SET status = 'canceled' WHERE id = ?", [$order['id']]);
    order_activity((int) $order['id'], 'Order canceled: ' . $reason);
}

function order_gql(array $o): array
{
    $items = rows('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$o['id']]);
    $billing = $o['billing_address'] ? json_decode($o['billing_address'], true) : null;
    $shipping = $o['shipping_address'] ? json_decode($o['shipping_address'], true) : null;
    $trackingUrl = $o['shiprocket_awb'] ? 'https://shiprocket.co/tracking/' . rawurlencode($o['shiprocket_awb']) : '';
    return [
        'orderId' => (int) $o['id'],
        'uuid' => $o['uuid'],
        'orderNumber' => $o['order_number'],
        'currency' => $o['currency'],
        'createdAt' => ['__scalar' => date('c', strtotime($o['created_at'])), 'value' => $o['created_at'], 'text' => date('d M Y, h:i A', strtotime($o['created_at']))],
        'customerFullName' => $o['customer_full_name'],
        'customerEmail' => $o['customer_email'],
        'noShippingRequired' => false,
        'totalQty' => (int) $o['total_qty'],
        'coupon' => $o['coupon'],
        'shippingMethodName' => $o['shipping_method_name'],
        'paymentMethodName' => $o['payment_method_name'],
        'shippingNote' => $o['shipping_note'],
        'subTotal' => money((float) $o['sub_total']),
        'grandTotal' => money((float) $o['grand_total']),
        'shippingFeeInclTax' => money((float) $o['shipping_fee']),
        'discountAmount' => money((float) $o['discount_amount']),
        'totalTaxAmount' => money(0),
        'totalWeight' => ['value' => (int) $o['total_weight_grams'], 'unit' => 'g'],
        'status' => ['code' => $o['status'], 'name' => ORDER_STATUS_LABELS[$o['status']] ?? ucfirst($o['status'])],
        'paymentStatus' => ['code' => $o['payment_status'], 'name' => PAYMENT_STATUS_LABELS[$o['payment_status']] ?? ucfirst($o['payment_status'])],
        'shipmentStatus' => ['code' => $o['shipment_status'], 'name' => SHIPMENT_STATUS_LABELS[$o['shipment_status']] ?? ucfirst($o['shipment_status'])],
        'shipment' => $o['shiprocket_order_id'] ? [
            'trackingNumber' => $o['shiprocket_awb'],
            'shiprocketTrackingUrl' => $trackingUrl,
            'shiprocketCourierName' => $o['shiprocket_courier'],
            'shiprocketStatus' => $o['shiprocket_status'],
        ] : null,
        'items' => array_map(static fn($i) => [
            'productName' => $i['product_name'],
            'productSku' => $i['product_sku'],
            'thumbnail' => asset_url($i['thumbnail']),
            'qty' => (int) $i['qty'],
            'productPrice' => money((float) $i['price']),
            'lineTotal' => money((float) $i['line_total']),
        ], $items),
        'shippingAddress' => address_gql($shipping),
        'billingAddress' => address_gql($billing),
        'activities' => array_map(static fn($a) => [
            'comment' => $a['comment'],
            'createdAt' => ['__scalar' => date('c', strtotime($a['created_at'])), 'value' => $a['created_at'], 'text' => date('d M Y, h:i A', strtotime($a['created_at']))],
        ], rows('SELECT * FROM order_activities WHERE order_id = ? ORDER BY id DESC', [$o['id']])),
    ];
}
