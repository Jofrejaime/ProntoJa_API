<?php

declare(strict_types=1);

return [
    'name' => env('APP_NAME', 'ProntoJá API'),
    'env' => env('APP_ENV', 'development'),
    'debug' => (bool) env('APP_DEBUG', true),
    'key' => (string) env('APP_KEY', 'change-me-in-production'),
    'jwt_ttl_minutes' => (int) env('JWT_TTL_MINUTES', 1440),
    'refresh_ttl_days' => (int) env('REFRESH_TTL_DAYS', 30),
    'password_reset_ttl_minutes' => (int) env('PASSWORD_RESET_TTL_MINUTES', 60),
    'cors_origin' => env('CORS_ORIGIN', '*'),
];
