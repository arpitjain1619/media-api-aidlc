<?php

declare(strict_types=1);

namespace App\Application\Auth\UseCase;

use App\Application\Auth\Command\IssueTokenCommand;
use App\Application\Auth\DTO\TokenPairResult;
use App\Domain\Auth\Contract\TokenGeneratorInterface;
use App\Domain\Auth\Exception\InvalidCredentialsException;

class IssueTokenUseCase
{
    public function __construct(
        private readonly TokenGeneratorInterface $tokenGenerator,
    ) {}

    public function execute(IssueTokenCommand $command): TokenPairResult
    {
        $expectedClientId = (string) config('auth.client_id');
        $expectedClientSecret = (string) config('auth.client_secret');

        // Both comparisons always execute — never short-circuit on first mismatch (SECURITY-13)
        $clientIdValid = hash_equals($expectedClientId, $command->clientId);
        $clientSecretValid = password_verify($command->clientSecret, $expectedClientSecret);

        if (!$clientIdValid || !$clientSecretValid) {
            throw new InvalidCredentialsException('Invalid client credentials.');
        }

        $pair = $this->tokenGenerator->issue($command->clientId);

        return new TokenPairResult(
            accessToken: $pair->accessToken->token,
            refreshToken: $pair->refreshToken->token,
            expiresIn: $pair->accessToken->expiresAt->getTimestamp() - time(),
        );
    }
}
