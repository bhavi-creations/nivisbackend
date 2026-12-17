<?php

// Storefront customer accounts: sign-up, sign-in (email or mobile + password)
// and profile reads. Called only by the storefront server (see customersApiAuthorized).

require_once __DIR__ . '/checkout-api.php';
require_once __DIR__ . '/runtime-config.php';

const CUSTOMER_LOGIN_MAX_FAILURES = 5;
const CUSTOMER_LOGIN_WINDOW_MINUTES = 15;
const CUSTOMER_PASSWORD_MIN = 15;
const CUSTOMER_PASSWORD_MAX_BYTES = 72; // bcrypt ignores anything longer.
const CUSTOMER_DEFAULT_GROUP = 'Registered Customers';
// A real bcrypt hash of a random value, checked when no account matches.
const CUSTOMER_DUMMY_HASH = '$2y$10$csmwFyc18taEWWIqGDD.l.gzYfWDgLzJzM6cRXR17g9Ti/n.LLujG';

/**
 * The storefront proves itself with the X-Nivis-Storefront-Key header matching
 * NIVIS_STOREFRONT_KEY. Without that variable only local requests are accepted.
 */
function customersApiAuthorized(): bool
{
    if (isset($_SERVER['HTTP_ORIGIN']) || isset($_SERVER['HTTP_SEC_FETCH_SITE'])) {
        return false;
    }
    $local = nivisIsLocalRequest();
    if (!$local && (empty($_SERVER['HTTPS']) || strtolower($_SERVER['HTTPS']) === 'off')) {
        return false;
    }
    $key = getenv('NIVIS_STOREFRONT_KEY');
    if (is_string($key) && $key !== '') {
        return hash_equals($key, (string) ($_SERVER['HTTP_X_NIVIS_STOREFRONT_KEY'] ?? ''));
    }
    return $local;
}

/** Returns a 10-digit Indian mobile number, or '' when the value is not one. */
function customerMobile(string $value): string
{
    $digits = preg_replace('/[\s()-]+/', '', $value);
    if (preg_match('/^(?:\+?91|0)?([6-9][0-9]{9})$/', $digits, $match)) {
        return $match[1];
    }
    return '';
}

function customerProfile(array $row): array
{
    return [
        'id' => (string) $row['id'],
        'full_name' => $row['full_name'],
        'email' => $row['email'],
        'phone' => $row['phone'],
        'address_line' => $row['address_line'],
        'city' => $row['city'],
        'state' => $row['state'],
        'postcode' => $row['postcode'],
    ];
}

const CUSTOMER_PROFILE_FIELDS = 'id, full_name, email, phone, address_line, city, state, postcode, password_hash, status';

function customerRegister(PDO $pdo, array $input): array
{
    $name = preg_replace('/\s+/', ' ', checkoutApiString($input, 'full_name', 100));
    $email = mb_strtolower(checkoutApiString($input, 'email', 254), 'UTF-8');
    $phone = customerMobile(checkoutApiString($input, 'phone', 20));
    $address = checkoutApiString($input, 'address_line', 255);
    $city = checkoutApiString($input, 'city', 150, false);
    $state = checkoutApiString($input, 'state', 150);
    $postcode = checkoutApiString($input, 'postcode', 10);
    $password = is_string($input['password'] ?? null) ? $input['password'] : '';

    if (mb_strlen($name, 'UTF-8') < 2) {
        throw new CheckoutApiError('Enter your full name.');
    }
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        throw new CheckoutApiError('Enter a valid email address.');
    }
    if ($phone === '') {
        throw new CheckoutApiError('Enter a valid 10-digit mobile number.');
    }
    if (mb_strlen($address, 'UTF-8') < 5) {
        throw new CheckoutApiError('Enter your full address.');
    }
    if (!preg_match('/^[1-9][0-9]{5}$/', $postcode)) {
        throw new CheckoutApiError('Enter a valid 6-digit pincode.');
    }
    if (!mb_check_encoding($password, 'UTF-8') || str_contains($password, "\0")
        || mb_strlen($password, 'UTF-8') < CUSTOMER_PASSWORD_MIN || strlen($password) > CUSTOMER_PASSWORD_MAX_BYTES
        || customerMobile($password) === $phone) {
        throw new CheckoutApiError('Choose a password with at least 15 characters and at most 72 bytes.');
    }

    $exists = $pdo->prepare('SELECT LOWER(email) = ? AS same_email FROM customers WHERE LOWER(email) = ? OR phone = ? LIMIT 1');
    $exists->execute([$email, $email, $phone]);
    $existing = $exists->fetch();
    if ($existing !== false) {
        throw new CheckoutApiError($existing['same_email']
            ? 'An account with this email already exists. Please log in.'
            : 'An account with this mobile number already exists. Please log in.', 409);
    }

    try {
        $pdo->prepare('INSERT INTO customers (full_name, email, phone, address_line, city, state, postcode,
            password_hash, customer_group, status, last_login_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'active\', NOW())')
            ->execute([$name, $email, $phone, $address, $city === '' ? null : $city, $state, $postcode,
                password_hash($password, PASSWORD_DEFAULT), CUSTOMER_DEFAULT_GROUP]);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? 0) === 1062) {
            throw new CheckoutApiError('An account with this email or mobile number already exists. Please log in.', 409);
        }
        throw $e;
    }

    return customerProfile(customerFind($pdo, (int) $pdo->lastInsertId()));
}

function customerFind(PDO $pdo, int $id): ?array
{
    $query = $pdo->prepare('SELECT ' . CUSTOMER_PROFILE_FIELDS . ' FROM customers WHERE id = ? LIMIT 1');
    $query->execute([$id]);
    return $query->fetch() ?: null;
}

/** Signs in with an email or mobile number and a password. */
function customerLogin(PDO $pdo, array $input): array
{
    $identifier = checkoutApiString($input, 'identifier', 254);
    $password = is_string($input['password'] ?? null) ? $input['password'] : '';
    if ($password === '' || strlen($password) > CUSTOMER_PASSWORD_MAX_BYTES || str_contains($password, "\0")) {
        throw new CheckoutApiError('Enter your password.');
    }

    $phone = customerMobile($identifier);
    $email = mb_strtolower($identifier, 'UTF-8');
    $attemptKey = hash('sha256', $phone !== '' ? 'phone:' . $phone : 'email:' . $email);
    customerLoginLocked($pdo, $attemptKey);

    $query = $pdo->prepare('SELECT ' . CUSTOMER_PROFILE_FIELDS . ' FROM customers WHERE '
        . ($phone !== '' ? 'phone = ?' : 'LOWER(email) = ?') . ' LIMIT 1');
    $query->execute([$phone !== '' ? $phone : $email]);
    $customer = $query->fetch();

    // Verify against a dummy hash when there is no account, so timing does not reveal it.
    $hash = $customer['password_hash'] ?? null;
    $valid = password_verify($password, $hash ?: CUSTOMER_DUMMY_HASH);
    if ($customer === false || !$hash || !$valid) {
        customerLoginFailed($pdo, $attemptKey);
        throw new CheckoutApiError('The email/mobile number or password is incorrect.', 401);
    }
    if ($customer['status'] !== 'active') {
        throw new CheckoutApiError('This account is disabled. Please contact us for help.', 403);
    }

    $pdo->prepare('DELETE FROM customer_login_attempts WHERE identifier_hash = ?')->execute([$attemptKey]);
    $update = 'UPDATE customers SET last_login_at = NOW()';
    $params = [];
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        $update .= ', password_hash = ?';
        $params[] = password_hash($password, PASSWORD_DEFAULT);
    }
    $params[] = $customer['id'];
    $pdo->prepare($update . ' WHERE id = ?')->execute($params);

    return customerProfile($customer);
}

function customerLoginLocked(PDO $pdo, string $attemptKey): void
{
    $query = $pdo->prepare('SELECT TIMESTAMPDIFF(SECOND, NOW(), locked_until) FROM customer_login_attempts
        WHERE identifier_hash = ? AND locked_until > NOW()');
    $query->execute([$attemptKey]);
    $seconds = $query->fetchColumn();
    if ($seconds !== false) {
        $minutes = max(1, (int) ceil(((int) $seconds) / 60));
        throw new CheckoutApiError("Too many failed attempts. Please try again in $minutes minute"
            . ($minutes === 1 ? '' : 's') . '.', 429);
    }
}

function customerLoginFailed(PDO $pdo, string $attemptKey): void
{
    $window = CUSTOMER_LOGIN_WINDOW_MINUTES;
    // Start a new count when the last window has passed; lock once the limit is reached.
    $pdo->prepare("INSERT INTO customer_login_attempts (identifier_hash, failures, first_failed_at)
        VALUES (?, 1, NOW())
        ON DUPLICATE KEY UPDATE
            failures = IF(first_failed_at < NOW() - INTERVAL $window MINUTE, 1, failures + 1),
            first_failed_at = IF(first_failed_at < NOW() - INTERVAL $window MINUTE, NOW(), first_failed_at),
            locked_until = IF(failures >= ?, NOW() + INTERVAL $window MINUTE, NULL)")
        ->execute([$attemptKey, CUSTOMER_LOGIN_MAX_FAILURES]);
}
