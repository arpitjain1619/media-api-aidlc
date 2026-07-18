<?php

declare(strict_types=1);

namespace App\Domain\Media\Entity;

use App\Domain\Media\ValueObject\FileSize;
use App\Domain\Media\ValueObject\MimeType;

class MediaFile
{
    public function __construct(
        public readonly MimeType $mimeType,
        public readonly FileSize $size,
        public readonly \DateTimeImmutable $uploadedAt,
        private readonly mixed $stream,
    ) {}

    public function stream(): mixed
    {
        return $this->stream;
    }
}
