# Logical Components — Unit 3: Media

## Request Flow — Upload

```
POST /v1/media  (multipart/form-data)
  │
  ▼
[HandleCors]             (Foundation)
  │
  ▼
[RequestIdMiddleware]    (Foundation) — sets request_id in log context
  │
  ▼
[auth.jwt]               JwtAuthMiddleware validates Bearer token
  │ invalid → 401
  ▼
[UploadMediaRequest]     FormRequest: file (required, file)
  │ fails → 422 VALIDATION_ERROR
  ▼
[MediaController::upload()]
  │  $file = $request->file('file')
  │  new UploadMediaCommand(filePath: $file->getRealPath(), fileSize: $file->getSize(), uploadedAt: now())
  ▼
[UploadMediaUseCase::execute()]
  │
  ├─ FileValidatorInterface::validate($command->filePath, $command->uploadedAt)
  │    └─ MimeTypeValidator: finfo → MimeType VO → FileSize VO → MediaFile
  │    invalid MIME  → InvalidMimeTypeException          → 422 INVALID_MIME_TYPE
  │    size exceeded → FileSizeLimitExceededException    → 422 FILE_SIZE_EXCEEDED
  │
  ├─ S3Key::generate($command->uploadedAt, $mediaFile->mimeType->toExtension())
  │
  ├─ UploadStorageInterface::upload($s3Key, $mediaFile->stream, $mediaFile->mimeType, $bytes)
  │    └─ S3StorageAdapter:
  │         ≤ 100 MB → PutObject (SSE-S3)
  │         > 100 MB → multipartUpload (abort on failure)
  │    S3 error → StorageException                       → 500 STORAGE_ERROR
  │
  ├─ Log::info('media.uploaded', [...])
  │
  └─ return UploadResult
  │
  ▼
[ApiResponse::success([key, mime_type, size, uploaded_at], 201)]
```

---

## Request Flow — Download

```
GET /v1/media/{key}  (key contains slashes: 2026/06/10/uuid.jpg)
  │
  ▼
[HandleCors] → [RequestIdMiddleware] → [auth.jwt]
  │ invalid → 401
  ▼
[MediaController::download(string $key)]
  │  new DownloadMediaCommand($key)
  ▼
[DownloadMediaUseCase::execute()]
  │
  └─ DownloadStorageInterface::download(new S3Key($command->key))
       └─ S3StorageAdapter:
            GetObject(stream=true) → DownloadResult { stream, mimeType, contentLength }
            NoSuchKey  → FileNotFoundException        → 404 FILE_NOT_FOUND
            S3 error   → StorageException             → 500 STORAGE_ERROR
  │
  ├─ Log::info('media.downloaded', [...])
  │
  └─ return DownloadResult
  │
  ▼
[StreamedResponse]
  Content-Type:        {mimeType}
  Content-Disposition: inline
  Content-Length:      {contentLength}
  X-Request-ID:        {request_id}   ← added by RequestIdMiddleware on response
  Body: fpassthru($result->stream)
```

---

## S3StorageAdapter Internal Architecture

```
S3StorageAdapter
  │
  ├─ Properties (injected via DI):
  │   S3Client $client   ← singleton, shared connection pool
  │   string   $bucket
  │
  ├─ upload(S3Key, stream, MimeType, int $bytes): void
  │   │
  │   ├─ $bytes <= 100_000_000 → putObject()
  │   │     PutObject([
  │   │       'Bucket'               => $bucket,
  │   │       'Key'                  => $key->value,
  │   │       'Body'                 => $stream,
  │   │       'ContentType'          => $mimeType->value,
  │   │       'ServerSideEncryption' => 'AES256',
  │   │     ])
  │   │
  │   └─ $bytes > 100_000_000 → multipartUpload()
  │         CreateMultipartUpload → UploadId
  │         try:
  │           loop: fread 5 MB → UploadPart → collect ETag
  │           CompleteMultipartUpload
  │         catch \Throwable:
  │           AbortMultipartUpload(UploadId)
  │           throw StorageException
  │
  └─ download(S3Key): DownloadResult
        try:
          GetObject(['@http' => ['stream' => true]])
          return new DownloadResult(
              stream:        $result['Body']->detach(),
              mimeType:      (string) $result['ContentType'],
              contentLength: (int) $result['ContentLength'],
          )
        catch S3Exception where code === 'NoSuchKey':
          throw new FileNotFoundException(...)
        catch S3Exception:
          throw new StorageException(...)
```

---

## MimeTypeValidator Internal Architecture

```
MimeTypeValidator
  │
  └─ validate(mixed $filePath, DateTimeImmutable $uploadedAt): MediaFile
       │
       ├─ $finfo   = finfo_open(FILEINFO_MIME_TYPE)
       ├─ $detected = finfo_file($finfo, $filePath)
       ├─ finfo_close($finfo)
       │
       ├─ MimeType::from($detected)
       │   → not in config('media.allowed_mime_types') → InvalidMimeTypeException
       │
       ├─ FileSize::from(filesize($filePath), $mimeType->category())
       │   → exceeds config("media.size_limits.{category}") → FileSizeLimitExceededException
       │
       └─ return new MediaFile(
              stream:   fopen($filePath, 'rb'),
              mimeType: $mimeType,
              fileSize: $fileSize,
          )
```

---

## DI Container Bindings (AppServiceProvider — Unit 3 additions)

```php
// S3Client — singleton so connection pool is shared between upload and download
$this->app->singleton(S3Client::class, function (): S3Client {
    $config = [
        'version'     => 'latest',
        'region'      => env('AWS_DEFAULT_REGION', 'us-east-1'),
        'credentials' => [
            'key'    => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
        ],
    ];
    if ($endpoint = env('AWS_ENDPOINT')) {
        $config['endpoint']                = $endpoint;
        $config['use_path_style_endpoint'] = true;
    }
    return new S3Client($config);
});

// S3StorageAdapter — singleton so it shares the S3Client instance
$this->app->singleton(
    \App\Infrastructure\Media\Adapter\S3StorageAdapter::class,
    fn ($app) => new \App\Infrastructure\Media\Adapter\S3StorageAdapter(
        client: $app->make(S3Client::class),
        bucket: env('AWS_S3_BUCKET', 'media-api-bucket'),
    )
);

// Both storage interfaces resolve to the same singleton adapter
$this->app->bind(\App\Domain\Media\Contract\UploadStorageInterface::class,
    \App\Infrastructure\Media\Adapter\S3StorageAdapter::class);
$this->app->bind(\App\Domain\Media\Contract\DownloadStorageInterface::class,
    \App\Infrastructure\Media\Adapter\S3StorageAdapter::class);

// MimeTypeValidator — stateless, bind (new instance per resolve is fine)
$this->app->bind(\App\Domain\Media\Contract\FileValidatorInterface::class,
    \App\Infrastructure\Media\Adapter\MimeTypeValidator::class);
```

---

## MediaFile Entity — Stream Lifecycle

```
MimeTypeValidator::validate()
  └─ fopen($path, 'rb') → stored in MediaFile->stream

UploadMediaUseCase::execute()
  └─ passes $mediaFile->stream to UploadStorageInterface::upload()
       └─ S3Client reads stream to completion (PUT or multipart)
            └─ stream is exhausted; MediaFile goes out of scope; PHP closes fd
```

The stream is opened once, read once, and closed automatically by PHP's GC when `MediaFile` goes out of scope after the use case returns. No explicit `fclose()` needed.

---

## Routes Update (Code Generation will apply)

```php
// routes/api.php — inside auth.jwt group (replace stubs from Unit 2):
Route::middleware('auth.jwt')->group(function (): void {
    Route::post('media', [MediaController::class, 'upload']);
    Route::get('media/{key}', [MediaController::class, 'download'])->where('key', '.+');
});
```
