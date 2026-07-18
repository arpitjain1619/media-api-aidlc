<?php

declare(strict_types=1);

namespace Tests\Unit\Foundation\Http\Response;

use App\Infrastructure\Foundation\Http\Response\ApiResponse;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Orchestra\Testbench\TestCase;

class ApiResponseTest extends TestCase
{
    public function test_success_response_has_correct_structure(): void
    {
        $response = ApiResponse::success(['id' => 1]);
        $body     = json_decode($response->getContent(), true);

        $this->assertTrue($body['success']);
        $this->assertArrayHasKey('data', $body);
        $this->assertArrayNotHasKey('error', $body);
    }

    public function test_error_response_has_correct_structure(): void
    {
        $response = ApiResponse::error('SOME_ERROR', 'Something went wrong.');
        $body     = json_decode($response->getContent(), true);

        $this->assertFalse($body['success']);
        $this->assertArrayHasKey('error', $body);
        $this->assertArrayNotHasKey('data', $body);
    }

    public function test_success_returns_200_by_default(): void
    {
        $response = ApiResponse::success([]);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_success_accepts_custom_status(): void
    {
        $response = ApiResponse::success(['created' => true], 201);

        $this->assertSame(201, $response->getStatusCode());
    }

    public function test_error_returns_400_by_default(): void
    {
        $response = ApiResponse::error('BAD_REQUEST', 'Bad input.');

        $this->assertSame(400, $response->getStatusCode());
    }

    public function test_error_accepts_custom_status_codes(): void
    {
        $this->assertSame(404, ApiResponse::error('NOT_FOUND', 'Not found.', [], 404)->getStatusCode());
        $this->assertSame(422, ApiResponse::error('VALIDATION_ERROR', 'Invalid.', [], 422)->getStatusCode());
        $this->assertSame(500, ApiResponse::error('INTERNAL_ERROR', 'Error.', [], 500)->getStatusCode());
    }

    public function test_error_code_is_preserved_in_response(): void
    {
        $response = ApiResponse::error('INVALID_MIME_TYPE', 'Bad MIME.');
        $body     = json_decode($response->getContent(), true);

        $this->assertSame('INVALID_MIME_TYPE', $body['error']['code']);
    }

    public function test_error_details_defaults_to_empty_object(): void
    {
        $response = ApiResponse::error('SOME_CODE', 'Message.');
        $body     = json_decode($response->getContent(), true);

        $this->assertIsArray($body['error']['details']);
        $this->assertEmpty($body['error']['details']);
    }

    public function test_error_with_details_includes_them(): void
    {
        $details  = ['field' => ['The field is required.']];
        $response = ApiResponse::error('VALIDATION_ERROR', 'Failed.', $details, 422);
        $body     = json_decode($response->getContent(), true);

        $this->assertSame($details, (array) $body['error']['details']);
    }

    public function test_success_data_is_preserved(): void
    {
        $data     = ['key' => 'value', 'count' => 42];
        $response = ApiResponse::success($data);
        $body     = json_decode($response->getContent(), true);

        $this->assertSame($data, $body['data']);
    }

    public function test_response_content_type_is_json(): void
    {
        $response = ApiResponse::success([]);

        $this->assertStringContainsString('application/json', $response->headers->get('Content-Type'));
    }
}
