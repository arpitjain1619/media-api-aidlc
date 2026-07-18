<?php

declare(strict_types=1);

namespace App\Application\Auth\DTO;

readonly class TokenPairResult
{
    public function __construct(
        public string $accessToken,
        public string $refreshToken,
        public int $expiresIn,
        public string $tokenType = 'Bearer',
    ) {}
}
