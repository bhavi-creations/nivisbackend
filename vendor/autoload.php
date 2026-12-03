<?php
// Minimal autoloader for the bundled PHPMailer (no Composer needed on the server).
spl_autoload_register(static function (string $class): void {
    $prefix = 'PHPMailer\\PHPMailer\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/phpmailer/phpmailer/src/' . substr($class, strlen($prefix)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
