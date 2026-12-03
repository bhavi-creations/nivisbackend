<?php
declare(strict_types=1);

/* ---------------------------------------------------------------- Razorpay */

function razorpay_api(string $method, string $path, ?array $payload = null): array
{
    $ch = curl_init('https://api.razorpay.com/v1/' . ltrim($path, '/'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_USERPWD => cfg('razorpay.key_id') . ':' . cfg('razorpay.key_secret'),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $payload !== null ? json_encode($payload) : null,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $data = json_decode((string) $raw, true);
    if ($err || $status < 200 || $status >= 300 || !is_array($data)) {
        log_line('razorpay', "{$method} {$path} failed ({$status}): " . ($err ?: (string) $raw));
        throw new ApiError($data['error']['description'] ?? 'Razorpay could not be reached. Please try again.', 502);
    }
    return $data;
}

function razorpay_create_for_order(array $order): array
{
    if (!cfg('razorpay.key_id') || !cfg('razorpay.key_secret')) {
        throw new ApiError('Online payment is not configured.', 503);
    }
    if ($order['payment_status'] === 'paid') {
        throw new ApiError('This order is already paid.', 409);
    }
    $amount = (int) round((float) $order['grand_total'] * 100);
    if ($order['razorpay_order_id']) {
        $existing = razorpay_api('GET', 'orders/' . $order['razorpay_order_id']);
        if ((int) $existing['amount'] === $amount && $existing['status'] !== 'paid') {
            return razorpay_order_payload($existing);
        }
    }
    $rp = razorpay_api('POST', 'orders', [
        'amount' => $amount,
        'currency' => $order['currency'] ?: 'INR',
        'receipt' => 'order_' . $order['order_number'],
        'notes' => ['order_uuid' => $order['uuid'], 'order_number' => $order['order_number']],
    ]);
    q('UPDATE orders SET razorpay_order_id = ? WHERE id = ?', [$rp['id'], $order['id']]);
    return razorpay_order_payload($rp);
}

function razorpay_order_payload(array $rp): array
{
    return [
        'razorpayOrderId' => $rp['id'],
        'keyId' => cfg('razorpay.key_id'),
        'amount' => (int) $rp['amount'],
        'currency' => $rp['currency'],
        'status' => $rp['status'],
    ];
}

function razorpay_verify(array $in): array
{
    $order = order_by_uuid((string) ($in['order_id'] ?? ''));
    $rpOrderId = (string) ($in['razorpay_order_id'] ?? '');
    $paymentId = (string) ($in['razorpay_payment_id'] ?? '');
    $signature = (string) ($in['razorpay_signature'] ?? '');
    if ($rpOrderId === '' || $rpOrderId !== $order['razorpay_order_id']) {
        throw new ApiError('Payment does not belong to this order.', 400);
    }
    $expected = hash_hmac('sha256', $rpOrderId . '|' . $paymentId, (string) cfg('razorpay.key_secret'));
    if (!hash_equals($expected, $signature)) {
        order_activity((int) $order['id'], 'Payment signature check failed for ' . $paymentId);
        throw new ApiError('Payment verification failed.', 400);
    }
    $paid = order_mark_paid($order, $paymentId, 'Payment captured via Razorpay (' . $paymentId . ').');
    return ['uuid' => $paid['uuid'], 'orderNumber' => $paid['order_number'], 'paymentStatus' => $paid['payment_status']];
}

/** Razorpay webhook: marks orders paid even if the customer closed the browser. */
function razorpay_webhook(): array
{
    $raw = (string) file_get_contents('php://input');
    $secret = (string) cfg('razorpay.webhook_secret', '');
    $signature = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';
    if ($secret === '' || !hash_equals(hash_hmac('sha256', $raw, $secret), $signature)) {
        throw new ApiError('Invalid webhook signature.', 400);
    }
    $event = json_decode($raw, true);
    $payment = $event['payload']['payment']['entity'] ?? null;
    if (in_array($event['event'] ?? '', ['payment.captured', 'order.paid'], true) && $payment) {
        $order = row('SELECT * FROM orders WHERE razorpay_order_id = ?', [(string) $payment['order_id']]);
        if ($order && (int) $payment['amount'] === (int) round((float) $order['grand_total'] * 100)) {
            order_mark_paid($order, (string) $payment['id'], 'Payment confirmed by Razorpay webhook (' . $payment['id'] . ').');
        }
    }
    return ['received' => true];
}

/* -------------------------------------------------------------- Shiprocket */

function shiprocket_token(bool $refresh = false): string
{
    $token = setting('shiprocket_token');
    $expires = (int) setting('shiprocket_token_expires', '0');
    if (!$refresh && $token && $expires > time() + 3600) {
        return $token;
    }
    $res = http_json('POST', rtrim((string) cfg('shiprocket.api_base', 'https://apiv2.shiprocket.in/v1/external'), '/') . '/auth/login', [
        'email' => cfg('shiprocket.email'),
        'password' => cfg('shiprocket.password'),
    ]);
    if (empty($res['data']['token'])) {
        log_line('shiprocket', 'Login failed (' . $res['status'] . '): ' . $res['raw']);
        throw new RuntimeException('Shiprocket login failed. Check the API user email and password.');
    }
    set_setting('shiprocket_token', $res['data']['token']);
    set_setting('shiprocket_token_expires', (string) (time() + 9 * 86400)); // tokens last 10 days
    return $res['data']['token'];
}

function shiprocket_api(string $method, string $path, ?array $payload = null): array
{
    $call = static fn(string $token) => http_json($method, rtrim((string) cfg('shiprocket.api_base', 'https://apiv2.shiprocket.in/v1/external'), '/') . '/' . ltrim($path, '/'), $payload, ['Authorization: Bearer ' . $token]);
    $res = $call(shiprocket_token());
    if ($res['status'] === 401) {
        $res = $call(shiprocket_token(true));
    }
    return $res;
}

function shiprocket_create_order(array $order): array
{
    if ($order['shiprocket_order_id']) {
        return ['shiprocket_order_id' => $order['shiprocket_order_id']];
    }
    if ($order['payment_status'] !== 'paid' && $order['payment_status'] !== 'cod') {
        throw new RuntimeException('Order is not paid yet.');
    }
    $billing = json_decode((string) $order['billing_address'], true) ?: [];
    $shipping = json_decode((string) $order['shipping_address'], true) ?: $billing;
    $split = static function (string $name): array {
        $parts = preg_split('/\s+/', trim($name), 2);
        return [$parts[0] ?? '', $parts[1] ?? ''];
    };
    $phone = static function (?string $p): string {
        $d = preg_replace('/\D/', '', (string) $p);
        return strlen($d) > 10 ? substr($d, -10) : $d;
    };
    [$bf, $bl] = $split($billing['full_name'] ?? (string) $order['customer_full_name']);
    [$sf, $sl] = $split($shipping['full_name'] ?? (string) $order['customer_full_name']);
    $items = rows('SELECT * FROM order_items WHERE order_id = ?', [$order['id']]);
    $package = (array) cfg('shiprocket.package', []);
    $payload = [
        'order_id' => $order['order_number'],
        'order_date' => date('Y-m-d H:i', strtotime($order['created_at'])),
        'pickup_location' => cfg('shiprocket.pickup_location', 'Primary'),
        'billing_customer_name' => $bf,
        'billing_last_name' => $bl,
        'billing_address' => $billing['address_1'] ?? '',
        'billing_address_2' => $billing['address_2'] ?? '',
        'billing_city' => $billing['city'] ?? '',
        'billing_pincode' => $billing['postcode'] ?? '',
        'billing_state' => province_name($billing['country'] ?? 'IN', (string) ($billing['province'] ?? '')),
        'billing_country' => country_name($billing['country'] ?? 'IN'),
        'billing_email' => $billing['email'] ?? ($order['customer_email'] ?? ''),
        'billing_phone' => $phone($billing['telephone'] ?? $order['customer_phone']),
        'shipping_is_billing' => false,
        'shipping_customer_name' => $sf,
        'shipping_last_name' => $sl,
        'shipping_address' => $shipping['address_1'] ?? '',
        'shipping_address_2' => $shipping['address_2'] ?? '',
        'shipping_city' => $shipping['city'] ?? '',
        'shipping_pincode' => $shipping['postcode'] ?? '',
        'shipping_state' => province_name($shipping['country'] ?? 'IN', (string) ($shipping['province'] ?? '')),
        'shipping_country' => country_name($shipping['country'] ?? 'IN'),
        'shipping_email' => $shipping['email'] ?? ($order['customer_email'] ?? ''),
        'shipping_phone' => $phone($shipping['telephone'] ?? $order['customer_phone']),
        'order_items' => array_map(static fn($i) => [
            'name' => $i['product_name'], 'sku' => $i['product_sku'], 'units' => (int) $i['qty'], 'selling_price' => (float) $i['price'],
        ], $items),
        'payment_method' => $order['payment_status'] === 'cod' ? 'COD' : 'Prepaid',
        'shipping_charges' => (float) $order['shipping_fee'],
        'total_discount' => (float) $order['discount_amount'],
        'sub_total' => (float) $order['sub_total'],
        'length' => (float) ($package['length'] ?? 15),
        'breadth' => (float) ($package['breadth'] ?? 10),
        'height' => (float) ($package['height'] ?? 8),
        'weight' => max(0.05, round((int) $order['total_weight_grams'] / 1000, 3)),
    ];
    $res = shiprocket_api('POST', 'orders/create/adhoc', $payload);
    $data = $res['data'] ?? [];
    if ($res['status'] < 200 || $res['status'] >= 300 || empty($data['order_id'])) {
        $msg = $data['message'] ?? 'HTTP ' . $res['status'];
        if (!empty($data['errors'])) {
            $msg .= ' ' . json_encode($data['errors'], JSON_UNESCAPED_UNICODE);
        }
        throw new RuntimeException('Shiprocket rejected the order: ' . $msg);
    }
    q("UPDATE orders SET shiprocket_order_id = ?, shiprocket_shipment_id = ?, shiprocket_awb = ?, shiprocket_courier = ?, shiprocket_status = ?, shiprocket_error = NULL, shipment_status = 'created' WHERE id = ?", [
        (string) $data['order_id'], (string) ($data['shipment_id'] ?? ''), $data['awb_code'] ?: null, $data['courier_name'] ?: null, $data['status'] ?? 'NEW', $order['id'],
    ]);
    order_activity((int) $order['id'], 'Shiprocket order created (#' . $data['order_id'] . ').');
    return $data;
}

/** Pulls AWB, courier and status from Shiprocket and updates the order. */
function shiprocket_sync(array $order): array
{
    if (!$order['shiprocket_order_id']) {
        return $order;
    }
    $res = shiprocket_api('GET', 'orders/show/' . rawurlencode($order['shiprocket_order_id']));
    $d = $res['data']['data'] ?? null;
    if (!is_array($d)) {
        throw new RuntimeException('Shiprocket did not return this order (HTTP ' . $res['status'] . ').');
    }
    $shipment = $d['shipments'] ?? [];
    $awb = $shipment['awb'] ?? ($d['awb_data']['awb'] ?? null);
    $courier = $shipment['courier'] ?? ($d['courier_name'] ?? null);
    $status = (string) ($d['status'] ?? '');
    $upper = strtoupper($status);
    $shipmentStatus = $order['shipment_status'];
    $orderStatus = $order['status'];
    if (str_contains($upper, 'DELIVERED') && !str_contains($upper, 'UNDELIVERED') && !str_contains($upper, 'RTO')) {
        $shipmentStatus = 'delivered';
        $orderStatus = $order['status'] === 'canceled' ? 'canceled' : 'delivered';
    } elseif (str_contains($upper, 'CANCEL')) {
        $shipmentStatus = 'canceled';
    } elseif ($awb && preg_match('/SHIPPED|TRANSIT|PICKED|OUT FOR DELIVERY|DISPATCH/', $upper)) {
        $shipmentStatus = 'shipped';
        $orderStatus = in_array($order['status'], ['new', 'processing'], true) ? 'shipped' : $order['status'];
    }
    if ($status !== $order['shiprocket_status'] || $awb !== $order['shiprocket_awb']) {
        order_activity((int) $order['id'], 'Shipment update: ' . ($status ?: 'unknown') . ($awb ? ' (AWB ' . $awb . ')' : ''));
    }
    q('UPDATE orders SET shiprocket_awb = ?, shiprocket_courier = ?, shiprocket_status = ?, shipment_status = ?, status = ? WHERE id = ?', [
        $awb ?: $order['shiprocket_awb'], $courier ?: $order['shiprocket_courier'], $status ?: $order['shiprocket_status'], $shipmentStatus, $orderStatus, $order['id'],
    ]);
    return row('SELECT * FROM orders WHERE id = ?', [$order['id']]);
}

/* ------------------------------------------------------- WhatsApp (OTP) */

function whatsapp_send_otp(string $phone, string $code): void
{
    $provider = (string) cfg('whatsapp.provider', 'log');
    if ($provider === 'log') {
        log_line('otp', "OTP for {$phone}: {$code}");
        return;
    }
    $res = http_json('POST', 'https://graph.facebook.com/v20.0/' . cfg('whatsapp.phone_number_id') . '/messages', [
        'messaging_product' => 'whatsapp',
        'to' => ltrim($phone, '+'),
        'type' => 'template',
        'template' => [
            'name' => cfg('whatsapp.template_name', 'login_otp'),
            'language' => ['code' => cfg('whatsapp.template_language', 'en')],
            'components' => array_values(array_filter([
                ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
                cfg('whatsapp.copy_code_button', true)
                    ? ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]]
                    : null,
            ])),
        ],
    ], ['Authorization: Bearer ' . cfg('whatsapp.access_token')]);
    if ($res['status'] < 200 || $res['status'] >= 300) {
        log_line('otp', 'WhatsApp send failed (' . $res['status'] . '): ' . $res['raw']);
        throw new ApiError('We could not send the WhatsApp code. Please try again shortly.', 502);
    }
}
