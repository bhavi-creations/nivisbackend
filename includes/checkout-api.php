<?php

require_once __DIR__ . '/catalog-api.php';

const CHECKOUT_API_MAX_BODY = 65536;

// Runs a public JSON POST endpoint (cart quote, checkout, payment verification).
function checkoutApiRun(callable $handle, bool $public = true): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    if ($public) {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($public && $method === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
    if ($method !== 'POST') {
        header($public ? 'Allow: POST, OPTIONS' : 'Allow: POST');
        catalogApiRespond(['error' => 'Method not allowed.'], 405);
    }
    if (!$public && strcasecmp(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]), 'application/json') !== 0) {
        catalogApiRespond(['error' => 'Send a JSON object.'], 415);
    }

    $raw = file_get_contents('php://input', false, null, 0, CHECKOUT_API_MAX_BODY + 1);
    if ($raw === false || strlen($raw) > CHECKOUT_API_MAX_BODY) {
        catalogApiRespond(['error' => 'The request is too large.'], 413);
    }
    $input = json_decode($raw, true);
    if (!is_array($input)) {
        catalogApiRespond(['error' => 'Send a JSON object.'], 400);
    }

    try {
        catalogApiRespond($handle($input));
    } catch (CheckoutApiError $e) {
        catalogApiRespond(['error' => $e->getMessage()] + $e->details, $e->status);
    } catch (InvalidArgumentException $e) {
        catalogApiRespond(['error' => $e->getMessage()], 400);
    } catch (Throwable $e) {
        error_log($public ? 'NIVIS checkout API error: ' . $e->getMessage() : 'NIVIS account API error: ' . $e->getCode());
        catalogApiRespond(['error' => $public ? 'Checkout is unavailable right now. Please try again.'
            : 'Accounts are unavailable right now. Please try again.'], 500);
    }
}

// An error whose message is safe to show the shopper.
final class CheckoutApiError extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}

function checkoutApiString(array $input, string $key, int $maxLength, bool $required = true): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value) && !is_int($value)) {
        throw new InvalidArgumentException("Enter a valid $key.");
    }
    $value = trim((string) $value);
    if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $maxLength
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
        throw new InvalidArgumentException("Enter a valid $key.");
    }
    if ($required && $value === '') {
        $label = ['full_name' => 'full name', 'address_1' => 'address', 'postcode' => 'pincode'][$key]
            ?? str_replace('_', ' ', $key);
        throw new CheckoutApiError("Enter your $label.", 422);
    }
    return $value;
}
