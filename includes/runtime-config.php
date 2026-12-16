<?php

const NIVIS_PRODUCTION_CONFIG = __DIR__ . '/../config.production.php';
const NIVIS_LOCAL_CONFIG = __DIR__ . '/../config.local.php';

function nivisPrivateDatabaseFile(): ?string
{
    $path = getenv('NIVIS_DB_CONFIG_FILE');
    return is_string($path) && $path !== '' ? $path : null;
}

function nivisDatabaseConfigPath(string $environment): string
{
    return nivisPrivateDatabaseFile()
        ?? ($environment === 'local' && is_file(NIVIS_LOCAL_CONFIG) ? NIVIS_LOCAL_CONFIG : NIVIS_PRODUCTION_CONFIG);
}

function nivisIsLocalRequest(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?$/iD', $_SERVER['HTTP_HOST'] ?? '') === 1;
}

function nivisAppEnvironment(): string
{
    $environment = getenv('NIVIS_APP_ENV');
    if (is_string($environment) && $environment !== '') {
        return $environment;
    }

    if (nivisPrivateDatabaseFile() !== null || is_file(NIVIS_PRODUCTION_CONFIG)) {
        return 'production';
    }
    return PHP_SAPI === 'cli' || nivisIsLocalRequest() ? 'local' : 'production';
}
