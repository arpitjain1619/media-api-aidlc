# Components

Folder layout: `app/Domain/`, `app/Application/`, `app/Infrastructure/` (Q1=A)
Value Objects and DTOs: PHP 8.4 `readonly class` (Q2=A)

---

## Domain Layer (`app/Domain/`)

> No framework imports. Pure PHP 8.4. All classes are framework-agnostic.

### Auth Domain (`app/Domain/Auth/`)

| Component | Type | Namespace | Responsibility |
|---|---|---|---|
| `ClientCredentials` | Value Object | `App\Domain\Auth\ValueObject` | Holds `clientId` and `clientSecret`; enforces non-empty invariant on construction |
| `AccessToken` | Value Object | `App\Domain\Auth\ValueObject` | Holds a signed JWT string and its expiry timestamp; immutable |
| `RefreshToken` | Value Object | `App\Domain\Auth\ValueObject` | Holds a refresh token string and its expiry timestamp; immutable |
| `InvalidCredentialsException` | Exception | `App\Domain\Auth\Exception` | Thrown when client_id or client_secret does not match the configured values |
| `TokenGeneratorInterface` | Contract | `App\Domain\Auth\Contract` | Abstracts JWT generation and validation; implemented in Infrastructure |

### Media Domain (`app/Domain/Media/`)

| Component | Type | Namespace | Responsibility |
|---|---|---|---|
| `MediaFile` | Entity | `App\Domain\Media\Entity` | Core domain entity: holds stream handle, MIME type, size in bytes, and upload timestamp |
| `S3Key` | Value Object | `App\Domain\Media\ValueObject` | Encapsulates the date-based key pattern `{YYYY}/{MM}/{DD}/{uuid}.{ext}`; validates format on construction |
| `MimeType` | Value Object | `App\Domain\Media\ValueObject` | Wraps a validated MIME type string; validates against the configured allowlist on construction |
| `FileSize` | Value Object | `App\Domain\Media\ValueObject` | Wraps file size in bytes; validates against per-category limits on construction |
| `InvalidMimeTypeException` | Exception | `App\Domain\Media\Exception` | Thrown when a file's detected MIME type is not in the allowlist |
| `FileSizeLimitExceededException` | Exception | `App\Domain\Media\Exception` | Thrown when a file exceeds the per-category size limit |
| `UploadStorageInterface` | Contract | `App\Domain\Media\Contract` | Abstracts uploading a file stream to storage; implemented by `S3StorageAdapter` |
| `DownloadStorageInterface` | Contract | `App\Domain\Media\Contract` | Abstracts downloading a file stream from storage; implemented by `S3StorageAdapter` |
| `FileValidatorInterface` | Contract | `App\Domain\Media\Contract` | Abstracts MIME + size validation; implemented by `MimeTypeValidator` |

---

## Application Layer (`app/Application/`)

> Depends only on Domain interfaces and Value Objects. No framework imports.

### Auth Application (`app/Application/Auth/`)

| Component | Type | Namespace | Responsibility |
|---|---|---|---|
| `IssueTokenUseCase` | Use Case | `App\Application\Auth\UseCase` | Validates client credentials against env-var values, delegates token pair generation to `TokenGeneratorInterface` |
| `RefreshTokenUseCase` | Use Case | `App\Application\Auth\UseCase` | Validates a refresh token, delegates new token pair generation to `TokenGeneratorInterface` |
| `IssueTokenCommand` | DTO | `App\Application\Auth\DTO` | Input DTO for `IssueTokenUseCase`; holds `clientId` and `clientSecret` |
| `RefreshTokenCommand` | DTO | `App\Application\Auth\DTO` | Input DTO for `RefreshTokenUseCase`; holds `refreshToken` string |
| `TokenPairResult` | DTO | `App\Application\Auth\DTO` | Output DTO; holds `accessToken`, `refreshToken`, `expiresIn` (seconds), and `tokenType` |

### Media Application (`app/Application/Media/`)

| Component | Type | Namespace | Responsibility |
|---|---|---|---|
| `UploadMediaUseCase` | Use Case | `App\Application\Media\UseCase` | Orchestrates: validate file → generate S3 key → upload stream to storage |
| `DownloadMediaUseCase` | Use Case | `App\Application\Media\UseCase` | Orchestrates: resolve S3 key → fetch stream from storage → return result |
| `UploadMediaCommand` | DTO | `App\Application\Media\DTO` | Input DTO; holds PHP stream resource, MIME type string, size in bytes, upload `DateTimeImmutable` |
| `UploadMediaResult` | DTO | `App\Application\Media\DTO` | Output DTO; holds `s3Key` string |
| `DownloadMediaCommand` | DTO | `App\Application\Media\DTO` | Input DTO; holds `s3Key` string |
| `DownloadMediaResult` | DTO | `App\Application\Media\DTO` | Output DTO; holds PHP stream resource, `mimeType` string, `contentLength` int |

---

## Infrastructure Layer (`app/Infrastructure/`)

> Implements Domain contracts. Depends on Laravel, AWS SDK, tymon/jwt-auth. Wires everything together.

### Auth Infrastructure (`app/Infrastructure/Auth/`)

| Component | Type | Namespace | Responsibility |
|---|---|---|---|
| `JwtTokenAdapter` | Adapter | `App\Infrastructure\Auth\Adapter` | Implements `TokenGeneratorInterface`; wraps `tymon/jwt-auth` to issue and validate JWT access + refresh token pairs |
| `AuthController` | Controller | `App\Infrastructure\Auth\Http\Controller` | Handles `POST /v1/auth/token` and `POST /v1/auth/refresh`; delegates to use cases; formats response envelope |
| `IssueTokenRequest` | Form Request | `App\Infrastructure\Auth\Http\Request` | Validates `client_id` (required, string) and `client_secret` (required, string) |
| `RefreshTokenRequest` | Form Request | `App\Infrastructure\Auth\Http\Request` | Validates `refresh_token` (required, string) |
| `JwtAuthMiddleware` | Middleware | `App\Infrastructure\Auth\Http\Middleware` | Extracts and validates Bearer token on every protected route; returns 401 on failure |

### Media Infrastructure (`app/Infrastructure/Media/`)

| Component | Type | Namespace | Responsibility |
|---|---|---|---|
| `S3StorageAdapter` | Adapter | `App\Infrastructure\Media\Adapter` | Implements `UploadStorageInterface` and `DownloadStorageInterface`; uses AWS SDK streaming PUT (multipart for large files) and streaming GET; connects to LocalStack in local env |
| `MimeTypeValidator` | Adapter | `App\Infrastructure\Media\Adapter` | Implements `FileValidatorInterface`; uses PHP `finfo` for content-based MIME detection; builds `MediaFile` entity on success |
| `MediaController` | Controller | `App\Infrastructure\Media\Http\Controller` | Handles `POST /v1/media` and `GET /v1/media/{key}`; delegates to use cases; streams download via `StreamedResponse` |
| `UploadMediaRequest` | Form Request | `App\Infrastructure\Media\Http\Request` | Validates multipart file field presence and basic size pre-check |

### Foundation Infrastructure (`app/Infrastructure/Foundation/`)

| Component | Type | Namespace | Responsibility |
|---|---|---|---|
| `RequestIdMiddleware` | Middleware | `App\Infrastructure\Foundation\Http\Middleware` | Generates/propagates `X-Request-ID` UUID; injects into log context for every request |
| `ApiResponse` | Helper | `App\Infrastructure\Foundation\Http\Response` | Static factory for success/error JSON envelopes: `{"success": bool, "data"/"error": {...}}` |
| `GlobalExceptionHandler` | Handler | `App\Infrastructure\Foundation\Exception` | Top-level Laravel exception handler; maps domain exceptions to HTTP codes; never exposes stack traces (SECURITY-09, SECURITY-15) |
| `AppServiceProvider` | Provider | `App\Infrastructure\Foundation\Provider` | Registers all DI bindings: interfaces → concrete adapters |
