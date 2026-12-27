<?php

declare(strict_types=1);

use App\Modules\Shared\Exceptions\DemoDataException;
use App\Modules\Shared\Exceptions\InvoiceNotAvailableException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api')
                || $request->is('api/*')
                || $request->expectsJson(),
        );

        $exceptions->dontReport(InvoiceNotAvailableException::class);

        $exceptions->render(function (InvoiceNotAvailableException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => $exception->getMessage(),
                ], 409);
            }

            return null;
        });

        $exceptions->render(function (DemoDataException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => $exception->getMessage(),
                ], 500);
            }

            return null;
        });
    })->create();
