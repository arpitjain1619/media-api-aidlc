<?php

declare(strict_types=1);

namespace App\Domain\Auth\ValueObject;

readonly class TokenPair
{
    public function __construct(
        public readonly AccessToken $accessToken,
        public readonly RefreshToken $refreshToken,
    ) {}
}
