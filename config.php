<?php

$config = [
    'dsn' => 'mysql:host=localhost;dbname=nivis_admin;charset=utf8mb4',
    'user' => 'nivis_user',
    'password' => '',
    'shipping_paise' => 8000,
    'local_admin_setup' => false,
];

$override = __DIR__.'/config.production.php';
if (!is_file($override)) {
    $override = __DIR__.'/config.local.php';
}
if (is_file($override)) {
    $config = array_replace($config, require $override);
    $config['database_config_file'] = basename($override);
} else {
    $config['database_config_file'] = basename(__FILE__);
}
return $config;
