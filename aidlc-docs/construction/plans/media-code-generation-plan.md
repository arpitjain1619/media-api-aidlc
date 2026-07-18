# Code Generation Plan — Unit 3: Media

## Domain Signature Notes (confirmed by reading Foundation files)
- `MediaFile`: properties `mimeType`, `size` (FileSize), `uploadedAt`; method `stream(): mixed`
- `FileSize`: property `bytes`; constructor takes `(int $bytes, MimeType $mimeType)`
- `UploadStorageInterface::upload(S3Key, mixed $stream, MimeType, int $sizeBytes): void`
- `FileValidatorInterface::validate(mixed $uploadedFile, DateTimeImmutable): MediaFile`
- `MimeType`: config key is `media.allowed_mime_types.image|video` (nested array)

---

## Steps

### Step 1 — Application Commands and DTO
- [x] `app/Application/Media/Command/UploadMediaCommand.php`
  - `readonly class { string $filePath, int $fileSize, DateTimeImmutable $uploadedAt }`
- [x] `app/Application/Media/Command/DownloadMediaCommand.php`
  - `readonly class { string $key }`
- [x] `app/Application/Media/DTO/UploadResult.php`
  - `readonly class { string $key, string $mimeType, int $size, DateTimeImmutable $uploadedAt }`

### Step 2 — Application Use Cases
- [x] `app/Application/Media/UseCase/UploadMediaUseCase.php`
  - Constructor: `FileValidatorInterface $fileValidator, UploadStorageInterface $uploadStorage`
  - `execute(UploadMediaCommand): UploadResult`
  - Calls `$fileValidator->validate($command->filePath, $command->uploadedAt)` → MediaFile
  - Calls `S3Key::generate($mediaFile->uploadedAt, $mediaFile->mimeType->toExtension())`
  - Calls `$uploadStorage->upload($s3Key, $mediaFile->stream(), $mediaFile->mimeType, $mediaFile->size->bytes)`
  - Emits `Log::info('media.uploaded', [...])`
  - Returns `UploadResult`
- [x] `app/Application/Media/UseCase/DownloadMediaUseCase.php`
  - Constructor: `DownloadStorageInterface $downloadStorage`
  - `execute(DownloadMediaCommand): DownloadResult`
  - Creates `new S3Key($command->key)`
  - Calls `$downloadStorage->download($s3Key)` → DownloadResult
  - Emits `Log::info('media.downloaded', [...])`
  - Returns DownloadResult

### Step 3 — MimeTypeValidator
- [x] `app/Infrastructure/Media/Adapter/MimeTypeValidator.php`
  - Implements `FileValidatorInterface`
  - Uses `finfo_open(FILEINFO_MIME_TYPE)` + `finfo_file()` — content-based detection
  - Constructs `MimeType VO` — throws `InvalidMimeTypeException` if not allowed
  - Constructs `FileSize VO(bytes, mimeType)` — throws `FileSizeLimitExceededException` if exceeded
  - Returns `new MediaFile($mimeType, $fileSize, $uploadedAt, fopen($filePath, 'rb'))`

### Step 4 — S3StorageAdapter
- [x] `app/Infrastructure/Media/Adapter/S3StorageAdapter.php`
  - Implements `UploadStorageInterface` + `DownloadStorageInterface`
  - Constructor: `S3Client $client, string $bucket`
  - `upload()`: ≤ 100 MB → PutObject (SSE-S3); > 100 MB → private `multipartUpload()`
  - `download()`: GetObject(stream=true) → DownloadResult; NoSuchKey → FileNotFoundException; other S3Exception → StorageException
  - `multipartUpload()`: CreateMultipartUpload → loop UploadPart(5 MB chunks) → CompleteMultipartUpload; catch \Throwable → AbortMultipartUpload + rethrow StorageException

### Step 5 — MediaController
- [x] `app/Infrastructure/Media/Http/Controller/MediaController.php`
  - `upload(UploadMediaRequest, UploadMediaUseCase): JsonResponse` → 201
  - `download(string $key, DownloadMediaUseCase): StreamedResponse`
    - Content-Type, Content-Disposition: inline, Content-Length from DownloadResult
    - Body: `fpassthru($result->stream)`

### Step 6 — UploadMediaRequest
- [x] `app/Infrastructure/Media/Http/Request/UploadMediaRequest.php`
  - FormRequest: `file` (required, file)
  - Note: size limit enforced by nginx/php.ini — not by `max:` rule

### Step 7 — AppServiceProvider Update
- [x] `app/Infrastructure/Foundation/Provider/AppServiceProvider.php`
  - Activate Unit 3 bindings (S3Client singleton, S3StorageAdapter singleton, three interface bindings)
  - S3Client factory: conditional credentials (LocalStack vs IAM role)

### Step 8 — Routes Update
- [x] `routes/api.php`
  - Replace media stubs with `[MediaController::class, 'upload']` and `[MediaController::class, 'download']`

### Step 9 — Unit Tests (18 tests across 5 files)
- [x] `tests/Unit/Media/Adapter/MimeTypeValidatorTest.php` (5 tests)
  - Valid JPEG content → MediaFile with correct MimeType
  - Invalid MIME type → InvalidMimeTypeException
  - Valid image but exceeds 20 MB → FileSizeLimitExceededException
  - Valid video (MP4) → MediaFile with video MimeType
  - Non-existent file path → wraps error gracefully
- [x] `tests/Unit/Media/Adapter/MimeTypeValidatorPropertyTest.php` (1 PBT — PBT-03)
  - For any valid MIME type from config, MimeType VO is always accepted (elements generator)
- [x] `tests/Unit/Media/Adapter/S3StorageAdapterTest.php` (6 tests)
  - upload() ≤ 100 MB calls PutObject with SSE-S3
  - upload() > 100 MB calls multipart API
  - upload() S3 exception → StorageException
  - download() returns DownloadResult with correct fields
  - download() NoSuchKey → FileNotFoundException
  - download() other S3Exception → StorageException
- [x] `tests/Unit/Media/UseCase/UploadMediaUseCaseTest.php` (3 tests)
  - Valid file → UploadResult with correct key/mimeType/size/uploadedAt
  - FileValidator throws InvalidMimeTypeException → propagates
  - FileValidator throws FileSizeLimitExceededException → propagates
- [x] `tests/Unit/Media/UseCase/DownloadMediaUseCaseTest.php` (3 tests)
  - Valid key → DownloadResult
  - FileNotFoundException → propagates
  - StorageException → propagates

### Step 10 — Code Summary
- [x] `aidlc-docs/construction/media/code/code-summary.md`

---

## Files: 15 new + 2 updated = 17 total
New: UploadMediaCommand, DownloadMediaCommand, UploadResult, UploadMediaUseCase, DownloadMediaUseCase, MimeTypeValidator, S3StorageAdapter, MediaController, UploadMediaRequest, MimeTypeValidatorTest, MimeTypeValidatorPropertyTest, S3StorageAdapterTest, UploadMediaUseCaseTest, DownloadMediaUseCaseTest, code-summary.md

Updated: AppServiceProvider (Unit 3 bindings), routes/api.php (media stubs → real routes)
