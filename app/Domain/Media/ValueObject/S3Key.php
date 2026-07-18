<?php

declare(strict_types=1);

namespace App\Domain\Media\ValueObject;

use Ramsey\Uuid\Uuid;

readonly class S3Key
{
    public function __construct(
        public readonly string $value,
    ) {}

    public static function generate(\DateTimeImmutable $uploadedAt, string $extension): self
    {
        $path = $uploadedAt->format('Y/m/d');
        $uuid = Uuid::uuid4()->toString();
        $ext  = ltrim($extension, '.');

        return new self("{$path}/{$uuid}.{$ext}");
    }

    public function extension(): string
    {
        $parts = explode('.', $this->value);

        return end($parts);
    }
}
