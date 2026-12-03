<?php
declare(strict_types=1);

const ACCESS_TOKEN_TTL = 86400;        // 1 day
const REFRESH_TOKEN_TTL = 2592000;     // 30 days
const OTP_TTL = 600;                   // 10 minutes
const OTP_RESEND_AFTER = 60;

function token_issue(int $customerId, string $type, int $ttl): string
{
    $token = bin2hex(random_bytes(32));
    q('INSERT INTO customer_tokens (token_hash, customer_id, type, expires_at) VALUES (?, ?, ?, ?)', [
        hash('sha256', $token), $customerId, $type, date('Y-m-d H:i:s', time() + $ttl),
    ]);
    if (random_int(1, 50) === 1) {
        q('DELETE FROM customer_tokens WHERE expires_at < NOW()');
    }
    return $token;
}

function token_customer(?string $token, string $type): ?array
{
    if (!$token) {
        return null;
    }
    return row(
        'SELECT c.* FROM customer_tokens t JOIN customers c ON c.id = t.customer_id
         WHERE t.token_hash = ? AND t.type = ? AND t.expires_at > NOW() AND c.status = 1',
        [hash('sha256', $token), $type]
    );
}

function issue_session_tokens(array $customer): array
{
    return [
        'accessToken' => token_issue((int) $customer['id'], 'access', ACCESS_TOKEN_TTL),
        'refreshToken' => token_issue((int) $customer['id'], 'refresh', REFRESH_TOKEN_TTL),
    ];
}

function current_customer(): ?array
{
    static $resolved = false;
    static $customer = null;
    if (!$resolved) {
        $resolved = true;
        $customer = token_customer(bearer_token(), 'access');
    }
    return $customer;
}

function require_customer(?string $uuid = null): array
{
    $customer = current_customer();
    if (!$customer) {
        throw new ApiError('Please log in again.', 401);
    }
    if ($uuid !== null && $uuid !== $customer['uuid']) {
        throw new ApiError('You can only change your own account.', 403);
    }
    return $customer;
}

function customer_payload(array $c): array
{
    return [
        'customer_id' => (int) $c['id'],
        'customerId' => (int) $c['id'],
        'uuid' => $c['uuid'],
        'full_name' => $c['full_name'],
        'fullName' => $c['full_name'],
        'email' => $c['email'],
        'phone' => $c['phone'],
    ];
}

function normalize_phone(string $phone): string
{
    $phone = preg_replace('/[^\d+]/', '', $phone);
    if (preg_match('/^[6-9]\d{9}$/', $phone)) {
        $phone = '+91' . $phone;
    }
    if (!preg_match('/^\+[1-9]\d{7,14}$/', $phone)) {
        throw new ApiError('Enter the phone number with its country code, for example +919876543210.', 400);
    }
    return $phone;
}

function otp_request(array $in): array
{
    $phone = normalize_phone((string) ($in['phone'] ?? ''));
    $purpose = ($in['purpose'] ?? '') === 'registration' ? 'registration' : 'signin';
    $exists = row('SELECT id FROM customers WHERE phone = ?', [$phone]);
    if ($purpose === 'signin' && !$exists) {
        throw new ApiError('No account found for this WhatsApp number. Please create an account first.', 404);
    }
    if ($purpose === 'registration' && $exists) {
        throw new ApiError('An account already exists for this WhatsApp number. Please sign in instead.', 409);
    }
    $last = row('SELECT created_at FROM otp_challenges WHERE phone = ? ORDER BY created_at DESC LIMIT 1', [$phone]);
    if ($last && strtotime($last['created_at']) > time() - OTP_RESEND_AFTER) {
        throw new ApiError('Please wait a minute before requesting another code.', 429);
    }
    $recent = (int) row('SELECT COUNT(*) n FROM otp_challenges WHERE phone = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$phone])['n'];
    if ($recent >= 5) {
        throw new ApiError('Too many codes requested. Please try again in an hour.', 429);
    }
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $id = uuid4();
    q('INSERT INTO otp_challenges (id, phone, purpose, code_hash, expires_at) VALUES (?, ?, ?, ?, ?)', [
        $id, $phone, $purpose, hash_hmac('sha256', $code, (string) cfg('app_secret')), date('Y-m-d H:i:s', time() + OTP_TTL),
    ]);
    whatsapp_send_otp($phone, $code);
    return ['challengeId' => $id, 'resendAfter' => OTP_RESEND_AFTER, 'expiresIn' => OTP_TTL];
}

function otp_verify(array $in): array
{
    $phone = normalize_phone((string) ($in['phone'] ?? ''));
    $code = trim((string) ($in['code'] ?? ''));
    $challenge = row('SELECT * FROM otp_challenges WHERE id = ? AND phone = ?', [(string) ($in['challengeId'] ?? ''), $phone]);
    if (!$challenge || (int) $challenge['used'] === 1 || strtotime($challenge['expires_at']) < time()) {
        throw new ApiError('This code has expired. Please request a new code.', 400);
    }
    if ((int) $challenge['attempts'] >= 5) {
        throw new ApiError('Too many wrong attempts. Please request a new code.', 429);
    }
    if (!hash_equals($challenge['code_hash'], hash_hmac('sha256', $code, (string) cfg('app_secret')))) {
        q('UPDATE otp_challenges SET attempts = attempts + 1 WHERE id = ?', [$challenge['id']]);
        throw new ApiError('The verification code is incorrect.', 400);
    }
    q('UPDATE otp_challenges SET used = 1 WHERE id = ?', [$challenge['id']]);

    if ($challenge['purpose'] === 'registration') {
        $reg = (array) ($in['registration'] ?? []);
        $name = trim((string) ($reg['fullName'] ?? ''));
        $email = strtolower(trim((string) ($reg['email'] ?? '')));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ApiError('Enter your name and a valid email.', 400);
        }
        if (row('SELECT id FROM customers WHERE email = ?', [$email])) {
            throw new ApiError('An account already exists with this email. Please sign in with its WhatsApp number.', 409);
        }
        if (row('SELECT id FROM customers WHERE phone = ?', [$phone])) {
            throw new ApiError('An account already exists for this WhatsApp number.', 409);
        }
        q('INSERT INTO customers (uuid, full_name, email, phone) VALUES (?, ?, ?, ?)', [uuid4(), $name, $email, $phone]);
        $customer = row('SELECT * FROM customers WHERE id = ?', [(int) db()->lastInsertId()]);
    } else {
        $customer = row('SELECT * FROM customers WHERE phone = ? AND status = 1', [$phone]);
        if (!$customer) {
            throw new ApiError('No account found for this WhatsApp number.', 404);
        }
    }
    return ['customer' => customer_payload($customer)] + issue_session_tokens($customer);
}

function customer_login_password(array $in): array
{
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    $customer = row('SELECT * FROM customers WHERE email = ? AND status = 1', [$email]);
    if (!$customer || !$customer['password_hash'] || !password_verify((string) ($in['password'] ?? ''), $customer['password_hash'])) {
        throw new ApiError('Invalid email or password.', 401);
    }
    return issue_session_tokens($customer);
}

function customer_register(array $in): array
{
    $name = trim((string) ($in['full_name'] ?? ''));
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    $password = (string) ($in['password'] ?? '');
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
        throw new ApiError('Enter your name, a valid email and a password of at least 8 characters.', 400);
    }
    if (row('SELECT id FROM customers WHERE email = ?', [$email])) {
        throw new ApiError('An account already exists with this email.', 409);
    }
    q('INSERT INTO customers (uuid, full_name, email, password_hash) VALUES (?, ?, ?, ?)', [uuid4(), $name, $email, password_hash($password, PASSWORD_DEFAULT)]);
    return customer_payload(row('SELECT * FROM customers WHERE id = ?', [(int) db()->lastInsertId()]));
}

function customer_update(array $customer, array $in): array
{
    $name = trim((string) ($in['full_name'] ?? $customer['full_name']));
    $email = strtolower(trim((string) ($in['email'] ?? $customer['email'])));
    if ($name === '' || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
        throw new ApiError('Enter a valid name and email.', 400);
    }
    if ($email !== '' && row('SELECT id FROM customers WHERE email = ? AND id <> ?', [$email, $customer['id']])) {
        throw new ApiError('Another account already uses this email.', 409);
    }
    q('UPDATE customers SET full_name = ?, email = ? WHERE id = ?', [$name, $email ?: null, $customer['id']]);
    if (!empty($in['password'])) {
        if (strlen((string) $in['password']) < 8) {
            throw new ApiError('The password must contain at least 8 characters.', 400);
        }
        q('UPDATE customers SET password_hash = ? WHERE id = ?', [password_hash((string) $in['password'], PASSWORD_DEFAULT), $customer['id']]);
    }
    return customer_payload(row('SELECT * FROM customers WHERE id = ?', [$customer['id']]));
}

function customer_address_save(array $customer, array $in, ?string $addressUuid = null): array
{
    $a = clean_address($in);
    if ($a['address_1'] === '' || $a['postcode'] === '') {
        throw new ApiError('Enter the address and PIN code.', 400);
    }
    $isDefault = !empty($in['is_default']) ? 1 : 0;
    if ($isDefault) {
        q('UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?', [$customer['id']]);
    }
    if ($addressUuid !== null) {
        $existing = row('SELECT * FROM customer_addresses WHERE uuid = ? AND customer_id = ?', [$addressUuid, $customer['id']]);
        if (!$existing) {
            throw new ApiError('Address not found.', 404);
        }
        q('UPDATE customer_addresses SET full_name=?, telephone=?, address_1=?, address_2=?, city=?, province=?, country=?, postcode=?, is_default=? WHERE id=?', [
            $a['full_name'], $a['telephone'], $a['address_1'], $a['address_2'], $a['city'], $a['province'], $a['country'], $a['postcode'], $isDefault ?: (int) $existing['is_default'], $existing['id'],
        ]);
        $uuid = $addressUuid;
    } else {
        $uuid = uuid4();
        $hasAny = row('SELECT id FROM customer_addresses WHERE customer_id = ?', [$customer['id']]);
        q('INSERT INTO customer_addresses (uuid, customer_id, full_name, telephone, address_1, address_2, city, province, country, postcode, is_default) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
            $uuid, $customer['id'], $a['full_name'], $a['telephone'], $a['address_1'], $a['address_2'], $a['city'], $a['province'], $a['country'], $a['postcode'], ($isDefault || !$hasAny) ? 1 : 0,
        ]);
    }
    return address_gql(row('SELECT * FROM customer_addresses WHERE uuid = ?', [$uuid]));
}

function customer_reset_request(array $in): array
{
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    $customer = row('SELECT * FROM customers WHERE email = ? AND status = 1', [$email]);
    if ($customer) {
        $token = token_issue((int) $customer['id'], 'reset', 3600);
        $link = rtrim((string) cfg('store_url'), '/') . '/reset_password.php?token=' . $token;
        send_mail($customer['email'], $customer['full_name'], 'Reset your Nivis Labs password',
            "Hello {$customer['full_name']},\n\nUse this link within one hour to set a new password:\n{$link}\n\nIf you did not ask for this, you can ignore this email.\n\nNivis Labs");
    }
    return ['sent' => true];
}

function customer_reset_password(array $in): array
{
    $customer = token_customer((string) ($in['token'] ?? ''), 'reset');
    if (!$customer) {
        throw new ApiError('This reset link has expired. Please request a new one.', 400);
    }
    if (strlen((string) ($in['password'] ?? '')) < 8) {
        throw new ApiError('The password must contain at least 8 characters.', 400);
    }
    q('UPDATE customers SET password_hash = ? WHERE id = ?', [password_hash((string) $in['password'], PASSWORD_DEFAULT), $customer['id']]);
    q('DELETE FROM customer_tokens WHERE token_hash = ?', [hash('sha256', (string) $in['token'])]);
    return ['updated' => true];
}

function current_customer_gql(): ?array
{
    $c = current_customer();
    if (!$c) {
        return null;
    }
    return customer_payload($c) + [
        'addresses' => array_map('address_gql', rows('SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id', [$c['id']])),
        'orders' => static fn() => array_map('order_gql', rows('SELECT * FROM orders WHERE customer_id = ? ORDER BY id DESC', [$c['id']])),
    ];
}

function send_mail(string $to, string $name, string $subject, string $body): bool
{
    $user = (string) cfg('smtp.user', '');
    if ($user === '') {
        log_line('mail', "SMTP not configured; mail to {$to} not sent: {$subject}");
        return false;
    }
    $autoload = BACKEND_ROOT . '/vendor/autoload.php';
    if (is_file($autoload)) {
        require_once $autoload;
    }
    if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        log_line('mail', 'PHPMailer not found; mail not sent.');
        return false;
    }
    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) cfg('smtp.host');
        $mail->Port = (int) cfg('smtp.port', 587);
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = (string) cfg('smtp.pass');
        $mail->SMTPSecure = $mail->Port === 465 ? 'ssl' : 'tls';
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 15;
        $mail->setFrom($user, (string) cfg('smtp.from_name', 'Nivis Labs'));
        $mail->addAddress($to, $name);
        $mail->Subject = $subject;
        $mail->Body = $body;
        $mail->send();
        return true;
    } catch (Throwable $e) {
        log_line('mail', 'Mail failed: ' . $e->getMessage());
        return false;
    }
}
