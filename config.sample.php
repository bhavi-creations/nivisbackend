<?php
// Copy this file to config.php (same folder) on the server and fill in real values.
// config.php is git-ignored. Never commit real keys.
return [
    // Public URL of this backend, without a trailing slash (e.g. https://admin.nivislabs.in)
    'base_url' => 'https://admin.nivislabs.in',

    // The storefront that calls this API (used for CORS and links in emails)
    'store_url' => 'https://nivislabs.in',

    'db' => [
        'host' => 'localhost',
        'name' => 'nivis_shop',
        'user' => 'nivis_shop_user',
        'pass' => 'CHANGE_ME',
    ],

    // Razorpay: Dashboard → Account & Settings → API Keys
    'razorpay' => [
        'key_id' => 'rzp_test_xxxxxxxxxxxx',
        'key_secret' => 'xxxxxxxxxxxxxxxxxxxx',
        // Dashboard → Webhooks → secret you typed when adding https://admin.nivislabs.in/api/razorpay/webhook
        'webhook_secret' => '',
    ],

    // Shiprocket: Settings → API → Configure → create an API user (not your main login)
    'shiprocket' => [
        'email' => '',
        'password' => '',
        'pickup_location' => 'Home',      // exact pickup location name from Shiprocket
        'auto_create' => true,           // push paid orders to Shiprocket automatically
        'package' => ['length' => 15, 'breadth' => 10, 'height' => 8], // cm
    ],

    // WhatsApp OTP login (Meta WhatsApp Cloud API, authentication template with one {{1}} code variable)
    // provider: 'meta' to send real messages, 'log' to write codes to the PHP error log (testing only)
    'whatsapp' => [
        'provider' => 'meta',
        'phone_number_id' => '',
        'access_token' => '',
        'template_name' => 'login_otp',
        'template_language' => 'en',
        'copy_code_button' => true,      // true for Meta "Authentication" templates with a Copy code button
    ],

    // SMTP for password reset / order emails (optional)
    'smtp' => [
        'host' => 'smtp.gmail.com',
        'port' => 587,
        'user' => '',
        'pass' => '',
        'from_name' => 'Nivis Labs',
    ],

    // Long random string. Generate once: php -r "echo bin2hex(random_bytes(32));"
    'app_secret' => 'CHANGE_ME_TO_A_LONG_RANDOM_STRING',

    // true shows PHP error details in API responses. Keep false on the live server.
    'debug' => false,
];
