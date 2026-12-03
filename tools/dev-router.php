<?php
// Local testing only:  php -S 127.0.0.1:8090 -t backend/public backend/tools/dev-router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . '/../public' . $path;
if ($path !== '/' && is_file($file) && !str_ends_with($file, '.php')) {
    return false;
}
if (preg_match('#^/admin(/|$)#', $path)) {
    $script = is_file($file) && str_ends_with($file, '.php') ? $file : __DIR__ . '/../public/admin/index.php';
    chdir(dirname($script));
    require $script;
    return true;
}
require __DIR__ . '/../public/index.php';
