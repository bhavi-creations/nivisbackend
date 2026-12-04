<?php

function sanitizeAdminRichText(string $html): string
{
    $autoload = __DIR__ . '/../dependencies/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('Rich text is unavailable. Run composer install in the project folder.');
    }
    require_once $autoload;

    $config = HTMLPurifier_Config::createDefault();
    $config->set(
        'HTML.Allowed',
        'p,br,h1,h2,h3,h4,strong,b,em,i,u,ul,ol,li,blockquote,a[href|title],img[src|alt|width|height],table,thead,tbody,tr,th,td,hr'
    );
    $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
    $config->set('Cache.DefinitionImpl', null);

    return (new HTMLPurifier($config))->purify($html);
}
