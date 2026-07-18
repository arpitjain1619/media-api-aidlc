<?php

declare(strict_types=1);

namespace App\Infrastructure\Foundation\Exception;

use App\Domain\Auth\Exception\InvalidCredentialsException;
use App\Domain\Auth\Exception\InvalidTokenException;
use App\Domain\Media\Exception\FileSizeLimitExceededException;
use App\Domain\Media\Exception\FileNotFoundException;
use App\Domain\Media\Exception\InvalidMimeTypeException;
use App\Domain\Media\Exception\StorageException;
use App\Infrastructure\Foundation\Http\Response\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class GlobalExceptionHandler extends Handler
{
    protected $dontReport = [];

    public function render($request, \Throwable $e): JsonResponse
    {
        try {
            Log::error('Exception caught', ['exception_class' => get_class($e)]);

            return match (true) {
                $e instanceof InvalidCredentialsException => ApiResponse::error(
                    'INVALID_CREDENTIALS', 'Invalid client credentials.', [], 401
                ),
                $e instanceof InvalidTokenException => ApiResponse::error(
                    'INVALID_TOKEN', 'The provided token is invalid or has expired.', [], 401
                ),
                $e instanceof AuthenticationException => ApiResponse::error(
                    'UNAUTHENTICATED', 'Authentication is required.', [], 401
                ),
                $e instanceof InvalidMimeTypeException => ApiResponse::error(
                    'INVALID_MIME_TYPE', 'The file type is not permitted.', [], 422
                ),
                $e instanceof FileSizeLimitExceededException => ApiResponse::error(
                    'FILE_SIZE_EXCEEDED', 'The file exceeds the maximum allowed size.', [], 422
                ),
                $e instanceof FileNotFoundException => ApiResponse::error(
                    'FILE_NOT_FOUND', 'The requested media file was not found.', [], 404
                ),
                $e instanceof StorageException => ApiResponse::error(
                    'STORAGE_ERROR', 'An unexpected error occurred.', [], 500
                ),
                $e instanceof ValidationException => ApiResponse::error(
                    'VALIDATION_ERROR', 'Validation failed.', $e->errors(), 422
                ),
                $e instanceof TooManyRequestsHttpException => ApiResponse::error(
                    'TOO_MANY_REQUESTS', 'Too many requests. Please try again later.', [], 429
                ),
                default => ApiResponse::error(
                    'INTERNAL_ERROR', 'An unexpected error occurred.', [], 500
                ),
            };
        } catch (\Throwable) {
            return new JsonResponse([
                'success' => false,
                'error'   => [
                    'code'    => 'INTERNAL_ERROR',
                    'message' => 'An unexpected error occurred.',
                    'details' => new \stdClass(),
                ],
            ], 500);
        }
    }

    public function shouldReport(\Throwable $e): bool
    {
        return ! ($e instanceof ValidationException);
    }
}
