<?php

declare(strict_types=1);

namespace Tests\Unit\Auth\UseCase;

use App\Application\Auth\Command\RefreshTokenCommand;
use App\Application\Auth\UseCase\RefreshTokenUseCase;
use App\Domain\Auth\Contract\TokenGeneratorInterface;
use App\Domain\Auth\Exception\InvalidTokenException;
use App\Domain\Auth\ValueObject\AccessToken;
use App\Domain\Auth\ValueObject\RefreshToken;
use App\Domain\Auth\ValueObject\TokenPair;
use DateTimeImmutable;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class RefreshTokenUseCaseTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_valid_refresh_token_returns_new_token_pair_result(): void
    {
        $future     = new DateTimeImmutable('+15 minutes');
        $mockPair   = new TokenPair(
            accessToken: new AccessToken(token: 'new-access', expiresAt: $future),
            refreshToken: new RefreshToken(token: 'new-refresh', expiresAt: new DateTimeImmutable('+7 days')),
        );

        $mockGenerator = Mockery::mock(TokenGeneratorInterface::class);
        $mockGenerator->shouldReceive('refresh')
            ->once()
            ->with('valid-refresh-token')
            ->andReturn($mockPair);

        $useCase = new RefreshTokenUseCase($mockGenerator);
        $result  = $useCase->execute(new RefreshTokenCommand('valid-refresh-token'));

        $this->assertSame('new-access', $result->accessToken);
        $this->assertSame('new-refresh', $result->refreshToken);
        $this->assertSame('Bearer', $result->tokenType);
    }

    public function test_invalid_refresh_token_propagates_exception(): void
    {
        $mockGenerator = Mockery::mock(TokenGeneratorInterface::class);
        $mockGenerator->shouldReceive('refresh')
            ->once()
            ->andThrow(new InvalidTokenException('Token has expired.'));

        $useCase = new RefreshTokenUseCase($mockGenerator);

        $this->expectException(InvalidTokenException::class);
        $useCase->execute(new RefreshTokenCommand('expired-token'));
    }
}
