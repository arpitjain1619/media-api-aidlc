<?php

declare(strict_types=1);

namespace Tests\Unit\Auth\Adapter;

use App\Domain\Auth\Exception\InvalidTokenException;
use App\Infrastructure\Auth\Adapter\JwtTokenAdapter;
use PHPUnit\Framework\TestCase;

class JwtTokenAdapterTest extends TestCase
{
    private const ACCESS_SECRET  = 'access-secret-that-is-long-enough-for-testing-purposes-abc';
    private const REFRESH_SECRET = 'refresh-secret-that-is-long-enough-for-testing-purposes-xyz';

    private JwtTokenAdapter $adapter;

    protected function setUp(): void
    {
        $this->adapter = new JwtTokenAdapter(
            accessSecret: self::ACCESS_SECRET,
            refreshSecret: self::REFRESH_SECRET,
            accessTtlMin: 15,
            refreshTtlMin: 10080,
        );
    }

    public function test_issue_returns_token_pair_with_non_empty_tokens(): void
    {
        $pair = $this->adapter->issue('client-1');

        $this->assertNotEmpty($pair->accessToken->token);
        $this->assertNotEmpty($pair->refreshToken->token);
    }

    public function test_validate_access_returns_subject_for_valid_token(): void
    {
        $pair = $this->adapter->issue('client-1');

        $subject = $this->adapter->validateAccess($pair->accessToken->token);

        $this->assertSame('client-1', $subject);
    }

    public function test_validate_access_throws_for_expired_token(): void
    {
        $expiredAdapter = new JwtTokenAdapter(
            accessSecret: self::ACCESS_SECRET,
            refreshSecret: self::REFRESH_SECRET,
            accessTtlMin: 0,
            refreshTtlMin: 10080,
        );

        // TTL 0 means exp = now + 0, already at or past expiry
        sleep(1);
        $pair = $expiredAdapter->issue('client-1');

        $this->expectException(InvalidTokenException::class);
        $this->adapter->validateAccess($pair->accessToken->token);
    }

    public function test_validate_access_throws_when_refresh_token_used_as_access(): void
    {
        $pair = $this->adapter->issue('client-1');

        $this->expectException(InvalidTokenException::class);
        $this->adapter->validateAccess($pair->refreshToken->token);
    }

    public function test_refresh_returns_new_token_pair_for_valid_refresh_token(): void
    {
        $original = $this->adapter->issue('client-1');

        $renewed = $this->adapter->refresh($original->refreshToken->token);

        $this->assertNotEmpty($renewed->accessToken->token);
        $this->assertNotEmpty($renewed->refreshToken->token);
        $this->assertSame('client-1', $this->adapter->validateAccess($renewed->accessToken->token));
    }

    public function test_refresh_throws_for_expired_refresh_token(): void
    {
        $expiredAdapter = new JwtTokenAdapter(
            accessSecret: self::ACCESS_SECRET,
            refreshSecret: self::REFRESH_SECRET,
            accessTtlMin: 15,
            refreshTtlMin: 0,
        );

        sleep(1);
        $pair = $expiredAdapter->issue('client-1');

        $this->expectException(InvalidTokenException::class);
        $this->adapter->refresh($pair->refreshToken->token);
    }

    public function test_refresh_throws_when_access_token_used_as_refresh(): void
    {
        $pair = $this->adapter->issue('client-1');

        $this->expectException(InvalidTokenException::class);
        $this->adapter->refresh($pair->accessToken->token);
    }

    public function test_constructor_throws_when_refresh_secret_equals_access_secret(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/must differ/');

        new JwtTokenAdapter(
            accessSecret: 'same-secret',
            refreshSecret: 'same-secret',
            accessTtlMin: 15,
            refreshTtlMin: 10080,
        );
    }

    public function test_constructor_throws_when_refresh_secret_is_empty(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/not configured/');

        new JwtTokenAdapter(
            accessSecret: 'access-secret',
            refreshSecret: '',
            accessTtlMin: 15,
            refreshTtlMin: 10080,
        );
    }
}
