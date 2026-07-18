<?php

declare(strict_types=1);

namespace Tests\Unit\Media\Adapter;

use App\Domain\Media\Exception\FileSizeLimitExceededException;
use App\Domain\Media\Exception\InvalidMimeTypeException;
use App\Infrastructure\Media\Adapter\MimeTypeValidator;
use DateTimeImmutable;
use Orchestra\Testbench\TestCase;

class MimeTypeValidatorTest extends TestCase
{
    private MimeTypeValidator $validator;
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = new MimeTypeValidator();
        $this->tempDir   = sys_get_temp_dir();

        config([
            'media.allowed_mime_types.image' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
            'media.allowed_mime_types.video' => ['video/mp4', 'video/quicktime', 'video/x-msvideo'],
            'media.size_limits.image'        => 20 * 1024 * 1024,
            'media.size_limits.video'        => 5 * 1024 * 1024 * 1024,
        ]);
    }

    public function test_valid_jpeg_content_returns_media_file_with_jpeg_mime_type(): void
    {
        $path = $this->createTempFile($this->minimalJpegBytes());

        $mediaFile = $this->validator->validate($path, new DateTimeImmutable());

        $this->assertSame('image/jpeg', $mediaFile->mimeType->value);
        $this->assertIsResource($mediaFile->stream());

        unlink($path);
    }

    public function test_invalid_mime_type_throws_invalid_mime_type_exception(): void
    {
        // Plain text content — not in allowed list
        $path = $this->createTempFile('this is plain text content');

        $this->expectException(InvalidMimeTypeException::class);
        try {
            $this->validator->validate($path, new DateTimeImmutable());
        } finally {
            unlink($path);
        }
    }

    public function test_valid_image_exceeding_size_limit_throws_file_size_limit_exceeded(): void
    {
        config(['media.size_limits.image' => 10]); // 10 bytes — trivially exceeded

        $path = $this->createTempFile($this->minimalJpegBytes());

        $this->expectException(FileSizeLimitExceededException::class);
        try {
            $this->validator->validate($path, new DateTimeImmutable());
        } finally {
            unlink($path);
        }
    }

    public function test_valid_png_content_returns_media_file_with_png_mime_type(): void
    {
        $path = $this->createTempFile($this->minimalPngBytes());

        $mediaFile = $this->validator->validate($path, new DateTimeImmutable());

        $this->assertSame('image/png', $mediaFile->mimeType->value);

        unlink($path);
    }

    public function test_upload_date_is_preserved_in_media_file(): void
    {
        $path      = $this->createTempFile($this->minimalJpegBytes());
        $uploadedAt = new DateTimeImmutable('2026-06-10T08:00:00Z');

        $mediaFile = $this->validator->validate($path, $uploadedAt);

        $this->assertSame($uploadedAt->getTimestamp(), $mediaFile->uploadedAt->getTimestamp());

        unlink($path);
    }

    private function createTempFile(string $content): string
    {
        $path = tempnam($this->tempDir, 'media_test_');
        file_put_contents($path, $content);
        return $path;
    }

    private function minimalJpegBytes(): string
    {
        // Minimal JPEG magic bytes — finfo detects as image/jpeg
        return "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00";
    }

    private function minimalPngBytes(): string
    {
        // PNG magic bytes
        return "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x02\x00\x00\x00\x90wS\xde\x00\x00\x00\x0cIDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\x00\x00\x00\x00IEND\xaeB`\x82";
    }
}
