<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');

const BACKEND_ROOT = __DIR__ . '/..';

final class ApiError extends RuntimeException
{
    public function __construct(string $message, int $status = 400)
    {
        parent::__construct($message, $status);
    }
}

function cfg(?string $path = null, $default = null)
{
    static $config = null;
    if ($config === null) {
        $file = getenv('NIVIS_BACKEND_CONFIG') ?: BACKEND_ROOT . '/config.php';
        if (!is_file($file)) {
            http_response_code(500);
            header('Content-Type: text/plain');
            exit("Backend not configured: copy config.sample.php to config.php and fill it in.\n");
        }
        $config = require $file;
    }
    if ($path === null) {
        return $config;
    }
    $value = $config;
    foreach (explode('.', $path) as $key) {
        if (!is_array($value) || !array_key_exists($key, $value)) {
            return $default;
        }
        $value = $value[$key];
    }
    return $value;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . cfg('db.host') . ';dbname=' . cfg('db.name') . ';charset=utf8mb4',
            cfg('db.user'),
            cfg('db.pass'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $pdo->exec("SET time_zone = '+05:30'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function uuid4(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function slugify(string $value): string
{
    $value = strtolower(trim(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value);
    return trim((string) $value, '-');
}

function setting(string $name, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (rows('SELECT name, value FROM settings') as $r) {
            $cache[$r['name']] = $r['value'];
        }
    }
    return $cache[$name] ?? $default;
}

function set_setting(string $name, ?string $value): void
{
    q('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$name, $value]);
}

function money(float $value): array
{
    return ['value' => round($value, 2), 'text' => '₹' . number_format($value, 2), 'currency' => 'INR'];
}

function asset_url(?string $path): ?string
{
    if ($path === null || $path === '') {
        return null;
    }
    return preg_match('#^https?://#i', $path) ? $path : '/' . ltrim($path, '/');
}

function json_out($payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function api_ok($data, int $status = 200): never
{
    json_out(['data' => $data], $status);
}

function api_fail(string $message, int $status = 400): never
{
    json_out(['error' => ['status' => $status, 'message' => $message]], $status);
}

function request_json(): array
{
    static $body = null;
    if ($body === null) {
        $decoded = json_decode((string) file_get_contents('php://input'), true);
        $body = is_array($decoded) ? $decoded : ($_POST ?: []);
    }
    return $body;
}

function bearer_token(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp($k, 'Authorization') === 0) {
                $header = $v;
            }
        }
    }
    return preg_match('/^Bearer\s+(\S+)$/i', trim($header), $m) ? $m[1] : null;
}

function http_json(string $method, string $url, ?array $payload = null, array $headers = [], int $timeout = 30): array
{
    $ch = curl_init($url);
    $headers = array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => $timeout,
    ];
    if ($payload !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    return ['status' => $status, 'data' => json_decode((string) $raw, true), 'raw' => (string) $raw, 'error' => $error];
}

function countries(): array
{
    static $list = null;
    if ($list === null) {
        $list = json_decode((string) file_get_contents(__DIR__ . '/countries.json'), true)['data']['countries'] ?? [];
    }
    return $list;
}

/** Normalise a province/state to the "IN-XX" style code used by the storefront. */
function province_code(string $country, string $value): string
{
    $value = trim($value);
    $aliases = ['TS' => 'TG', 'CG' => 'CT', 'UK' => 'UT', 'GO' => 'GA', 'OD' => 'OR'];
    foreach (countries() as $c) {
        if (strcasecmp($c['code'], $country) !== 0) {
            continue;
        }
        $short = strtoupper(preg_replace('/^[A-Z]{2}-/i', '', $value));
        $short = $aliases[$short] ?? $short;
        foreach ($c['provinces'] ?? [] as $p) {
            if (strcasecmp($p['code'], $value) === 0 || strcasecmp($p['name'], $value) === 0
                || strcasecmp($p['code'], $c['code'] . '-' . $short) === 0) {
                return $p['code'];
            }
        }
    }
    return $value;
}

function province_name(string $country, string $code): string
{
    foreach (countries() as $c) {
        if (strcasecmp($c['code'], $country) === 0) {
            foreach ($c['provinces'] ?? [] as $p) {
                if (strcasecmp($p['code'], $code) === 0) {
                    return $p['name'];
                }
            }
        }
    }
    return $code;
}

function country_name(string $code): string
{
    foreach (countries() as $c) {
        if (strcasecmp($c['code'], $code) === 0) {
            return $c['name'];
        }
    }
    return $code;
}

/** Address in the GraphQL shape the storefront reads. */
function address_gql(?array $a): ?array
{
    if (!$a) {
        return null;
    }
    $country = $a['country'] ?? 'IN';
    $province = $a['province'] ?? '';
    return [
        'uuid' => $a['uuid'] ?? null,
        'fullName' => $a['full_name'] ?? '',
        'telephone' => $a['telephone'] ?? '',
        'address1' => $a['address_1'] ?? '',
        'address2' => $a['address_2'] ?? '',
        'city' => $a['city'] ?? '',
        'postcode' => $a['postcode'] ?? '',
        'email' => $a['email'] ?? null,
        'province' => ['code' => $province, 'name' => province_name($country, (string) $province)],
        'country' => ['code' => $country, 'name' => country_name($country)],
        'isDefault' => !empty($a['is_default']),
    ];
}

function clean_address(array $in): array
{
    $pick = static function (array $keys) use ($in): string {
        foreach ($keys as $k) {
            if (isset($in[$k]) && trim((string) $in[$k]) !== '') {
                return trim((string) $in[$k]);
            }
        }
        return '';
    };
    $country = strtoupper($pick(['country']) ?: 'IN');
    return [
        'full_name' => $pick(['full_name', 'fullName', 'name']),
        'telephone' => $pick(['telephone', 'phone']),
        'address_1' => $pick(['address_1', 'address1']),
        'address_2' => $pick(['address_2', 'address2']),
        'city' => $pick(['city']),
        'province' => province_code($country, $pick(['province', 'state'])),
        'country' => $country,
        'postcode' => $pick(['postcode', 'pincode']),
        'email' => $pick(['email']),
    ];
}

function log_line(string $channel, string $message): void
{
    $dir = BACKEND_ROOT . '/storage/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($dir . '/' . $channel . '-' . date('Y-m') . '.log', '[' . date('Y-m-d H:i:s') . '] ' . $message . "\n", FILE_APPEND | LOCK_EX);
}
