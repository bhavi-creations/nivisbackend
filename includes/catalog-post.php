<?php

function requireCatalogPost(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        exit('Method not allowed.');
    }

    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf_token'])
        || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        exit('Invalid security token. Reload the form and try again.');
    }
}

function catalogPostText(array $input, string $field, string $label, int $maxLength, string $default = ''): string
{
    $value = $input[$field] ?? $default;
    if (!is_string($value) || mb_strlen($value, 'UTF-8') > $maxLength || !mb_check_encoding($value, 'UTF-8')) {
        throw new InvalidArgumentException("Enter a valid $label.");
    }
    return trim($value);
}

function catalogPostChoice(array $input, string $field, string $label, array $choices, string $default = ''): string
{
    $value = catalogPostText($input, $field, $label, 50, $default);
    if (!in_array($value, $choices, true)) {
        throw new InvalidArgumentException("Select a valid $label.");
    }
    return $value;
}

function catalogPostInteger(mixed $value, string $label, int $min = 0, int $max = 4294967295): int
{
    $integer = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => $min, 'max_range' => $max],
    ]);
    if ($integer === false) {
        throw new InvalidArgumentException("Enter a valid $label.");
    }
    return $integer;
}

function catalogPostDecimal(mixed $value, string $label, int $wholeDigits = 10, int $precision = 2): string
{
    if (!is_string($value)
        || !preg_match('/^(?:[0-9]{1,' . $wholeDigits . '}(?:\.[0-9]{1,' . $precision
            . '})?|\.[0-9]{1,' . $precision . '})$/D', $value)) {
        throw new InvalidArgumentException("Enter a valid $label.");
    }
    return $value;
}

function catalogReturn(string $page, string $status, string $message): never
{
    $_SESSION[$status] = $message;
    header('Location: ' . $page, true, 303);
    exit;
}
