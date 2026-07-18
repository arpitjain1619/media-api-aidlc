<?php

declare(strict_types=1);

namespace App\Infrastructure\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\Response;

class RequestIdMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $incomingId = $request->header('X-Request-ID');

        $requestId = (is_string($incomingId) && $incomingId !== '')
            ? $incomingId
            : Uuid::uuid4()->toString();

        Log::withContext(['request_id' => $requestId]);

        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Request-ID', $requestId);

        return $response;
    }
}
