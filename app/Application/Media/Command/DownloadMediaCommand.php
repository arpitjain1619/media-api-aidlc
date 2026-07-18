<?php

declare(strict_types=1);

namespace App\Application\Media\Command;

readonly class DownloadMediaCommand
{
    public function __construct(
        public string $key,
    ) {}
}
