<?php

$host = getenv('NIVIS_DB_HOST') ?: '127.0.0.1';
$port = getenv('NIVIS_DB_PORT') ?: '3306';
$dbname = getenv('NIVIS_DB_NAME') ?: 'nivisbackend';
$username = getenv('NIVIS_DB_USER') ?: 'root';
$password = getenv('NIVIS_DB_PASSWORD');

try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password === false ? '' : $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    error_log('NIVIS database connection failed (' . $e->getCode() . ').');
    http_response_code(503);
    echo 'Database connection failed. Check the MySQL service and NIVIS database settings.';
    exit(1);
}
