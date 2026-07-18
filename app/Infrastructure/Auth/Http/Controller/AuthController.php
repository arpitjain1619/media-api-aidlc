<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth\Http\Controller;

use App\Application\Auth\Command\IssueTokenCommand;
use App\Application\Auth\Command\RefreshTokenCommand;
use App\Application\Auth\UseCase\IssueTokenUseCase;
use App\Application\Auth\UseCase\RefreshTokenUseCase;
use App\Infrastructure\Auth\Http\Request\IssueTokenRequest;
use App\Infrastructure\Auth\Http\Request\RefreshTokenRequest;
use App\Infrastructure\Foundation\Http\Response\ApiResponse;
use Illuminate\Http\JsonResponse;

class AuthController
{
    public function token(IssueTokenRequest $request, IssueTokenUseCase $useCase): JsonResponse
    {
        $result = $useCase->execute(new IssueTokenCommand(
            clientId: $request->string('client_id')->toString(),
            clientSecret: $request->string('client_secret')->toString(),
        ));

        return ApiResponse::success([
            'access_token'  => $result->accessToken,
            'refresh_token' => $result->refreshToken,
            'expires_in'    => $result->expiresIn,
            'token_type'    => $result->tokenType,
        ], 201);
    }

    public function refresh(RefreshTokenRequest $request, RefreshTokenUseCase $useCase): JsonResponse
    {
        $result = $useCase->execute(new RefreshTokenCommand(
            refreshToken: $request->string('refresh_token')->toString(),
        ));

        return ApiResponse::success([
            'access_token'  => $result->accessToken,
            'refresh_token' => $result->refreshToken,
            'expires_in'    => $result->expiresIn,
            'token_type'    => $result->tokenType,
        ]);
    }
}
