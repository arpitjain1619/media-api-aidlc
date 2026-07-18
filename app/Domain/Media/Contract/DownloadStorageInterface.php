<?php

declare(strict_types=1);

namespace App\Domain\Media\Contract;

use App\Domain\Media\ValueObject\DownloadResult;
use App\Domain\Media\ValueObject\S3Key;

interface DownloadStorageInterface
{
    /**
     * @throws \App\Domain\Media\Exception\FileNotFoundException
     * @throws \App\Domain\Media\Exception\StorageException
     */
    public function download(S3Key $key): DownloadResult;
}
