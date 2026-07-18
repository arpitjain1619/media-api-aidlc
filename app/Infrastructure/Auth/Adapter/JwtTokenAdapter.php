<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth\Adapter;

use App\Domain\Auth\Contract\TokenGeneratorInterface;
use App\Domain\Auth\Exception\InvalidTokenException;
use App\Domain\Auth\ValueObject\AccessToken;
use App\Domain\Auth\ValueObject\RefreshToken;
use App\Domain\Auth\ValueObject\TokenPair;
use DateTimeImmutable;

class JwtTokenAdapter implements TokenGeneratorInterface
{
    public function __construct(
        private readonly string $accessSecret,
        private readonly string $refreshSecret,
        private readonly int $accessTtlMin,
        private readonly int $refreshTtlMin,
    ) {
        if (empty($this->refreshSecret)) {
            throw new \RuntimeException('JWT_REFRESH_SECRET is not configured.');
        }
        if ($this->refreshSecret === $this->accessSecret) {
            throw new \RuntimeException('JWT_REFRESH_SECRET must differ from JWT_SECRET.');
        }
    }

    public function issue(string $subject): TokenPair
    {
        $now = time();

        $accessExpiry = $now + ($this->accessTtlMin * 60);
        $refreshExpiry = $now + ($this->refreshTtlMin * 60);

        return new TokenPair(
            accessToken: new AccessToken(
                token: $this->createToken($subject, 'access', $accessExpiry, $this->accessSecret),
                expiresAt: (new DateTimeImmutable())->setTimestamp($accessExpiry),
            ),
            refreshToken: new RefreshToken(
                token: $this->createToken($subject, 'refresh', $refreshExpiry, $this->refreshSecret),
                expiresAt: (new DateTimeImmutable())->setTimestamp($refreshExpiry),
            ),
        );
    }

    public function validateAccess(string $token): string
    {
        return $this->validateToken($token, $this->accessSecret, 'access');
    }

    public function refresh(string $refreshToken): TokenPair
    {
        $subject = $this->validateToken($refreshToken, $this->refreshSecret, 'refresh');

        return $this->issue($subject);
    }

    private function createToken(string $subject, string $type, int $exp, string $secret): string
    {
        $header = $this->base64urlEncode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = $this->base64urlEncode((string) json_encode([
            'sub'  => $subject,
            'type' => $type,
            'iat'  => time(),
            'exp'  => $exp,
        ]));
        $signature = $this->base64urlEncode(
            hash_hmac('sha256', "$header.$payload", $secret, true)
        );

        return "$header.$payload.$signature";
    }

    private function validateToken(string $token, string $secret, string $expectedType): string
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new InvalidTokenException('Malformed token.');
        }

        [$header, $payload, $sig] = $parts;

        $expected = $this->base64urlEncode(
            hash_hmac('sha256', "$header.$payload", $secret, true)
        );

        // Constant-time comparison prevents timing attacks on the signature
        if (!hash_equals($expected, $sig)) {
            throw new InvalidTokenException('Invalid token signature.');
        }

        $claims = json_decode($this->base64urlDecode($payload), true);
        if (!is_array($claims)) {
            throw new InvalidTokenException('Malformed token payload.');
        }

        if (($claims['type'] ?? '') !== $expectedType) {
            throw new InvalidTokenException('Invalid token type.');
        }

        if ((int) ($claims['exp'] ?? 0) <= time()) {
            throw new InvalidTokenException('Token has expired.');
        }

        return (string) ($claims['sub'] ?? '');
    }

    private function base64urlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64urlDecode(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'));
    }
}
