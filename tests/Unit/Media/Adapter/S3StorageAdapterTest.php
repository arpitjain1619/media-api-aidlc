<?php

declare(strict_types=1);

namespace Tests\Unit\Media\Adapter;

use App\Domain\Media\Exception\FileNotFoundException;
use App\Domain\Media\Exception\StorageException;
use App\Domain\Media\ValueObject\MimeType;
use App\Domain\Media\ValueObject\S3Key;
use App\Infrastructure\Media\Adapter\S3StorageAdapter;
use Aws\Exception\AwsException;
use Aws\Result;
use Aws\S3\S3Client;
use DateTimeImmutable;
use GuzzleHttp\Psr7\Stream;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Orchestra\Testbench\TestCase;

class S3StorageAdapterTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private S3Client $mockClient;
    private S3StorageAdapter $adapter;
    private S3Key $key;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'media.allowed_mime_types.image' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
            'media.allowed_mime_types.video' => ['video/mp4', 'video/quicktime', 'video/x-msvideo'],
            'media.size_limits.image'        => 20 * 1024 * 1024,
            'media.size_limits.video'        => 5 * 1024 * 1024 * 1024,
        ]);

        $this->mockClient = Mockery::mock(S3Client::class);
        $this->adapter    = new S3StorageAdapter($this->mockClient, 'test-bucket');
        $this->key        = S3Key::generate(new DateTimeImmutable(), 'jpg');
    }

    public function test_upload_small_file_calls_put_object_with_sse_s3(): void
    {
        $stream   = fopen('php://memory', 'rb');
        $mimeType = new MimeType('image/jpeg');

        $this->mockClient->shouldReceive('putObject')
            ->once()
            ->withArgs(function (array $args): bool {
                return $args['Bucket'] === 'test-bucket'
                    && $args['ServerSideEncryption'] === 'AES256'
                    && $args['ContentType'] === 'image/jpeg';
            })
            ->andReturn(new Result([]));

        $this->adapter->upload($this->key, $stream, $mimeType, 1024);
        fclose($stream);
    }

    public function test_upload_large_file_calls_multipart_api(): void
    {
        $stream   = fopen('php://memory', 'r+');
        fwrite($stream, str_repeat('x', 5_242_881)); // just over 5 MB to produce 2 parts
        rewind($stream);

        $mimeType = new MimeType('video/mp4');
        $bigSize  = 200_000_000; // 200 MB — triggers multipart

        $this->mockClient->shouldReceive('createMultipartUpload')->once()->andReturn(new Result(['UploadId' => 'uid-1']));
        $this->mockClient->shouldReceive('uploadPart')->andReturn(new Result(['ETag' => '"etag1"']));
        $this->mockClient->shouldReceive('completeMultipartUpload')->once()->andReturn(new Result([]));

        $this->adapter->upload($this->key, $stream, $mimeType, $bigSize);
        fclose($stream);
    }

    public function test_upload_s3_exception_throws_storage_exception(): void
    {
        $stream   = fopen('php://memory', 'rb');
        $mimeType = new MimeType('image/jpeg');

        $this->mockClient->shouldReceive('putObject')
            ->andThrow($this->makeAwsException('InternalError'));

        $this->expectException(StorageException::class);
        $this->adapter->upload($this->key, $stream, $mimeType, 1024);
        fclose($stream);
    }

    public function test_download_returns_download_result_with_correct_fields(): void
    {
        $resource = fopen('php://memory', 'rb');
        $body     = Mockery::mock(\Psr\Http\Message\StreamInterface::class);
        $body->shouldReceive('detach')->once()->andReturn($resource);

        $this->mockClient->shouldReceive('getObject')
            ->once()
            ->andReturn(new Result([
                'Body'          => $body,
                'ContentType'   => 'image/jpeg',
                'ContentLength' => 2048,
            ]));

        $result = $this->adapter->download($this->key);

        $this->assertSame('image/jpeg', $result->mimeType);
        $this->assertSame(2048, $result->contentLength);
        $this->assertIsResource($result->stream);
    }

    public function test_download_no_such_key_throws_file_not_found_exception(): void
    {
        $this->mockClient->shouldReceive('getObject')
            ->andThrow($this->makeAwsException('NoSuchKey'));

        $this->expectException(FileNotFoundException::class);
        $this->adapter->download($this->key);
    }

    public function test_download_other_s3_exception_throws_storage_exception(): void
    {
        $this->mockClient->shouldReceive('getObject')
            ->andThrow($this->makeAwsException('AccessDenied'));

        $this->expectException(StorageException::class);
        $this->adapter->download($this->key);
    }

    private function makeAwsException(string $code): AwsException
    {
        return new AwsException(
            $code,
            Mockery::mock(\Aws\CommandInterface::class),
            ['code' => $code]
        );
    }
}
