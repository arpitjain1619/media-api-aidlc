<?php

declare(strict_types=1);

namespace App\Infrastructure\Media\Adapter;

use App\Domain\Media\Contract\DownloadStorageInterface;
use App\Domain\Media\Contract\UploadStorageInterface;
use App\Domain\Media\Exception\FileNotFoundException;
use App\Domain\Media\Exception\StorageException;
use App\Domain\Media\ValueObject\DownloadResult;
use App\Domain\Media\ValueObject\MimeType;
use App\Domain\Media\ValueObject\S3Key;
use Aws\Exception\AwsException;
use Aws\S3\S3Client;

class S3StorageAdapter implements UploadStorageInterface, DownloadStorageInterface
{
    private const MULTIPART_THRESHOLD = 100_000_000; // 100 MB
    private const PART_SIZE           = 5_242_880;   // 5 MB (S3 minimum)

    public function __construct(
        private readonly S3Client $client,
        private readonly string $bucket,
    ) {}

    public function upload(S3Key $key, mixed $stream, MimeType $mimeType, int $sizeBytes): void
    {
        try {
            if ($sizeBytes <= self::MULTIPART_THRESHOLD) {
                $this->client->putObject([
                    'Bucket'               => $this->bucket,
                    'Key'                  => $key->value,
                    'Body'                 => $stream,
                    'ContentType'          => $mimeType->value,
                    'ServerSideEncryption' => 'AES256',
                ]);
            } else {
                $this->multipartUpload($key, $stream, $mimeType);
            }
        } catch (AwsException $e) {
            throw new StorageException("S3 upload failed: {$e->getMessage()}", 0, $e);
        }
    }

    public function download(S3Key $key): DownloadResult
    {
        try {
            $result = $this->client->getObject([
                'Bucket'  => $this->bucket,
                'Key'     => $key->value,
                '@http'   => ['stream' => true],
            ]);

            return new DownloadResult(
                stream: $result['Body']->detach(),
                mimeType: (string) $result['ContentType'],
                contentLength: (int) $result['ContentLength'],
            );
        } catch (AwsException $e) {
            if ($e->getAwsErrorCode() === 'NoSuchKey') {
                throw new FileNotFoundException("File not found: {$key->value}");
            }
            throw new StorageException("S3 download failed: {$e->getMessage()}", 0, $e);
        }
    }

    private function multipartUpload(S3Key $key, mixed $stream, MimeType $mimeType): void
    {
        $response = $this->client->createMultipartUpload([
            'Bucket'               => $this->bucket,
            'Key'                  => $key->value,
            'ContentType'          => $mimeType->value,
            'ServerSideEncryption' => 'AES256',
        ]);

        $uploadId = (string) $response['UploadId'];
        $parts    = [];

        try {
            $partNumber = 1;
            while (!feof($stream)) {
                $chunk = fread($stream, self::PART_SIZE);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $partResult = $this->client->uploadPart([
                    'Bucket'     => $this->bucket,
                    'Key'        => $key->value,
                    'UploadId'   => $uploadId,
                    'PartNumber' => $partNumber,
                    'Body'       => $chunk,
                ]);
                $parts[] = [
                    'PartNumber' => $partNumber,
                    'ETag'       => (string) $partResult['ETag'],
                ];
                ++$partNumber;
            }

            $this->client->completeMultipartUpload([
                'Bucket'          => $this->bucket,
                'Key'             => $key->value,
                'UploadId'        => $uploadId,
                'MultipartUpload' => ['Parts' => $parts],
            ]);
        } catch (\Throwable $e) {
            $this->client->abortMultipartUpload([
                'Bucket'   => $this->bucket,
                'Key'      => $key->value,
                'UploadId' => $uploadId,
            ]);
            throw new StorageException("Multipart upload failed: {$e->getMessage()}", 0, $e);
        }
    }
}
