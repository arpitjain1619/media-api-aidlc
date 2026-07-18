# Services

## Service Definitions and Orchestration Patterns

### Overview

The application layer contains four use-case services. Each is a single-public-method class that:
- Accepts an input DTO (Command)
- Orchestrates domain logic via injected interfaces
- Returns an output DTO (Result)
- Never touches HTTP, Laravel, or AWS SDK directly

---

## Auth Services

### `IssueTokenUseCase`

**Triggered by**: `POST /v1/auth/token`

**Orchestration flow**:
```
AuthController
  └─► IssueTokenUseCase.execute(IssueTokenCommand)
        1. Build ClientCredentials VO from command (validates non-empty)
        2. Compare clientId + clientSecret against env-var values
           └─ Mismatch → throw InvalidCredentialsException
        3. Call TokenGeneratorInterface::issue(clientId)
        4. Return TokenPairResult { accessToken, refreshToken, expiresIn, tokenType }
AuthController
  └─► ApiResponse::success(['token' => ..., 'refresh_token' => ..., 'expires_in' => ..., 'token_type' => 'Bearer'])
```

**Input**: `IssueTokenCommand { clientId, clientSecret }`
**Output**: `TokenPairResult { accessToken, refreshToken, expiresIn, tokenType }`
**Errors**: `InvalidCredentialsException` → 401

---

### `RefreshTokenUseCase`

**Triggered by**: `POST /v1/auth/refresh`

**Orchestration flow**:
```
AuthController
  └─► RefreshTokenUseCase.execute(RefreshTokenCommand)
        1. Call TokenGeneratorInterface::refresh(refreshToken)
           └─ Invalid/expired → throw InvalidTokenException
        2. Return new TokenPairResult
AuthController
  └─► ApiResponse::success([...])
```

**Input**: `RefreshTokenCommand { refreshToken }`
**Output**: `TokenPairResult { accessToken, refreshToken, expiresIn, tokenType }`
**Errors**: `InvalidTokenException` → 401

---

## Media Services

### `UploadMediaUseCase`

**Triggered by**: `POST /v1/media`

**Orchestration flow**:
```
MediaController
  └─► UploadMediaUseCase.execute(UploadMediaCommand)
        1. Call FileValidatorInterface::validate(stream, uploadedAt)
           ├─ Invalid MIME → throw InvalidMimeTypeException
           └─ Size exceeded → throw FileSizeLimitExceededException
           └─ Returns MediaFile entity
        2. Generate S3Key::generate(uploadedAt, mimeType.toExtension())
        3. Call UploadStorageInterface::upload(key, stream, mimeType, sizeBytes)
           └─ Failure → throw StorageException
        4. Return UploadMediaResult { s3Key }
MediaController
  └─► ApiResponse::success(['key' => s3Key], 201)
```

**Input**: `UploadMediaCommand { stream, mimeType, sizeBytes, uploadedAt }`
**Output**: `UploadMediaResult { s3Key }`
**Errors**:
- `InvalidMimeTypeException` → 422
- `FileSizeLimitExceededException` → 422
- `StorageException` → 500

**Streaming note**: The file stream is passed by reference through all layers. The `S3StorageAdapter` uses multipart upload for files exceeding 100 MB to avoid memory pressure. PHP-FPM is configured with `post_max_size` and `upload_max_filesize` matching the 5 GB video limit.

---

### `DownloadMediaUseCase`

**Triggered by**: `GET /v1/media/{key}`

**Orchestration flow**:
```
MediaController
  └─► DownloadMediaUseCase.execute(DownloadMediaCommand)
        1. Call DownloadStorageInterface::download(S3Key)
           ├─ Not found → throw FileNotFoundException
           └─ Failure → throw StorageException
           └─ Returns DownloadResult { stream, mimeType, contentLength }
        2. Return DownloadMediaResult { stream, mimeType, contentLength }
MediaController
  └─► StreamedResponse (pipes stream to client; sets Content-Type, Content-Length)
```

**Input**: `DownloadMediaCommand { s3Key }`
**Output**: `DownloadMediaResult { stream, mimeType, contentLength }`
**Errors**:
- `FileNotFoundException` → 404
- `StorageException` → 500

**Streaming note**: The controller uses Laravel's `StreamedResponse` with `fpassthru($stream)` as the callback. This ensures the S3 object body is piped directly to the HTTP response without loading the entire file into PHP memory. Critical for 5 GB video downloads.

---

## Dependency Injection Bindings (`AppServiceProvider`)

```php
$this->app->bind(TokenGeneratorInterface::class, JwtTokenAdapter::class);
$this->app->bind(UploadStorageInterface::class, S3StorageAdapter::class);
$this->app->bind(DownloadStorageInterface::class, S3StorageAdapter::class);
$this->app->bind(FileValidatorInterface::class, MimeTypeValidator::class);
```

The `S3StorageAdapter` is resolved as a singleton (single SDK client instance per request lifecycle):

```php
$this->app->singleton(S3StorageAdapter::class, function ($app) {
    return new S3StorageAdapter(/* S3 client config from env */);
});
```

---

## Cross-Cutting Services (Foundation)

### `RequestIdMiddleware`
Runs on every request. Adds `request_id` to Laravel's log context via `Log::withContext()`. This ensures every log line emitted during a request includes the correlation ID (SECURITY-03).

### `GlobalExceptionHandler`
Maps domain exceptions to HTTP responses. Exception-to-status mapping:

| Exception | HTTP Status | Error Code |
|---|---|---|
| `InvalidCredentialsException` | 401 | `INVALID_CREDENTIALS` |
| `InvalidTokenException` | 401 | `INVALID_TOKEN` |
| `InvalidMimeTypeException` | 422 | `INVALID_MIME_TYPE` |
| `FileSizeLimitExceededException` | 422 | `FILE_SIZE_EXCEEDED` |
| `FileNotFoundException` | 404 | `FILE_NOT_FOUND` |
| `StorageException` | 500 | `STORAGE_ERROR` |
| `ValidationException` (Laravel) | 422 | `VALIDATION_ERROR` |
| Unhandled `Throwable` | 500 | `INTERNAL_ERROR` |

All 500 responses return a generic message only — no stack traces, no internal paths (SECURITY-09, SECURITY-15).
