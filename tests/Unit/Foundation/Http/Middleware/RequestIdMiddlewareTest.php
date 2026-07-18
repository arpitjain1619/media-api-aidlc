<?php

declare(strict_types=1);

namespace Tests\Unit\Foundation\Http\Middleware;

use App\Infrastructure\Foundation\Http\Middleware\RequestIdMiddleware;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Orchestra\Testbench\TestCase;

class RequestIdMiddlewareTest extends TestCase
{
    private const UUID_V4_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    private RequestIdMiddleware $middleware;

    protected function setUp(): void
    {
        parent::setUp();
        $this->middleware = new RequestIdMiddleware();
    }

    public function test_generates_uuid_v4_when_header_is_absent(): void
    {
        $request  = new Request();
        $response = new Response();

        $this->middleware->handle($request, fn () => $response);

        $header = $response->headers->get('X-Request-ID');
        $this->assertNotNull($header);
        $this->assertMatchesRegularExpression(self::UUID_V4_PATTERN, $header);
    }

    public function test_uses_upstream_value_when_header_present(): void
    {
        $request = new Request();
        $request->headers->set('X-Request-ID', 'upstream-id-abc');
        $response = new Response();

        $this->middleware->handle($request, fn () => $response);

        $this->assertSame('upstream-id-abc', $response->headers->get('X-Request-ID'));
    }

    public function test_generated_id_matches_uuid_v4_format(): void
    {
        // Run multiple times to rule out accidental matches
        for ($i = 0; $i < 5; $i++) {
            $request  = new Request();
            $response = new Response();

            $this->middleware->handle($request, fn () => $response);

            $this->assertMatchesRegularExpression(
                self::UUID_V4_PATTERN,
                $response->headers->get('X-Request-ID'),
                'Generated request ID must be a valid UUID v4'
            );
        }
    }

    public function test_empty_header_is_replaced_with_generated_uuid(): void
    {
        $request = new Request();
        $request->headers->set('X-Request-ID', '');
        $response = new Response();

        $this->middleware->handle($request, fn () => $response);

        $header = $response->headers->get('X-Request-ID');
        $this->assertMatchesRegularExpression(self::UUID_V4_PATTERN, $header);
    }

    public function test_request_id_is_injected_into_log_context(): void
    {
        Log::spy();

        $request  = new Request();
        $response = new Response();

        $this->middleware->handle($request, fn () => $response);

        Log::shouldHaveReceived('withContext')
            ->once()
            ->with(\Mockery::on(function (array $context): bool {
                return isset($context['request_id']) && $context['request_id'] !== '';
            }));
    }
}
