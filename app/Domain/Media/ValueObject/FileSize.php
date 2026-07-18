<?php

declare(strict_types=1);

namespace App\Domain\Media\ValueObject;

use App\Domain\Media\Exception\FileSizeLimitExceededException;

readonly class FileSize
{
    public function __construct(
        public readonly int $bytes,
        public readonly MimeType $mimeType,
    ) {
        $category = $mimeType->isImage() ? 'image' : 'video';
        $limit    = config("media.size_limits.{$category}", PHP_INT_MAX);

        if ($bytes > $limit) {
            $limitMb = round($limit / (1024 * 1024));
            throw new FileSizeLimitExceededException(
                "File size {$bytes} bytes exceeds the {$limitMb} MB limit for {$category} files."
            );
        }
    }
}
