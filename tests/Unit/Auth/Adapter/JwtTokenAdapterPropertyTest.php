<?php

declare(strict_types=1);

namespace Tests\Unit\Auth\Adapter;

use App\Domain\Auth\Exception\InvalidTokenException;
use App\Infrastructure\Auth\Adapter\JwtTokenAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class JwtTokenAdapterPropertyTest extends TestCase
{
    private const ACCESS_SECRET  = 'access-secret-that-is-long-enough-for-pbt-testing-purposes-abc';
    private const REFRESH_SECRET = 'refresh-secret-that-is-long-enough-for-pbt-testing-purposes-xyz';

    public static function subjectProvider(): array
    {
        return [
            ['client-a'],
            ['client-b'],
            ['client-xyz-123'],
            ['org:department:service'],
            ['a'],
            ['very-long-client-identifier-string-that-should-still-work-fine'],
        ];
    }

    #[DataProvider('subjectProvider')]
    public function test_subject_preserved_through_issue_and_validate_roundtrip(string $subject): void
    {
        $adapter = new JwtTokenAdapter(
            accessSecret: self::ACCESS_SECRET,
            refreshSecret: self::REFRESH_SECRET,
            accessTtlMin: 15,
            refreshTtlMin: 10080,
        );

        $pair      = $adapter->issue($subject);
        $recovered = $adapter->validateAccess($pair->accessToken->token);
        $this->assertSame($subject, $recovered);
    }

    public static function tokenParamProvider(): array
    {
        return [
            [['subject' => 'client-a', 'accessTtl' => 15,  'refreshTtl' => 10080]],
            [['subject' => 'client-b', 'accessTtl' => 60,  'refreshTtl' => 1440]],
            [['subject' => 'client-c', 'accessTtl' => 120, 'refreshTtl' => 2880]],
        ];
    }

    #[DataProvider('tokenParamProvider')]
    public function test_cross_secret_use_always_throws(array $params): void
    {
        $adapter = new JwtTokenAdapter(
            accessSecret: self::ACCESS_SECRET,
            refreshSecret: self::REFRESH_SECRET,
            accessTtlMin: $params['accessTtl'],
            refreshTtlMin: $params['refreshTtl'],
        );

        $pair = $adapter->issue($params['subject']);

        $caughtRefresh = false;
        try {
            $adapter->validateAccess($pair->refreshToken->token);
        } catch (InvalidTokenException) {
            $caughtRefresh = true;
        }
        $this->assertTrue($caughtRefresh, 'Expected InvalidTokenException when using refresh token as access token.');

        $caughtAccess = false;
        try {
            $adapter->refresh($pair->accessToken->token);
        } catch (InvalidTokenException) {
            $caughtAccess = true;
        }
        $this->assertTrue($caughtAccess, 'Expected InvalidTokenException when using access token as refresh token.');
    }
}
