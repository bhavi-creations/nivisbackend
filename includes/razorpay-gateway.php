<?php

// Razorpay Orders and Payments API. Keys come only from the server
// environment: RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET.

const RAZORPAY_API_URL = 'https://api.razorpay.com/v1/';

// RAZORPAY_API_URL in the environment points at a stand-in server for local tests.
function razorpayApiUrl(): string
{
    $url = getenv('RAZORPAY_API_URL');
    return is_string($url) && $url !== '' ? rtrim($url, '/') . '/' : RAZORPAY_API_URL;
}

function razorpayKeys(): ?array
{
    $id = getenv('RAZORPAY_KEY_ID');
    $secret = getenv('RAZORPAY_KEY_SECRET');
    if (!is_string($id) || trim($id) === '' || !is_string($secret) || trim($secret) === '') {
        return null;
    }
    return ['id' => trim($id), 'secret' => trim($secret)];
}

/** Calls the Razorpay API and returns the decoded JSON, or throws RuntimeException. */
function razorpayRequest(string $method, string $path, ?array $payload = null): array
{
    $keys = razorpayKeys();
    if ($keys === null) {
        throw new RuntimeException('Razorpay keys are not configured.');
    }

    $curl = curl_init(razorpayApiUrl() . $path);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => $keys['id'] . ':' . $keys['secret'],
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
    ]);
    if ($payload !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload));
    }
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);

    $data = is_string($body) ? json_decode($body, true) : null;
    if ($body === false || $status < 200 || $status >= 300 || !is_array($data)) {
        $reason = $error !== '' ? $error : ($data['error']['description'] ?? "HTTP $status");
        throw new RuntimeException('Razorpay ' . $method . ' ' . strtok($path, '?') . ' failed: ' . $reason);
    }
    return $data;
}

/** True when Razorpay's checkout signature matches this order and payment. */
function razorpaySignatureValid(string $orderId, string $paymentId, string $signature): bool
{
    $keys = razorpayKeys();
    if ($keys === null || $signature === '') {
        return false;
    }
    $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $keys['secret']);
    return hash_equals($expected, strtolower($signature));
}
