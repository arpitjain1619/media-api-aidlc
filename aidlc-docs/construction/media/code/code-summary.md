# Code Summary — Unit 3: Media

## Files Created (15 new)

### Application Layer
| File | Purpose |
|---|---|
| `app/Application/Media/Command/UploadMediaCommand.php` | readonly DTO: filePath, fileSize, uploadedAt |
| `app/Application/Media/Command/DownloadMediaCommand.php` | readonly DTO: key (raw S3 key from route) |
| `app/Application/Media/DTO/UploadResult.php` | readonly DTO: key, mimeType, size, uploadedAt |
| `app/Application/Media/UseCase/UploadMediaUseCase.php` | validate → generate S3Key → upload → Log::info('media.uploaded') → UploadResult |
| `app/Application/Media/UseCase/DownloadMediaUseCase.php` | download from S3 → Log::info('media.downloaded') → DownloadResult |

### Infrastructure Layer
| File | Purpose |
|---|---|
| `app/Infrastructure/Media/Adapter/MimeTypeValidator.php` | Implements FileValidatorInterface; finfo content detection; constructs MimeType + FileSize VOs |
| `app/Infrastructure/Media/Adapter/S3StorageAdapter.php` | Implements UploadStorageInterface + DownloadStorageInterface; PutObject ≤ 100 MB; multipart > 100 MB with abort-on-failure; streaming GetObject |
| `app/Infrastructure/Media/Http/Controller/MediaController.php` | upload → 201 JSON; download → StreamedResponse (Content-Disposition: inline, fpassthru) |
| `app/Infrastructure/Media/Http/Request/UploadMediaRequest.php` | FormRequest: file (required, file) |

### Tests (5 files, 18 tests total)
| File | Tests |
|---|---|
| `tests/Unit/Media/Adapter/MimeTypeValidatorTest.php` | 5: JPEG detection, invalid MIME, size limit, PNG detection, uploadedAt preservation |
| `tests/Unit/Media/Adapter/MimeTypeValidatorPropertyTest.php` | 1 PBT (PBT-03): all configured MIME types always accepted by MimeType VO |
| `tests/Unit/Media/Adapter/S3StorageAdapterTest.php` | 6: small upload (PutObject+SSE-S3), large upload (multipart), upload error, download success, NoSuchKey→404, other error→500 |
| `tests/Unit/Media/UseCase/UploadMediaUseCaseTest.php` | 3: valid file, invalid MIME propagation, size exceeded propagation |
| `tests/Unit/Media/UseCase/DownloadMediaUseCaseTest.php` | 3: valid key, FileNotFoundException propagation, StorageException propagation |

### Documentation
| File | Purpose |
|---|---|
| `aidlc-docs/construction/media/code/code-summary.md` | This file |

## Files Updated (2)

| File | Change |
|---|---|
| `app/Infrastructure/Foundation/Provider/AppServiceProvider.php` | Activated Unit 3 DI bindings: S3Client singleton (conditional credentials: LocalStack vs IAM role), S3StorageAdapter singleton, UploadStorageInterface + DownloadStorageInterface + FileValidatorInterface bindings |
| `routes/api.php` | Media stubs replaced with real MediaController routes; `ApiResponse` NOT_IMPLEMENTED stubs removed |

## Key Design Points

**S3StorageAdapter** is the only concrete class that satisfies both `UploadStorageInterface` and `DownloadStorageInterface`. It is registered as a singleton so the S3Client's HTTP connection pool is shared between upload and download operations.

**MimeTypeValidator** uses `finfo_open(FILEINFO_MIME_TYPE)` — client `Content-Type` header and filename extension are completely ignored. The `MimeType` VO constructor validates against `config('media.allowed_mime_types')`.

**MediaController::download** returns a `StreamedResponse` with `fpassthru($result->stream)`. Headers (Content-Type, Content-Length, Content-Disposition: inline) are set before the body callback runs. The full file is never buffered in PHP memory.

**Multipart upload**: threshold is 100 MB, part size is 5 MB. `AbortMultipartUpload` is called on any `\Throwable` — prevents orphaned parts.

**S3Client DI**: When `AWS_ACCESS_KEY_ID` is set (local/LocalStack), explicit credentials are passed. When absent (production ECS), the SDK resolves the ECS task role via instance metadata automatically.

## Security Baseline Compliance

| Rule | Status |
|---|---|
| SECURITY-05 (content-based input validation) | Compliant — finfo, client inputs ignored |
| SECURITY-01/equivalent (encryption at rest) | Compliant — `ServerSideEncryption: AES256` on every PutObject and CreateMultipartUpload |
| SECURITY-10/equivalent (unpredictable resource IDs) | Compliant — S3Key uses UUID v4 |
| SECURITY-15 (no leakage) | Compliant — StorageException logged, never in response body |

## PBT Compliance

| Rule | Status |
|---|---|
| PBT-03 (domain contract invariants) | Compliant — all configured MIME types always accepted; toExtension() always returns non-empty string |
