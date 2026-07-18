# Domain Entities — Unit 3: Media

## Application Layer

### UploadMediaCommand
```
app/Application/Media/Command/UploadMediaCommand.php
readonly class {
    string $filePath      // temp file path from PHP upload (getRealPath())
    int    $fileSize      // bytes (from UploadedFile::getSize())
    DateTimeImmutable $uploadedAt
}
```

### DownloadMediaCommand
```
app/Application/Media/Command/DownloadMediaCommand.php
readonly class {
    string $key  // raw S3 key from route parameter (e.g. "2026/06/10/uuid.jpg")
}
```

### UploadResult
```
app/Application/Media/DTO/UploadResult.php
readonly class {
    string           $key
    string           $mimeType
    int              $size
    DateTimeImmutable $uploadedAt
}
```

### UploadMediaUseCase
```
app/Application/Media/UseCase/UploadMediaUseCase.php
__construct(
    FileValidatorInterface  $fileValidator,
    UploadStorageInterface  $uploadStorage,
)
execute(UploadMediaCommand): UploadResult
  1. $mediaFile = $fileValidator->validate($command->filePath, $command->uploadedAt)
  2. $s3Key = S3Key::generate($command->uploadedAt, $mediaFile->mimeType->toExtension())
  3. $uploadStorage->upload($s3Key, $mediaFile->stream, $mediaFile->mimeType, $mediaFile->fileSize->bytes)
  4. return new UploadResult(
         key:        $s3Key->value,
         mimeType:   $mediaFile->mimeType->value,
         size:       $mediaFile->fileSize->bytes,
         uploadedAt: $command->uploadedAt,
     )
```

### DownloadMediaUseCase
```
app/Application/Media/UseCase/DownloadMediaUseCase.php
__construct(
    DownloadStorageInterface $downloadStorage,
)
execute(DownloadMediaCommand): DownloadResult
  1. $s3Key = new S3Key($command->key)
  2. return $downloadStorage->download($s3Key)
     → DownloadResult { stream, mimeType, contentLength }
```

---

## Infrastructure Layer

### MediaController
```
app/Infrastructure/Media/Http/Controller/MediaController.php
upload(UploadMediaRequest $request, UploadMediaUseCase $useCase): JsonResponse
  1. $file = $request->file('file')         // UploadedFile
  2. $command = new UploadMediaCommand(
         filePath:   $file->getRealPath(),
         fileSize:   $file->getSize(),
         uploadedAt: new DateTimeImmutable(),
     )
  3. $result = $useCase->execute($command)
  4. return ApiResponse::success([
         'key'         => $result->key,
         'mime_type'   => $result->mimeType,
         'size'        => $result->size,
         'uploaded_at' => $result->uploadedAt->format(DATE_ATOM),
     ], 201)

download(string $key, DownloadMediaUseCase $useCase): StreamedResponse
  1. $command = new DownloadMediaCommand($key)
  2. $result  = $useCase->execute($command)
  3. return new StreamedResponse(
         function () use ($result): void { fpassthru($result->stream); },
         200,
         [
             'Content-Type'        => $result->mimeType,
             'Content-Length'      => (string) $result->contentLength,
             'Content-Disposition' => 'inline',
         ]
     )
```

### UploadMediaRequest
```
app/Infrastructure/Media/Http/Request/UploadMediaRequest.php
FormRequest
  authorize(): true
  rules(): ['file' => ['required', 'file']]
  // Size limit enforced by php.ini/nginx — not by Laravel validator
  // (Laravel's max: rule rejects on PHP's post_max_size before the request arrives)
```

### S3StorageAdapter
```
app/Infrastructure/Media/Adapter/S3StorageAdapter.php
Implements: UploadStorageInterface, DownloadStorageInterface

__construct(S3Client $client, string $bucket)

upload(S3Key $key, mixed $stream, MimeType $mimeType, int $bytes): void
  if $bytes <= 100_000_000 (100 MB):
    PutObject([
        'Bucket'               => $bucket,
        'Key'                  => $key->value,
        'Body'                 => $stream,
        'ContentType'          => $mimeType->value,
        'ServerSideEncryption' => 'AES256',
    ])
  else:
    multipartUpload($key, $stream, $mimeType)

download(S3Key $key): DownloadResult
  try:
    $result = GetObject(['Bucket' => $bucket, 'Key' => $key->value, '@http' => ['stream' => true]])
    return new DownloadResult(
        stream:        $result['Body']->detach(),
        mimeType:      $result['ContentType'],
        contentLength: (int) $result['ContentLength'],
    )
  catch S3Exception where errorCode === 'NoSuchKey':
    throw new FileNotFoundException("File not found: {$key->value}")
  catch S3Exception:
    throw new StorageException("S3 download failed: {$e->getMessage()}", previous: $e)

private multipartUpload(S3Key, stream, MimeType): void
  $uploadId = CreateMultipartUpload(...)['UploadId']
  $parts = []
  $partNumber = 1
  try:
    while ($chunk = fread($stream, 5_242_880)): // 5 MB
      $etag = UploadPart([..., 'PartNumber' => $partNumber, 'Body' => $chunk])['ETag']
      $parts[] = ['PartNumber' => $partNumber++, 'ETag' => $etag]
    CompleteMultipartUpload([..., 'MultipartUpload' => ['Parts' => $parts]])
  catch:
    AbortMultipartUpload([..., 'UploadId' => $uploadId])
    throw new StorageException(...)
```

### MimeTypeValidator
```
app/Infrastructure/Media/Adapter/MimeTypeValidator.php
Implements: FileValidatorInterface

validate(mixed $filePath, DateTimeImmutable $uploadedAt): MediaFile
  1. finfo content-based detection (see business-logic-model.md)
  2. MimeType VO construction — throws InvalidMimeTypeException if not allowed
  3. FileSize VO construction — throws FileSizeLimitExceededException if exceeded
  4. return new MediaFile(fopen($filePath, 'rb'), $mimeType, $fileSize)
```

---

## Domain Layer (Already Defined — Unit 1)

| Component | File | Notes |
|---|---|---|
| `S3Key` VO | `app/Domain/Media/ValueObject/S3Key.php` | `generate()` + `__construct(string $value)` |
| `MimeType` VO | `app/Domain/Media/ValueObject/MimeType.php` | `value`, `toExtension()`, `isImage()`, `isVideo()` |
| `FileSize` VO | `app/Domain/Media/ValueObject/FileSize.php` | `bytes` property; validates against config limits |
| `DownloadResult` VO | `app/Domain/Media/ValueObject/DownloadResult.php` | `stream`, `mimeType`, `contentLength` |
| `MediaFile` entity | `app/Domain/Media/Entity/MediaFile.php` | mutable (holds stream resource); `stream`, `mimeType`, `fileSize` |
| `UploadStorageInterface` | `app/Domain/Media/Contract/UploadStorageInterface.php` | `upload(S3Key, mixed, MimeType, int): void` |
| `DownloadStorageInterface` | `app/Domain/Media/Contract/DownloadStorageInterface.php` | `download(S3Key): DownloadResult` |
| `FileValidatorInterface` | `app/Domain/Media/Contract/FileValidatorInterface.php` | `validate(mixed, DateTimeImmutable): MediaFile` |
| `InvalidMimeTypeException` | `app/Domain/Media/Exception/` | extends `\RuntimeException` |
| `FileSizeLimitExceededException` | `app/Domain/Media/Exception/` | extends `\RuntimeException` |
| `FileNotFoundException` | `app/Domain/Media/Exception/` | extends `\RuntimeException` |
| `StorageException` | `app/Domain/Media/Exception/` | extends `\RuntimeException` |

---

## Routes (Update in Unit 3 Code Generation)

```php
// routes/api.php — inside auth.jwt group (replaces stubs):
Route::middleware('auth.jwt')->group(function (): void {
    Route::post('media', [MediaController::class, 'upload']);
    Route::get('media/{key}', [MediaController::class, 'download'])->where('key', '.+');
});
```

---

## Error → HTTP Mapping (GlobalExceptionHandler — already handles all)

| Exception | HTTP | Error Code |
|---|---|---|
| `InvalidMimeTypeException` | 422 | `INVALID_MIME_TYPE` |
| `FileSizeLimitExceededException` | 422 | `FILE_SIZE_EXCEEDED` |
| `FileNotFoundException` | 404 | `FILE_NOT_FOUND` |
| `StorageException` | 500 | `STORAGE_ERROR` |
| `ValidationException` | 422 | `VALIDATION_ERROR` |
