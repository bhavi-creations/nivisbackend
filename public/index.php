<?php
declare(strict_types=1);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if (preg_match('#(^|/)api(/|$)#', $uri)) {
    require __DIR__ . '/../src/api.php';
    api_entry();
}

// Anything else on this domain goes to the admin panel.
header('Location: /admin/', true, 302);
