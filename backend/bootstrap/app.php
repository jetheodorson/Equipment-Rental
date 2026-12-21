<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Enable Laravel Sanctum session authentication for the React SPA.
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Preserve consistent JSON errors for authentication CSRF failures.
        $exceptions->respond(function (Response $response): Response {
            if (
                $response->getStatusCode() === 419
                && request()->is('api/login', 'api/logout')
            ) {
                return response()->json([
                    'error' => 'CSRF token mismatch.',
                ], 419);
            }

            return $response;
        });
    })->create();
