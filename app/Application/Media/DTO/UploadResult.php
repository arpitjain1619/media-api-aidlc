<?php

declare(strict_types=1);

namespace App\Application\Media\DTO;

use DateTimeImmutable;

readonly class UploadResult
{
    public function __construct(
        public string $key,
        public string $mimeType,
        public int $size,
        public DateTimeImmutable $uploadedAt,
    ) {}
}
