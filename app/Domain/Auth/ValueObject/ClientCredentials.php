<?php

declare(strict_types=1);

namespace App\Domain\Auth\ValueObject;

readonly class ClientCredentials
{
    public function __construct(
        public readonly string $clientId,
        public readonly string $clientSecret,
    ) {
        if ($clientId === '' || $clientSecret === '') {
            throw new \InvalidArgumentException('ClientCredentials fields must not be empty.');
        }
    }
}
