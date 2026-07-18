<?php

declare(strict_types=1);

use App\Infrastructure\Auth\Http\Controller\AuthController;
use App\Infrastructure\Foundation\Http\Response\ApiResponse;
use App\Infrastructure\Media\Http\Controller\MediaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Health Check — outside JWT and /v1 prefix
|--------------------------------------------------------------------------
*/
Route::get('/healthz', static fn () => response()->json(['status' => 'ok']));

/*
|--------------------------------------------------------------------------
| API v1
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->group(function (): void {

    /*
     * Authentication endpoints — public, brute-force throttled (SECURITY-12)
     * Implementations provided in Unit 2.
     */
    Route::prefix('auth')->middleware('throttle:5,1')->group(function (): void {
        Route::post('token', [AuthController::class, 'token']);
        Route::post('refresh', [AuthController::class, 'refresh']);
    });

    /*
     * Media endpoints — JWT-protected
     * Implementations provided in Unit 3.
     * {key} pattern allows slashes (date-based S3 key e.g. 2026/06/10/uuid.jpg)
     */
    Route::middleware('auth.jwt')->group(function (): void {
        Route::post('media', [MediaController::class, 'upload']);
        Route::get('media/{key}', [MediaController::class, 'download'])->where('key', '.+');
    });
});
