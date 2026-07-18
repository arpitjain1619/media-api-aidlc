<?php

declare(strict_types=1);

namespace App\Domain\Auth\Contract;

use App\Domain\Auth\ValueObject\TokenPair;

interface TokenGeneratorInterface
{
    public function issue(string $subject): TokenPair;

    /** @throws \App\Domain\Auth\Exception\InvalidTokenException */
    public function validateAccess(string $token): string;

    /** @throws \App\Domain\Auth\Exception\InvalidTokenException */
    public function refresh(string $refreshToken): TokenPair;
}
