<?php

use App\Infrastructure\Auth\Http\Middleware\JwtAuthMiddleware;
use App\Infrastructure\Foundation\Exception\GlobalExceptionHandler;
use App\Infrastructure\Foundation\Http\Middleware\RequestIdMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // CORS must run before RequestId so preflight requests are handled early
        $middleware->prepend(HandleCors::class);
        $middleware->append(RequestIdMiddleware::class);

        // Unit 2 — auth.jwt named alias for JWT-protected routes
        $middleware->alias([
            'auth.jwt' => JwtAuthMiddleware::class,
        ]);

        // Disable the default Laravel web middleware group for this API-only app
        $middleware->api(remove: [
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Delegate all exception rendering to GlobalExceptionHandler
        $exceptions->render(
            static fn (\Throwable $e, $request) => app(GlobalExceptionHandler::class)->render($request, $e)
        );
    })
    ->create();
