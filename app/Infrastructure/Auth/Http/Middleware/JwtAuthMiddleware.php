<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth\Http\Middleware;

use App\Domain\Auth\Contract\TokenGeneratorInterface;
use App\Domain\Auth\Exception\InvalidTokenException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class JwtAuthMiddleware
{
    public function __construct(
        private readonly TokenGeneratorInterface $tokenGenerator,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $authorization = $request->header('Authorization', '');

        if (!is_string($authorization) || !str_starts_with($authorization, 'Bearer ')) {
            throw new AuthenticationException('Unauthenticated.');
        }

        $token = substr($authorization, 7);

        try {
            $subject = $this->tokenGenerator->validateAccess($token);
        } catch (InvalidTokenException $e) {
            throw new AuthenticationException('Unauthenticated.');
        }

        $request->attributes->set('auth_subject', $subject);

        return $next($request);
    }
}
