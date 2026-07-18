<?php

declare(strict_types=1);

namespace App\Application\Media\UseCase;

use App\Application\Media\Command\UploadMediaCommand;
use App\Application\Media\DTO\UploadResult;
use App\Domain\Media\Contract\FileValidatorInterface;
use App\Domain\Media\Contract\UploadStorageInterface;
use App\Domain\Media\ValueObject\S3Key;
use Illuminate\Support\Facades\Log;

class UploadMediaUseCase
{
    public function __construct(
        private readonly FileValidatorInterface $fileValidator,
        private readonly UploadStorageInterface $uploadStorage,
    ) {}

    public function execute(UploadMediaCommand $command): UploadResult
    {
        $mediaFile = $this->fileValidator->validate($command->filePath, $command->uploadedAt);

        $s3Key = S3Key::generate($mediaFile->uploadedAt, $mediaFile->mimeType->toExtension());

        $this->uploadStorage->upload(
            $s3Key,
            $mediaFile->stream(),
            $mediaFile->mimeType,
            $mediaFile->size->bytes,
        );

        Log::info('media.uploaded', [
            's3_key'     => $s3Key->value,
            'mime_type'  => $mediaFile->mimeType->value,
            'size_bytes' => $mediaFile->size->bytes,
        ]);

        return new UploadResult(
            key: $s3Key->value,
            mimeType: $mediaFile->mimeType->value,
            size: $mediaFile->size->bytes,
            uploadedAt: $mediaFile->uploadedAt,
        );
    }
}
