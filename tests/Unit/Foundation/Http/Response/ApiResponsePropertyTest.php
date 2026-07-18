<?php

declare(strict_types=1);

namespace Tests\Unit\Foundation\Http\Response;

use App\Infrastructure\Foundation\Http\Response\ApiResponse;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ApiResponsePropertyTest extends TestCase
{
    public static function successStatusProvider(): array
    {
        return [[200], [201], [202], [204], [206], [250], [299]];
    }

    #[DataProvider('successStatusProvider')]
    public function test_success_invariant_holds_for_all_2xx_status_codes(int $status): void
    {
        $response = ApiResponse::success(['payload' => 'any'], $status);
        $body     = json_decode($response->getContent(), true);

        $this->assertTrue($body['success'], "success must be true for status {$status}");
        $this->assertArrayHasKey('data', $body, "data key must exist for status {$status}");
        $this->assertArrayNotHasKey('error', $body, "error key must not exist for status {$status}");
        $this->assertSame($status, $response->getStatusCode());
    }

    public static function errorStatusProvider(): array
    {
        return [
            [400, 'SOME_ERROR'],
            [401, 'VALIDATION_ERROR'],
            [404, 'INTERNAL_ERROR'],
            [422, 'NOT_FOUND'],
            [429, 'SOME_ERROR'],
            [500, 'VALIDATION_ERROR'],
            [503, 'INTERNAL_ERROR'],
        ];
    }

    #[DataProvider('errorStatusProvider')]
    public function test_error_invariant_holds_for_all_4xx_5xx_status_codes(int $status, string $code): void
    {
        $response = ApiResponse::error($code, 'Test message.', [], $status);
        $body     = json_decode($response->getContent(), true);

        $this->assertFalse($body['success'], "success must be false for status {$status}");
        $this->assertArrayHasKey('error', $body, "error key must exist for status {$status}");
        $this->assertArrayNotHasKey('data', $body, "data key must not exist for status {$status}");
    }

    public static function errorCodeProvider(): array
    {
        return [
            ['INTERNAL_ERROR'],
            ['INVALID_MIME_TYPE'],
            ['FILE_NOT_FOUND'],
            ['TOO_MANY_REQUESTS'],
            ['VALIDATION_ERROR'],
            ['STORAGE_ERROR'],
            ['UNAUTHENTICATED'],
            ['INVALID_TOKEN'],
            ['INVALID_CREDENTIALS'],
            ['FILE_SIZE_EXCEEDED'],
        ];
    }

    #[DataProvider('errorCodeProvider')]
    public function test_error_code_is_always_preserved_exactly(string $code): void
    {
        $response = ApiResponse::error($code, 'Message.', [], 400);
        $body     = json_decode($response->getContent(), true);

        $this->assertSame($code, $body['error']['code']);
    }

    public static function httpStatusProvider(): array
    {
        return [[400], [401], [403], [404], [422], [429], [500], [501], [503]];
    }

    #[DataProvider('httpStatusProvider')]
    public function test_http_status_is_always_preserved(int $status): void
    {
        $response = ApiResponse::error('SOME_CODE', 'Msg.', [], $status);

        $this->assertSame($status, $response->getStatusCode());
    }
}
