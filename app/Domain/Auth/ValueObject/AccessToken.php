<?php

declare(strict_types=1);

namespace App\Domain\Auth\ValueObject;

readonly class AccessToken
{
    public function __construct(
        public readonly string $token,
        public readonly \DateTimeImmutable $expiresAt,
    ) {}
}
