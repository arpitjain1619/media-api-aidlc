<?php

declare(strict_types=1);

namespace App\Application\Media\UseCase;

use App\Application\Media\Command\DownloadMediaCommand;
use App\Domain\Media\Contract\DownloadStorageInterface;
use App\Domain\Media\ValueObject\DownloadResult;
use App\Domain\Media\ValueObject\S3Key;
use Illuminate\Support\Facades\Log;

class DownloadMediaUseCase
{
    public function __construct(
        private readonly DownloadStorageInterface $downloadStorage,
    ) {}

    public function execute(DownloadMediaCommand $command): DownloadResult
    {
        $s3Key = new S3Key($command->key);

        $result = $this->downloadStorage->download($s3Key);

        Log::info('media.downloaded', [
            's3_key'     => $command->key,
            'mime_type'  => $result->mimeType,
            'size_bytes' => $result->contentLength,
        ]);

        return $result;
    }
}
