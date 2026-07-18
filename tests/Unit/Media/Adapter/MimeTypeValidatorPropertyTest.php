<?php

declare(strict_types=1);

namespace Tests\Unit\Media\Adapter;

use App\Domain\Media\ValueObject\MimeType;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class MimeTypeValidatorPropertyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'media.allowed_mime_types.image' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
            'media.allowed_mime_types.video' => ['video/mp4', 'video/quicktime', 'video/x-msvideo'],
            'media.size_limits.image'        => 20 * 1024 * 1024,
            'media.size_limits.video'        => 5 * 1024 * 1024 * 1024,
        ]);
    }

    public static function allowedMimeTypeProvider(): array
    {
        return [
            ['image/jpeg'],
            ['image/png'],
            ['image/gif'],
            ['image/webp'],
            ['video/mp4'],
            ['video/quicktime'],
            ['video/x-msvideo'],
        ];
    }

    #[DataProvider('allowedMimeTypeProvider')]
    public function test_all_configured_mime_types_are_always_accepted(string $mimeType): void
    {
        $vo = new MimeType($mimeType);
        $this->assertSame($mimeType, $vo->value);
        $this->assertNotEmpty($vo->toExtension());
    }
}
