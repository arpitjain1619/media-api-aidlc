<?php

declare(strict_types=1);

namespace App\Infrastructure\Media\Http\Controller;

use App\Application\Media\Command\DownloadMediaCommand;
use App\Application\Media\Command\UploadMediaCommand;
use App\Application\Media\UseCase\DownloadMediaUseCase;
use App\Application\Media\UseCase\UploadMediaUseCase;
use App\Infrastructure\Foundation\Http\Response\ApiResponse;
use App\Infrastructure\Media\Http\Request\UploadMediaRequest;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController
{
    public function upload(UploadMediaRequest $request, UploadMediaUseCase $useCase): JsonResponse
    {
        $file   = $request->file('file');
        $result = $useCase->execute(new UploadMediaCommand(
            filePath: (string) $file->getRealPath(),
            fileSize: (int) $file->getSize(),
            uploadedAt: new DateTimeImmutable(),
        ));

        return ApiResponse::success([
            'key'         => $result->key,
            'mime_type'   => $result->mimeType,
            'size'        => $result->size,
            'uploaded_at' => $result->uploadedAt->format(DATE_ATOM),
        ], 201);
    }

    public function download(string $key, DownloadMediaUseCase $useCase): StreamedResponse
    {
        $result = $useCase->execute(new DownloadMediaCommand($key));

        return new StreamedResponse(
            function () use ($result): void {
                fpassthru($result->stream);
            },
            200,
            [
                'Content-Type'        => $result->mimeType,
                'Content-Length'      => (string) $result->contentLength,
                'Content-Disposition' => 'inline',
            ]
        );
    }
}
