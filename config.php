<?php

$config = [
    'dsn' => 'mysql:host=localhost;dbname=nivis_admin;charset=utf8mb4',
    'user' => 'nivis_user',
    'password' => '',
    'shipping_paise' => 8000,
    'local_admin_setup' => false,
];

$localConfig = __DIR__.'/config.local.php';
return is_file($localConfig) ? array_replace($config, require $localConfig) : $config;
