<?php

declare(strict_types=1);

namespace App\Domain\Media\ValueObject;

use App\Domain\Media\Exception\InvalidMimeTypeException;

readonly class MimeType
{
    private const array EXTENSION_MAP = [
        'image/jpeg'       => 'jpg',
        'image/png'        => 'png',
        'image/gif'        => 'gif',
        'image/webp'       => 'webp',
        'video/mp4'        => 'mp4',
        'video/quicktime'  => 'mov',
        'video/x-msvideo'  => 'avi',
    ];

    public function __construct(
        public readonly string $value,
    ) {
        $allowed = array_merge(
            config('media.allowed_mime_types.image', []),
            config('media.allowed_mime_types.video', []),
        );

        if (! in_array($value, $allowed, strict: true)) {
            throw new InvalidMimeTypeException("MIME type '{$value}' is not permitted.");
        }
    }

    public function isImage(): bool
    {
        return in_array($this->value, config('media.allowed_mime_types.image', []), strict: true);
    }

    public function isVideo(): bool
    {
        return in_array($this->value, config('media.allowed_mime_types.video', []), strict: true);
    }

    public function toExtension(): string
    {
        return self::EXTENSION_MAP[$this->value] ?? 'bin';
    }
}
