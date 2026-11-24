<?php
/**
 * Settings from .env, for code that must not keep secrets in source files.
 *
 *   hr3_env('PROD_MAIN_DB_PASS')      // value, or the default when missing/empty
 *   hr3_is_local_env()                // true only when .env says APP_ENV=local
 *
 * Real environment variables (Apache SetEnv, Docker, hosting panel) win over the file.
 * The environment is never guessed from the request (Host header, server name), because
 * the visitor controls those. A missing or unknown APP_ENV means production.
 */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';

function hr3_env(string $key, ?string $default = null): ?string
{
    static $file = null;

    $value = $_ENV[$key] ?? getenv($key);
    if ($value !== false && $value !== null && $value !== '') {
        return (string) $value;
    }

    if ($file === null) {
        $file = [];
        $path = HR3_ROOT . '/.env';
        $content = is_file($path) && is_readable($path) ? (string) file_get_contents($path) : '';
        if ($content !== '') {
            if (!class_exists('Dotenv\\Dotenv') && is_file(HR3_ROOT . '/vendor/autoload.php')) {
                require_once HR3_ROOT . '/vendor/autoload.php';
            }
            try {
                $file = class_exists('Dotenv\\Dotenv') ? Dotenv\Dotenv::parse($content) : hr3_env_parse_simple($content);
            } catch (Throwable $error) {
                error_log('hr3_env: .env could not be parsed by Dotenv, using the simple reader: ' . $error->getMessage());
                $file = hr3_env_parse_simple($content);
            }
        }
    }

    $value = $file[$key] ?? null;
    return ($value === null || $value === '') ? $default : (string) $value;
}

/** KEY=value lines; "#" comments; optional surrounding quotes. */
function hr3_env_parse_simple(string $content): array
{
    $values = [];
    foreach (preg_split('/\R/', $content) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $values[trim($name)] = preg_replace('/^(["\'])(.*)\1$/', '$2', trim($value));
    }
    return $values;
}

function hr3_is_local_env(): bool
{
    return strtolower((string) hr3_env('APP_ENV', 'production')) === 'local';
}
