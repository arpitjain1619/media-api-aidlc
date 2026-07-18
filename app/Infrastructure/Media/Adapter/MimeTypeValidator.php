<?php

declare(strict_types=1);

namespace App\Infrastructure\Media\Adapter;

use App\Domain\Media\Contract\FileValidatorInterface;
use App\Domain\Media\Entity\MediaFile;
use App\Domain\Media\ValueObject\FileSize;
use App\Domain\Media\ValueObject\MimeType;
use DateTimeImmutable;

class MimeTypeValidator implements FileValidatorInterface
{
    public function validate(mixed $uploadedFile, DateTimeImmutable $uploadedAt): MediaFile
    {
        $filePath = (string) $uploadedFile;

        $finfo    = finfo_open(FILEINFO_MIME_TYPE);
        $detected = finfo_file($finfo, $filePath);
        finfo_close($finfo);

        // MimeType constructor validates against config('media.allowed_mime_types')
        $mimeType = new MimeType((string) $detected);

        // FileSize constructor validates against config("media.size_limits.{category}")
        $fileSize = new FileSize((int) filesize($filePath), $mimeType);

        return new MediaFile(
            mimeType: $mimeType,
            size: $fileSize,
            uploadedAt: $uploadedAt,
            stream: fopen($filePath, 'rb'),
        );
    }
}
