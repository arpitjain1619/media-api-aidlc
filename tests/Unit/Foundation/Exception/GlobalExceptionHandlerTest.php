<?php

declare(strict_types=1);

namespace Tests\Unit\Foundation\Exception;

use App\Domain\Auth\Exception\InvalidCredentialsException;
use App\Domain\Auth\Exception\InvalidTokenException;
use App\Domain\Media\Exception\FileSizeLimitExceededException;
use App\Domain\Media\Exception\FileNotFoundException;
use App\Domain\Media\Exception\InvalidMimeTypeException;
use App\Domain\Media\Exception\StorageException;
use App\Infrastructure\Foundation\Exception\GlobalExceptionHandler;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Mockery;
use Orchestra\Testbench\TestCase;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class GlobalExceptionHandlerTest extends TestCase
{
    private GlobalExceptionHandler $handler;
    private Request $request;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handler = $this->app->make(GlobalExceptionHandler::class);
        $this->request = new Request();
        Log::spy();
    }

    public function test_invalid_credentials_exception_returns_401(): void
    {
        $response = $this->handler->render($this->request, new InvalidCredentialsException('Bad creds'));
        $body     = json_decode($response->getContent(), true);

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('INVALID_CREDENTIALS', $body['error']['code']);
        $this->assertFalse($body['success']);
    }

    public function test_invalid_token_exception_returns_401(): void
    {
        $response = $this->handler->render($this->request, new InvalidTokenException('Expired'));
        $body     = json_decode($response->getContent(), true);

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('INVALID_TOKEN', $body['error']['code']);
    }

    public function test_authentication_exception_returns_401_unauthenticated(): void
    {
        $response = $this->handler->render($this->request, new AuthenticationException());
        $body     = json_decode($response->getContent(), true);

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('UNAUTHENTICATED', $body['error']['code']);
    }

    public function test_invalid_mime_type_exception_returns_422(): void
    {
        $response = $this->handler->render($this->request, new InvalidMimeTypeException('Bad MIME'));
        $body     = json_decode($response->getContent(), true);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('INVALID_MIME_TYPE', $body['error']['code']);
    }

    public function test_file_size_exceeded_exception_returns_422(): void
    {
        $response = $this->handler->render($this->request, new FileSizeLimitExceededException('Too big'));
        $body     = json_decode($response->getContent(), true);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('FILE_SIZE_EXCEEDED', $body['error']['code']);
    }

    public function test_file_not_found_exception_returns_404(): void
    {
        $response = $this->handler->render($this->request, new FileNotFoundException('Missing'));
        $body     = json_decode($response->getContent(), true);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('FILE_NOT_FOUND', $body['error']['code']);
    }

    public function test_storage_exception_returns_500(): void
    {
        $response = $this->handler->render($this->request, new StorageException('S3 down'));
        $body     = json_decode($response->getContent(), true);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('STORAGE_ERROR', $body['error']['code']);
    }

    public function test_validation_exception_returns_422_with_errors(): void
    {
        $exception = ValidationException::withMessages(['name' => ['The name is required.']]);

        $response = $this->handler->render($this->request, $exception);
        $body     = json_decode($response->getContent(), true);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('VALIDATION_ERROR', $body['error']['code']);
        $this->assertNotEmpty($body['error']['details']);
    }

    public function test_throttle_exception_returns_429(): void
    {
        $response = $this->handler->render($this->request, new TooManyRequestsHttpException(60, 'Rate limited'));
        $body     = json_decode($response->getContent(), true);

        $this->assertSame(429, $response->getStatusCode());
        $this->assertSame('TOO_MANY_REQUESTS', $body['error']['code']);
    }

    public function test_unknown_exception_returns_500_internal_error(): void
    {
        $response = $this->handler->render($this->request, new \RuntimeException('Boom'));
        $body     = json_decode($response->getContent(), true);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('INTERNAL_ERROR', $body['error']['code']);
    }

    public function test_500_response_never_leaks_original_exception_message(): void
    {
        $secretMessage = 'DB password is hunter2';
        $response      = $this->handler->render($this->request, new \RuntimeException($secretMessage));

        $this->assertStringNotContainsString($secretMessage, $response->getContent());
    }

    public function test_all_error_responses_match_envelope_format(): void
    {
        $exceptions = [
            new InvalidCredentialsException('x'),
            new InvalidTokenException('x'),
            new FileNotFoundException('x'),
            new StorageException('x'),
            new \RuntimeException('x'),
        ];

        foreach ($exceptions as $exception) {
            $response = $this->handler->render($this->request, $exception);
            $body     = json_decode($response->getContent(), true);

            $class = get_class($exception);
            $this->assertFalse($body['success'], "success must be false for {$class}");
            $this->assertArrayHasKey('code', $body['error'], "error.code missing for {$class}");
            $this->assertArrayHasKey('message', $body['error'], "error.message missing for {$class}");
            $this->assertArrayHasKey('details', $body['error'], "error.details missing for {$class}");
            $this->assertArrayNotHasKey('data', $body, "data must not exist in error envelope for {$class}");
        }
    }

    public function test_exception_class_is_logged_for_each_exception(): void
    {
        $this->handler->render($this->request, new \RuntimeException('test'));

        Log::shouldHaveReceived('error')
            ->once()
            ->with('Exception caught', Mockery::on(
                fn (array $ctx) => isset($ctx['exception_class']) && $ctx['exception_class'] === \RuntimeException::class
            ));
    }
}
