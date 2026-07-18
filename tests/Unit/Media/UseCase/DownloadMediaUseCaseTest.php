<?php

declare(strict_types=1);

namespace Tests\Unit\Media\UseCase;

use App\Application\Media\Command\DownloadMediaCommand;
use App\Application\Media\UseCase\DownloadMediaUseCase;
use App\Domain\Media\Contract\DownloadStorageInterface;
use App\Domain\Media\Exception\FileNotFoundException;
use App\Domain\Media\Exception\StorageException;
use App\Domain\Media\ValueObject\DownloadResult;
use App\Domain\Media\ValueObject\S3Key;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Orchestra\Testbench\TestCase;

class DownloadMediaUseCaseTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_valid_key_returns_download_result(): void
    {
        $resource = fopen('php://memory', 'rb');
        $expected = new DownloadResult(stream: $resource, mimeType: 'image/jpeg', contentLength: 2048);

        $mockStorage = Mockery::mock(DownloadStorageInterface::class);
        $mockStorage->shouldReceive('download')
            ->once()
            ->withArgs(fn (S3Key $key) => $key->value === '2026/06/10/some-uuid.jpg')
            ->andReturn($expected);

        $useCase = new DownloadMediaUseCase($mockStorage);
        $result  = $useCase->execute(new DownloadMediaCommand('2026/06/10/some-uuid.jpg'));

        $this->assertSame('image/jpeg', $result->mimeType);
        $this->assertSame(2048, $result->contentLength);
    }

    public function test_file_not_found_propagates_exception(): void
    {
        $mockStorage = Mockery::mock(DownloadStorageInterface::class);
        $mockStorage->shouldReceive('download')->andThrow(new FileNotFoundException('Not found.'));

        $useCase = new DownloadMediaUseCase($mockStorage);

        $this->expectException(FileNotFoundException::class);
        $useCase->execute(new DownloadMediaCommand('2026/06/10/missing.jpg'));
    }

    public function test_storage_exception_propagates(): void
    {
        $mockStorage = Mockery::mock(DownloadStorageInterface::class);
        $mockStorage->shouldReceive('download')->andThrow(new StorageException('S3 error.'));

        $useCase = new DownloadMediaUseCase($mockStorage);

        $this->expectException(StorageException::class);
        $useCase->execute(new DownloadMediaCommand('2026/06/10/uuid.jpg'));
    }
}
