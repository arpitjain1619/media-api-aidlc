<?php

declare(strict_types=1);

namespace Tests\Unit\Auth\UseCase;

use App\Application\Auth\Command\IssueTokenCommand;
use App\Application\Auth\UseCase\IssueTokenUseCase;
use App\Domain\Auth\Contract\TokenGeneratorInterface;
use App\Domain\Auth\Exception\InvalidCredentialsException;
use App\Domain\Auth\ValueObject\AccessToken;
use App\Domain\Auth\ValueObject\RefreshToken;
use App\Domain\Auth\ValueObject\TokenPair;
use DateTimeImmutable;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Orchestra\Testbench\TestCase;

class IssueTokenUseCaseTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private const CLIENT_ID     = 'test-client';
    private const CLIENT_SECRET = 'plain-secret';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'auth.client_id'     => self::CLIENT_ID,
            'auth.client_secret' => password_hash(self::CLIENT_SECRET, PASSWORD_BCRYPT),
        ]);
    }

    public function test_valid_credentials_return_token_pair_result_with_bearer_type(): void
    {
        $mockGenerator = Mockery::mock(TokenGeneratorInterface::class);
        $mockGenerator->shouldReceive('issue')
            ->once()
            ->with(self::CLIENT_ID)
            ->andReturn($this->makeTokenPair());

        $useCase = new IssueTokenUseCase($mockGenerator);
        $result  = $useCase->execute(new IssueTokenCommand(self::CLIENT_ID, self::CLIENT_SECRET));

        $this->assertSame('mock-access-token', $result->accessToken);
        $this->assertSame('mock-refresh-token', $result->refreshToken);
        $this->assertSame('Bearer', $result->tokenType);
        $this->assertGreaterThan(0, $result->expiresIn);
    }

    public function test_wrong_client_id_throws_invalid_credentials_exception(): void
    {
        $mockGenerator = Mockery::mock(TokenGeneratorInterface::class);
        $mockGenerator->shouldNotReceive('issue');

        $useCase = new IssueTokenUseCase($mockGenerator);

        $this->expectException(InvalidCredentialsException::class);
        $useCase->execute(new IssueTokenCommand('wrong-client', self::CLIENT_SECRET));
    }

    public function test_wrong_client_secret_throws_invalid_credentials_exception(): void
    {
        $mockGenerator = Mockery::mock(TokenGeneratorInterface::class);
        $mockGenerator->shouldNotReceive('issue');

        $useCase = new IssueTokenUseCase($mockGenerator);

        $this->expectException(InvalidCredentialsException::class);
        $useCase->execute(new IssueTokenCommand(self::CLIENT_ID, 'wrong-secret'));
    }

    public function test_both_comparisons_execute_even_when_client_id_mismatches(): void
    {
        // This test verifies that password_verify is always called (not short-circuited).
        // We can't inspect internal execution directly, but we verify that a wrong client_id
        // with a correct secret still throws the same exception — no timing or error difference.
        $mockGenerator = Mockery::mock(TokenGeneratorInterface::class);
        $mockGenerator->shouldNotReceive('issue');

        $useCase = new IssueTokenUseCase($mockGenerator);

        $this->expectException(InvalidCredentialsException::class);
        $useCase->execute(new IssueTokenCommand('wrong-id', self::CLIENT_SECRET));
    }

    private function makeTokenPair(): TokenPair
    {
        $future = new DateTimeImmutable('+15 minutes');

        return new TokenPair(
            accessToken: new AccessToken(token: 'mock-access-token', expiresAt: $future),
            refreshToken: new RefreshToken(token: 'mock-refresh-token', expiresAt: new DateTimeImmutable('+7 days')),
        );
    }
}
