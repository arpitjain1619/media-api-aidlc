<?php

declare(strict_types=1);

namespace Tests\Unit\Auth\Http\Middleware;

use App\Domain\Auth\Contract\TokenGeneratorInterface;
use App\Domain\Auth\Exception\InvalidTokenException;
use App\Infrastructure\Auth\Http\Middleware\JwtAuthMiddleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

class JwtAuthMiddlewareTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_missing_authorization_header_throws_authentication_exception(): void
    {
        $mockGenerator = Mockery::mock(TokenGeneratorInterface::class);
        $mockGenerator->shouldNotReceive('validateAccess');

        $middleware = new JwtAuthMiddleware($mockGenerator);
        $request    = new Request();

        $this->expectException(AuthenticationException::class);
        $middleware->handle($request, static fn () => new Response());
    }

    public function test_malformed_bearer_header_throws_authentication_exception(): void
    {
        $mockGenerator = Mockery::mock(TokenGeneratorInterface::class);
        $mockGenerator->shouldNotReceive('validateAccess');

        $middleware = new JwtAuthMiddleware($mockGenerator);
        $request    = Request::create('/', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Basic dXNlcjpwYXNz']);

        $this->expectException(AuthenticationException::class);
        $middleware->handle($request, static fn () => new Response());
    }

    public function test_invalid_token_throws_authentication_exception(): void
    {
        $mockGenerator = Mockery::mock(TokenGeneratorInterface::class);
        $mockGenerator->shouldReceive('validateAccess')
            ->once()
            ->andThrow(new InvalidTokenException('Invalid token signature.'));

        $middleware = new JwtAuthMiddleware($mockGenerator);
        $request    = Request::create('/', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer bad.token.here']);

        $this->expectException(AuthenticationException::class);
        $middleware->handle($request, static fn () => new Response());
    }

    public function test_valid_token_sets_auth_subject_and_calls_next(): void
    {
        $mockGenerator = Mockery::mock(TokenGeneratorInterface::class);
        $mockGenerator->shouldReceive('validateAccess')
            ->once()
            ->with('valid.jwt.token')
            ->andReturn('client-1');

        $middleware = new JwtAuthMiddleware($mockGenerator);
        $request    = Request::create('/', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer valid.jwt.token']);

        $nextCalled = false;
        $middleware->handle($request, function (Request $req) use (&$nextCalled): Response {
            $nextCalled = true;
            $this->assertSame('client-1', $req->attributes->get('auth_subject'));
            return new Response();
        });

        $this->assertTrue($nextCalled);
    }
}
