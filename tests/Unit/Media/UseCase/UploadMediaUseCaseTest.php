<?php

declare(strict_types=1);

namespace Tests\Unit\Media\UseCase;

use App\Application\Media\Command\UploadMediaCommand;
use App\Application\Media\UseCase\UploadMediaUseCase;
use App\Domain\Media\Contract\FileValidatorInterface;
use App\Domain\Media\Contract\UploadStorageInterface;
use App\Domain\Media\Entity\MediaFile;
use App\Domain\Media\Exception\FileSizeLimitExceededException;
use App\Domain\Media\Exception\InvalidMimeTypeException;
use App\Domain\Media\ValueObject\FileSize;
use App\Domain\Media\ValueObject\MimeType;
use DateTimeImmutable;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Orchestra\Testbench\TestCase;

class UploadMediaUseCaseTest extends TestCase
{
    use MockeryPHPUnitIntegration;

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

    public function test_valid_file_returns_upload_result_with_correct_fields(): void
    {
        $uploadedAt = new DateTimeImmutable('2026-06-10T08:00:00Z');
        $mimeType   = new MimeType('image/jpeg');
        $fileSize   = new FileSize(1024, $mimeType);
        $mediaFile  = new MediaFile(
            mimeType: $mimeType,
            size: $fileSize,
            uploadedAt: $uploadedAt,
            stream: fopen('php://memory', 'rb'),
        );

        $mockValidator = Mockery::mock(FileValidatorInterface::class);
        $mockValidator->shouldReceive('validate')->once()->andReturn($mediaFile);

        $mockStorage = Mockery::mock(UploadStorageInterface::class);
        $mockStorage->shouldReceive('upload')->once();

        $useCase = new UploadMediaUseCase($mockValidator, $mockStorage);
        $command = new UploadMediaCommand('/tmp/test.jpg', 1024, $uploadedAt);
        $result  = $useCase->execute($command);

        $this->assertSame('image/jpeg', $result->mimeType);
        $this->assertSame(1024, $result->size);
        $this->assertStringEndsWith('.jpg', $result->key);
        $this->assertStringContainsString('2026/06/10/', $result->key);
    }

    public function test_invalid_mime_type_propagates_exception(): void
    {
        $mockValidator = Mockery::mock(FileValidatorInterface::class);
        $mockValidator->shouldReceive('validate')->andThrow(new InvalidMimeTypeException('Not allowed.'));

        $mockStorage = Mockery::mock(UploadStorageInterface::class);
        $mockStorage->shouldNotReceive('upload');

        $useCase = new UploadMediaUseCase($mockValidator, $mockStorage);

        $this->expectException(InvalidMimeTypeException::class);
        $useCase->execute(new UploadMediaCommand('/tmp/bad.exe', 512, new DateTimeImmutable()));
    }

    public function test_file_size_exceeded_propagates_exception(): void
    {
        $mockValidator = Mockery::mock(FileValidatorInterface::class);
        $mockValidator->shouldReceive('validate')->andThrow(new FileSizeLimitExceededException('Too large.'));

        $mockStorage = Mockery::mock(UploadStorageInterface::class);
        $mockStorage->shouldNotReceive('upload');

        $useCase = new UploadMediaUseCase($mockValidator, $mockStorage);

        $this->expectException(FileSizeLimitExceededException::class);
        $useCase->execute(new UploadMediaCommand('/tmp/huge.jpg', 999_999_999, new DateTimeImmutable()));
    }
}
