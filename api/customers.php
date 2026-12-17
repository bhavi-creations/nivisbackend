<?php

// Customer accounts for the storefront server only (not for browsers).
// POST { action: 'register', full_name, email, phone, address_line, city, state, postcode, password }
// POST { action: 'login', identifier (email or mobile), password }
// POST { action: 'profile', customer_id }
// -> { customer: { id, full_name, email, phone, address_line, city, state, postcode } }

require_once __DIR__ . '/../includes/customer-accounts.php';

checkoutApiRun(static function (array $input): array {
    if (!customersApiAuthorized()) {
        throw new CheckoutApiError('Not allowed.', 403);
    }

    require __DIR__ . '/../includes/db.php';

    $action = $input['action'] ?? '';
    if ($action === 'register') {
        return ['customer' => customerRegister($pdo, $input)];
    }
    if ($action === 'login') {
        return ['customer' => customerLogin($pdo, $input)];
    }
    if ($action === 'profile') {
        $id = filter_var($input['customer_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $customer = $id === false ? null : customerFind($pdo, $id);
        if ($customer === null || $customer['status'] !== 'active') {
            throw new CheckoutApiError('Account not found.', 404);
        }
        return ['customer' => customerProfile($customer)];
    }
    throw new InvalidArgumentException('Unknown action.');
}, false);
