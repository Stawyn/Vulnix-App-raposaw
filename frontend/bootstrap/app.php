<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$storagePath = rtrim(
    (string) (
        $_SERVER['LARAVEL_STORAGE_PATH']
        ?? $_ENV['LARAVEL_STORAGE_PATH']
        ?? getenv('LARAVEL_STORAGE_PATH')
        ?: sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vulnix-storage'
    ),
    "\\/"
);

foreach ([
    $storagePath,
    $storagePath . DIRECTORY_SEPARATOR . 'app',
    $storagePath . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'private',
    $storagePath . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'public',
    $storagePath . DIRECTORY_SEPARATOR . 'framework',
    $storagePath . DIRECTORY_SEPARATOR . 'framework' . DIRECTORY_SEPARATOR . 'cache',
    $storagePath . DIRECTORY_SEPARATOR . 'framework' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'data',
    $storagePath . DIRECTORY_SEPARATOR . 'framework' . DIRECTORY_SEPARATOR . 'sessions',
    $storagePath . DIRECTORY_SEPARATOR . 'framework' . DIRECTORY_SEPARATOR . 'views',
    $storagePath . DIRECTORY_SEPARATOR . 'logs',
] as $directory) {
    if (! is_dir($directory)) {
        @mkdir($directory, 0777, true);
    }
}

putenv("LARAVEL_STORAGE_PATH={$storagePath}");
$_ENV['LARAVEL_STORAGE_PATH'] = $storagePath;
$_SERVER['LARAVEL_STORAGE_PATH'] = $storagePath;

$_ENV['SESSION_DRIVER'] ??= 'file';
$_SERVER['SESSION_DRIVER'] ??= 'file';
$_ENV['CACHE_STORE'] ??= 'file';
$_SERVER['CACHE_STORE'] ??= 'file';

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\VulnixActionLogger::class,
            \App\Http\Middleware\EnsureVulnixAuthenticated::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

$app->useStoragePath($storagePath);

return $app;
