<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\IdempotencyMiddleware;
use App\Http\Middleware\DemoModeHeader;
use App\Http\Middleware\EnsureActiveShift;
use App\Http\Middleware\EnsureRole;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Middleware untuk semua API request
        $middleware->api(prepend: [
            ForceJsonResponse::class,
            DemoModeHeader::class,
        ]);

        // Alias middleware untuk penggunaan di routes
        $middleware->alias([
            'idempotency' => IdempotencyMiddleware::class,
            'role' => EnsureRole::class,
            'shift.active' => EnsureActiveShift::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
