<?php

declare(strict_types=1);

namespace App\Domain\Media\Contract;

use App\Domain\Media\Entity\MediaFile;

interface FileValidatorInterface
{
    /**
     * @throws \App\Domain\Media\Exception\InvalidMimeTypeException
     * @throws \App\Domain\Media\Exception\FileSizeLimitExceededException
     */
    public function validate(mixed $uploadedFile, \DateTimeImmutable $uploadedAt): MediaFile;
}
