<?php

file_put_contents(
    __DIR__ . '/../storage/logs/request-method-debug.log',
    date('Y-m-d H:i:s')
    . ' | METHOD: ' . ($_SERVER['REQUEST_METHOD'] ?? 'MISSING')
    . ' | URI: ' . ($_SERVER['REQUEST_URI'] ?? 'MISSING')
    . ' | SCRIPT: ' . ($_SERVER['SCRIPT_NAME'] ?? 'MISSING')
    . ' | REDIRECT_STATUS: ' . ($_SERVER['REDIRECT_STATUS'] ?? 'NONE')
    . ' | USER_AGENT: ' . ($_SERVER['HTTP_USER_AGENT'] ?? 'NONE')
    . ' | REFERER: ' . ($_SERVER['HTTP_REFERER'] ?? 'NONE')
    . ' | CONTENT_LENGTH: ' . ($_SERVER['CONTENT_LENGTH'] ?? 'NONE')
    . PHP_EOL,
    FILE_APPEND
);

// -----------------------------
// Fix for FastCGI / cgi-fcgi Authorization header
// -----------------------------
if (!isset($_SERVER['HTTP_AUTHORIZATION'])) {
    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $_SERVER['HTTP_AUTHORIZATION'] = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    } elseif (function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        if (!empty($headers['Authorization'])) {
            $_SERVER['HTTP_AUTHORIZATION'] = $headers['Authorization'];
        } elseif (!empty($headers['authorization'])) { // lowercase fallback
            $_SERVER['HTTP_AUTHORIZATION'] = $headers['authorization'];
        }
    }
}

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/*
|--------------------------------------------------------------------------
| Check If Application Is Under Maintenance
|--------------------------------------------------------------------------
|
| If the application is maintenance / demo mode via the "down" command we
| will require this file so that any prerendered template can be shown
| instead of starting the framework, which could cause an exception.
|
*/

if (file_exists(__DIR__.'/../storage/framework/maintenance.php')) {
    require __DIR__.'/../storage/framework/maintenance.php';
}

/*
|--------------------------------------------------------------------------
| Register The Auto Loader
|--------------------------------------------------------------------------
|
| Composer provides a convenient, automatically generated class loader for
| this application. We just need to utilize it! We'll simply require it
| into the script here so we don't need to manually load our classes.
|
*/

require __DIR__.'/../vendor/autoload.php';

/*
|--------------------------------------------------------------------------
| Run The Application
|--------------------------------------------------------------------------
|
| Once we have the application, we can handle the incoming request using
| the application's HTTP kernel. Then, we will send the response back
| to this client's browser, allowing them to enjoy our application.
|
*/

$app = require_once __DIR__.'/../bootstrap/app.php';

$kernel = $app->make(Kernel::class);

$response = tap($kernel->handle(
    $request = Request::capture()
))->send();

$kernel->terminate($request, $response);

