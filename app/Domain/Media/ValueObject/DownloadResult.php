<?php

declare(strict_types=1);

namespace App\Domain\Media\ValueObject;

readonly class DownloadResult
{
    public function __construct(
        public readonly mixed $stream,
        public readonly string $mimeType,
        public readonly int $contentLength,
    ) {}
}
