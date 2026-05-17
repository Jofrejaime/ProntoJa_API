<?php

declare(strict_types=1);

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        $value = getenv($key);

        if ($value === false) {
            return $default;
        }

        $normalized = strtolower((string) $value);

        return match ($normalized) {
            'true', '(true)', '1', 'yes', 'on' => true,
            'false', '(false)', '0', 'no', 'off' => false,
            'null', '(null)' => null,
            default => $value,
        };
    }
}

if (!function_exists('loadEnvFile')) {
    function loadEnvFile(string $path): void
    {
        if (!is_file($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $trimmed, 2);
            $key = trim($key);
            $value = trim($value);

            if ($value !== '') {
                $firstCharacter = $value[0];
                $lastCharacter = $value[strlen($value) - 1];

                if (($firstCharacter === '"' && $lastCharacter === '"') || ($firstCharacter === "'" && $lastCharacter === "'")) {
                    $value = substr($value, 1, -1);
                }
            }

            if (getenv($key) !== false) {
                continue;
            }

            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

loadEnvFile(__DIR__ . '/.env');

date_default_timezone_set('Africa/Luanda');

$appConfig = require __DIR__ . '/config/app.php';
$databaseConfig = require __DIR__ . '/config/database.php';

define('APP_CONFIG', $appConfig);
define('DB_CONFIG', $databaseConfig);

spl_autoload_register(static function (string $class): void {
    $basePath = __DIR__;
    $relativePath = str_replace('\\', DIRECTORY_SEPARATOR, $class) . '.php';
    $paths = [
        $basePath . DIRECTORY_SEPARATOR . $relativePath,
        $basePath . DIRECTORY_SEPARATOR . 'controllers' . DIRECTORY_SEPARATOR . basename($relativePath),
        $basePath . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . basename($relativePath),
        $basePath . DIRECTORY_SEPARATOR . 'middlewares' . DIRECTORY_SEPARATOR . basename($relativePath),
    ];

    foreach ($paths as $path) {
        if (is_file($path)) {
            require_once $path;
            return;
        }
    }
});
