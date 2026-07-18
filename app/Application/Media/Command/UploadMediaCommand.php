<?php

declare(strict_types=1);

namespace App\Application\Media\Command;

use DateTimeImmutable;

readonly class UploadMediaCommand
{
    public function __construct(
        public string $filePath,
        public int $fileSize,
        public DateTimeImmutable $uploadedAt,
    ) {}
}
