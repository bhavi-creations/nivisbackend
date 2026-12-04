<?php

require_once __DIR__ . '/includes/admin-session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    exit('Method not allowed.');

}


$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    empty($_SESSION['logout_csrf']) ||
    !hash_equals($_SESSION['logout_csrf'], $token)
) {

    http_response_code(403);

    exit('Invalid security token.');

}


/* CLEAR SESSION DATA */

$_SESSION = [];


/* REMOVE SESSION COOKIE */

if (ini_get('session.use_cookies')) {

    $params = session_get_cookie_params();

    setcookie(

        session_name(),

        '',

        time() - 42000,

        $params['path'],

        $params['domain'],

        $params['secure'],

        $params['httponly']

    );

}


/* DESTROY SESSION */

session_destroy();


/* REDIRECT LOGIN PAGE */

header('Location: login.php');

exit;
