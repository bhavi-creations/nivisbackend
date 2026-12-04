<?php

require_once __DIR__ . '/admin-session.php';

if (empty($_SESSION['admin_id'])) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        http_response_code(403);
        exit('Unauthorized access.');
    }
    header('Location: login.php');
    exit;
}
