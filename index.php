<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

header('Access-Control-Allow-Origin: ' . (string) APP_CONFIG['cors_origin']);
header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept, X-Requested-With');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Credentials: true');

if (APP_CONFIG['debug']) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

set_exception_handler(static function (Throwable $throwable): void {
    Response::error($throwable->getMessage(), 500);
});

$request = new Request();
$router = require __DIR__ . '/routes/api.php';

$router->dispatch($request);
