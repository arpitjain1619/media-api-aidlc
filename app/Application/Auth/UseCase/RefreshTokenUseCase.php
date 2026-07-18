<?php

declare(strict_types=1);

namespace App\Application\Auth\UseCase;

use App\Application\Auth\Command\RefreshTokenCommand;
use App\Application\Auth\DTO\TokenPairResult;
use App\Domain\Auth\Contract\TokenGeneratorInterface;

class RefreshTokenUseCase
{
    public function __construct(
        private readonly TokenGeneratorInterface $tokenGenerator,
    ) {}

    public function execute(RefreshTokenCommand $command): TokenPairResult
    {
        $pair = $this->tokenGenerator->refresh($command->refreshToken);

        return new TokenPairResult(
            accessToken: $pair->accessToken->token,
            refreshToken: $pair->refreshToken->token,
            expiresIn: $pair->accessToken->expiresAt->getTimestamp() - time(),
        );
    }
}
