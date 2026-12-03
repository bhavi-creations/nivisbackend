<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/graphql.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/cart.php';
require_once __DIR__ . '/customer.php';
require_once __DIR__ . '/order.php';
require_once __DIR__ . '/integrations.php';

function graphql_root(): array
{
    return [
        'products' => static fn(array $a) => products_listing((array) ($a['filters'] ?? [])),
        'productsByCategory' => static fn(array $a) => products_by_category_slug((string) ($a['categorySlug'] ?? $a['slug'] ?? '')),
        'product' => static function (array $a) {
            $p = find_product_by_sku((string) ($a['id'] ?? $a['sku'] ?? $a['urlKey'] ?? $a['uuid'] ?? ''));
            return $p && (int) $p['status'] === 1 ? product_gql($p) : null;
        },
        'categories' => static function (array $a) {
            $items = array_values(array_map(static fn($c) => category_gql($c), catalog_categories()));
            return ['items' => $items, 'total' => count($items)];
        },
        'category' => static function (array $a) {
            $needle = (string) ($a['id'] ?? $a['urlKey'] ?? $a['url_key'] ?? '');
            foreach (catalog_categories() as $c) {
                if ((string) $c['id'] === $needle || $c['url_key'] === $needle || $c['uuid'] === $needle) {
                    return category_gql($c);
                }
            }
            return null;
        },
        'cart' => static function (array $a) {
            $id = (string) ($a['id'] ?? $a['cartId'] ?? '');
            $cart = $id !== '' ? row('SELECT * FROM carts WHERE uuid = ?', [$id]) : null;
            return $cart ? cart_gql($cart) : null;
        },
        'widgets' => static function () {
            $items = array_map(static fn($w) => [
                'widgetId' => (int) $w['id'], 'uuid' => $w['uuid'], 'name' => $w['name'], 'type' => $w['type'],
                'settings' => $w['settings'] ? json_decode($w['settings'], true) : [],
            ], rows('SELECT * FROM widgets WHERE status = 1 ORDER BY id'));
            return ['items' => $items, 'total' => count($items)];
        },
        'currentCustomer' => static fn() => current_customer_gql(),
        'order' => static function (array $a) {
            $c = current_customer();
            $o = $c ? row('SELECT * FROM orders WHERE uuid = ? AND customer_id = ?', [(string) ($a['uuid'] ?? $a['id'] ?? ''), $c['id']]) : null;
            return $o ? order_gql($o) : null;
        },
        'countries' => static fn() => countries(),
    ];
}

function handle_api(string $method, string $path): never
{
    $in = request_json();

    // GraphQL
    if ($path === '/graphql' || $path === '/graphql/') {
        $query = (string) ($in['query'] ?? ($_GET['query'] ?? ''));
        $vars = $in['variables'] ?? (isset($_GET['variables']) ? json_decode((string) $_GET['variables'], true) : []);
        json_out((new Gql(graphql_root()))->execute($query, is_array($vars) ? $vars : []));
    }

    $m = static fn(string $pattern) => preg_match('#^' . $pattern . '$#', $path, $mm) ? array_slice($mm, 1) : null;

    // Carts
    if ($method === 'POST' && $path === '/carts') {
        [$cart, $added] = cart_create($in, current_customer());
        api_ok(['cartId' => $cart['uuid'], 'cart_id' => $cart['uuid'], 'items' => $added]);
    }
    if ($method === 'POST' && ($p = $m('/carts?/([0-9a-f-]{36})/items'))) {
        $cart = cart_by_uuid($p[0]);
        api_ok(['item' => cart_add_item($cart, (string) ($in['sku'] ?? ''), (int) ($in['qty'] ?? 1))]);
    }
    if ($method === 'DELETE' && ($p = $m('/carts?/([0-9a-f-]{36})/items/([0-9a-f-]{36})'))) {
        $cart = cart_by_uuid($p[0]);
        q('DELETE FROM cart_items WHERE cart_id = ? AND uuid = ?', [$cart['id'], $p[1]]);
        api_ok(['removed' => true]);
    }
    if ($method === 'POST' && ($p = $m('/carts/([0-9a-f-]{36})/coupons'))) {
        $cart = cart_by_uuid($p[0]);
        $t = cart_totals($cart);
        $c = coupon_check((string) ($in['coupon'] ?? ''), $t['sub_total']);
        q('UPDATE carts SET coupon = ? WHERE id = ?', [$c['code'], $cart['id']]);
        api_ok(['coupon' => $c['code']]);
    }
    if ($method === 'DELETE' && ($p = $m('/carts/([0-9a-f-]{36})/coupons(?:/[^/]*)?'))) {
        $cart = cart_by_uuid($p[0]);
        q('UPDATE carts SET coupon = NULL WHERE id = ?', [$cart['id']]);
        api_ok(['coupon' => null]);
    }
    if ($method === 'POST' && ($p = $m('/carts/([0-9a-f-]{36})/paymentMethods'))) {
        $cart = cart_by_uuid($p[0]);
        $code = (string) ($in['method_code'] ?? '');
        $match = array_values(array_filter(payment_methods(), static fn($x) => $x['code'] === $code));
        if (!$match) {
            throw new ApiError('This payment method is not available.', 400);
        }
        q('UPDATE carts SET payment_method_code = ?, payment_method_name = ? WHERE id = ?', [$code, $match[0]['name'], $cart['id']]);
        api_ok(['method' => $match[0]]);
    }
    if ($method === 'POST' && ($p = $m('/carts/([0-9a-f-]{36})/addresses'))) {
        $cart = cart_by_uuid($p[0]);
        $type = ($in['type'] ?? '') === 'shipping' ? 'shipping' : 'billing';
        $a = clean_address((array) ($in['address'] ?? []));
        if ($a['full_name'] === '' || $a['address_1'] === '' || $a['city'] === '' || $a['postcode'] === '' || $a['province'] === '') {
            throw new ApiError('Please fill in the full name, address, city, state and PIN code.', 400);
        }
        if ($a['country'] === 'IN' && !preg_match('/^[1-9]\d{5}$/', $a['postcode'])) {
            throw new ApiError('Enter a valid 6-digit PIN code.', 400);
        }
        q("UPDATE carts SET {$type}_address = ? WHERE id = ?", [json_encode($a, JSON_UNESCAPED_UNICODE), $cart['id']]);
        if ($type === 'billing' && $a['email'] !== '' && !$cart['customer_email']) {
            q('UPDATE carts SET customer_email = ? WHERE id = ?', [$a['email'], $cart['id']]);
        }
        api_ok(['type' => $type, 'address' => address_gql($a)]);
    }
    if ($method === 'POST' && ($p = $m('/carts/([0-9a-f-]{36})/shippingMethods'))) {
        $cart = cart_by_uuid($p[0]);
        $t = cart_totals($cart);
        $code = (string) ($in['method_code'] ?? '');
        if (!in_array($code, array_column(shipping_methods_for($t['sub_total'], $t['coupon_row']), 'code'), true)) {
            throw new ApiError('This shipping method is not available.', 400);
        }
        q('UPDATE carts SET shipping_method_code = ? WHERE id = ?', [$code, $cart['id']]);
        api_ok(['method' => $code]);
    }
    if ($method === 'POST' && ($p = $m('/carts/([0-9a-f-]{36})/checkout'))) {
        api_ok(cart_checkout(cart_by_uuid($p[0]), $in));
    }

    // Razorpay
    if ($method === 'POST' && $path === '/razorpay/orders') {
        $order = order_by_uuid((string) ($in['order_id'] ?? ''));
        try {
            api_ok(razorpay_create_for_order($order));
        } catch (ApiError $e) {
            if ($order['payment_status'] === 'pending' && $order['status'] === 'new') {
                order_cancel($order, 'online payment could not be started');
                q('UPDATE carts SET status = 1 WHERE id = ?', [$order['cart_id']]); // let the shopper retry with the same cart
            }
            throw $e;
        }
    }
    if ($method === 'POST' && $path === '/razorpay/verify') {
        api_ok(razorpay_verify($in));
    }
    if ($method === 'POST' && $path === '/razorpay/webhook') {
        api_ok(razorpay_webhook());
    }

    // Customers
    if ($method === 'POST' && $path === '/customer/tokens') {
        api_ok(customer_login_password($in));
    }
    if ($method === 'POST' && $path === '/customer/token/refresh') {
        $c = token_customer((string) ($in['refreshToken'] ?? ''), 'refresh');
        if (!$c) {
            throw new ApiError('Your session expired. Please log in again.', 401);
        }
        api_ok(['accessToken' => token_issue((int) $c['id'], 'access', ACCESS_TOKEN_TTL), 'refreshToken' => $in['refreshToken']]);
    }
    if ($method === 'POST' && $path === '/customers') {
        api_ok(customer_register($in));
    }
    if ($method === 'POST' && $path === '/customers/reset-password') {
        api_ok(customer_reset_request($in));
    }
    if ($method === 'POST' && $path === '/customers/password') {
        api_ok(customer_reset_password($in));
    }
    if ($method === 'PATCH' && ($p = $m('/customers/([0-9a-f-]{36})'))) {
        api_ok(customer_update(require_customer($p[0]), $in));
    }
    if ($method === 'POST' && ($p = $m('/customers/([0-9a-f-]{36})/addresses'))) {
        api_ok(customer_address_save(require_customer($p[0]), $in));
    }
    if ($method === 'PATCH' && ($p = $m('/customers/([0-9a-f-]{36})/addresses/([0-9a-f-]{36})'))) {
        api_ok(customer_address_save(require_customer($p[0]), $in, $p[1]));
    }
    if ($method === 'POST' && $path === '/gi-whatsapp/customer/request-code') {
        api_ok(otp_request($in));
    }
    if ($method === 'POST' && $path === '/gi-whatsapp/customer/verify-code') {
        api_ok(otp_verify($in));
    }

    if ($method === 'GET' && ($path === '' || $path === '/' || $path === '/health')) {
        api_ok(['ok' => true, 'time' => date('c')]);
    }
    api_fail('Not found: ' . $method . ' /api' . $path, 404);
}

function api_entry(): never
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $path = preg_replace('#^.*?/api(?=/|$)#', '', $uri);

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $store = rtrim((string) cfg('store_url', ''), '/');
    if ($origin !== '' && ($origin === $store || $origin === str_replace('://', '://www.', $store))) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Headers: Content-Type, Authorization');
        header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
        header('Vary: Origin');
    }
    if ($method === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
    try {
        handle_api($method, $path);
    } catch (ApiError $e) {
        api_fail($e->getMessage(), $e->getCode() ?: 400);
    } catch (Throwable $e) {
        log_line('error', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        api_fail(cfg('debug') ? $e->getMessage() : 'Something went wrong on the server. Please try again.', 500);
    }
}
