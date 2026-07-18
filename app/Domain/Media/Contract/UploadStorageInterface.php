<?php

declare(strict_types=1);

namespace App\Domain\Media\Contract;

use App\Domain\Media\ValueObject\MimeType;
use App\Domain\Media\ValueObject\S3Key;

interface UploadStorageInterface
{
    /** @throws \App\Domain\Media\Exception\StorageException */
    public function upload(S3Key $key, mixed $stream, MimeType $mimeType, int $sizeBytes): void;
}
