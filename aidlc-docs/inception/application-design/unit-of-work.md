# Units of Work

## Development Model

| Decision | Choice |
|---|---|
| Sequencing | Overlapping — Unit N+1 begins once Unit N's interfaces and contracts are defined |
| Completion Gate | Code written + unit tests passing + integration tests against LocalStack passing for that unit's endpoints |
| Deployment Model | Single Laravel 13 monolith — units are development batches, not independently deployable services |

---

## Unit 1 — Foundation

### Purpose
Establish the project scaffold, clean architecture folder structure, cross-cutting middleware, Docker/LocalStack environment, and all shared infrastructure required by Units 2 and 3.

### Boundaries
- Everything that is NOT domain-specific (auth or media)
- All middleware, response helpers, exception handling, logging, Docker/LocalStack, Scramble

### Deliverables

| Category | Deliverable |
|---|---|
| Laravel project | PHP 8.4 + Laravel 13 project initialised with clean arch folder structure under `app/` |
| Composer | `composer.json` with pinned dependencies: `tymon/jwt-auth`, `aws/aws-sdk-php`, `dedoc/scramble`, `giorgiosironi/eris` |
| Folder structure | `app/Domain/`, `app/Application/`, `app/Infrastructure/Foundation/` scaffolded with placeholder files |
| Middleware | `RequestIdMiddleware` — UUID v4 injection + log context |
| Error handling | `GlobalExceptionHandler` — maps all domain exceptions to JSON error envelope; no stack traces |
| Response helper | `ApiResponse` — `success()` and `error()` static factories |
| DI container | `AppServiceProvider` stub (bindings added in Units 2 and 3) |
| API versioning | Route group `/v1` wired in `routes/api.php` |
| OpenAPI | Scramble configured; `GET /docs/api.json` served |
| Docker | `docker-compose.yml` with `app` (PHP-FPM 8.4), `nginx`, `localstack` services |
| LocalStack bootstrap | `docker/localstack/init.sh` — creates S3 bucket on LocalStack startup |
| Environment | `.env.example` with all required variables documented |
| Config | `config/media.php` — allowed MIME types, size limits per category |
| Tests | Feature test confirming `GET /docs/api.json` returns 200; unit tests for `ApiResponse` |

### Interfaces Defined (enables Unit 2 to start)
All Domain contracts are defined as PHP interfaces in this unit (empty implementations):
- `App\Domain\Auth\Contract\TokenGeneratorInterface`
- `App\Domain\Media\Contract\UploadStorageInterface`
- `App\Domain\Media\Contract\DownloadStorageInterface`
- `App\Domain\Media\Contract\FileValidatorInterface`

### Completion Gate
- [ ] `docker compose up` starts all services without errors
- [ ] LocalStack S3 bucket created on startup
- [ ] `GET /docs/api.json` returns 200
- [ ] `ApiResponse::success()` and `ApiResponse::error()` unit tests pass
- [ ] `RequestIdMiddleware` unit test passes (UUID injected, forwarded in response)
- [ ] `GlobalExceptionHandler` unit tests pass (all mapped exceptions return correct HTTP codes)

---

## Unit 2 — Authentication

### Purpose
Implement self-issued JWT authentication: issue a token pair on `POST /v1/auth/token`, refresh on `POST /v1/auth/refresh`, and protect all downstream routes via `JwtAuthMiddleware`.

### Boundaries
- Auth domain (ClientCredentials, AccessToken, RefreshToken value objects)
- Auth application layer (IssueTokenUseCase, RefreshTokenUseCase)
- Auth infrastructure (JwtTokenAdapter, AuthController, Form Requests, JwtAuthMiddleware)

### Pre-condition (Overlapping start)
May begin as soon as Unit 1 has defined `TokenGeneratorInterface` — the adapter can be built and tested against the interface before Unit 1's full implementation is complete.

### Deliverables

| Category | Deliverable |
|---|---|
| Domain VOs | `ClientCredentials`, `AccessToken`, `RefreshToken` (readonly classes) |
| Domain exceptions | `InvalidCredentialsException`, `InvalidTokenException` |
| Domain interface | `TokenGeneratorInterface` (implemented here) |
| Application | `IssueTokenUseCase`, `RefreshTokenUseCase`, all Auth DTOs |
| Infrastructure adapter | `JwtTokenAdapter` wrapping `tymon/jwt-auth`; issues + validates access and refresh tokens |
| Infrastructure HTTP | `AuthController`, `IssueTokenRequest`, `RefreshTokenRequest` |
| Middleware | `JwtAuthMiddleware` — validates Bearer token; returns 401 on failure |
| Throttle | `ThrottleRequests` applied to both auth endpoints (5 req/min, SECURITY-12) |
| DI bindings | `TokenGeneratorInterface` → `JwtTokenAdapter` registered in `AppServiceProvider` |
| Routes | `POST /v1/auth/token`, `POST /v1/auth/refresh` added to `routes/api.php` |
| Tests | Unit tests for VOs, use cases; integration tests: valid/invalid credentials → correct JWT/401 response against LocalStack-aware app |

### Completion Gate
- [ ] `POST /v1/auth/token` with valid credentials returns access + refresh token pair (HTTP 201)
- [ ] `POST /v1/auth/token` with invalid credentials returns 401 error envelope
- [ ] `POST /v1/auth/refresh` with valid refresh token returns new token pair
- [ ] `POST /v1/auth/refresh` with expired/invalid token returns 401
- [ ] Throttle middleware blocks after 5 failed attempts within 1 minute
- [ ] `JwtAuthMiddleware` blocks a request to a protected route with invalid/missing token → 401
- [ ] All unit tests passing; integration tests passing

---

## Unit 3 — Media

### Purpose
Implement file upload (`POST /v1/media`) and streamed file download (`GET /v1/media/{key}`) with full MIME + size validation and S3 (LocalStack locally, real AWS in production).

### Boundaries
- Media domain (MediaFile entity, S3Key, MimeType, FileSize value objects, storage and validator interfaces)
- Media application layer (UploadMediaUseCase, DownloadMediaUseCase)
- Media infrastructure (S3StorageAdapter, MimeTypeValidator, MediaController, UploadMediaRequest)

### Pre-condition (Overlapping start)
May begin as soon as Unit 1 has defined `UploadStorageInterface`, `DownloadStorageInterface`, and `FileValidatorInterface` — adapters and use cases can be built and tested independently.
JWT middleware from Unit 2 must be complete before integration tests for Unit 3 run (protected routes).

### Deliverables

| Category | Deliverable |
|---|---|
| Domain entity | `MediaFile` |
| Domain VOs | `S3Key`, `MimeType`, `FileSize` (readonly classes) |
| Domain exceptions | `InvalidMimeTypeException`, `FileSizeLimitExceededException`, `FileNotFoundException`, `StorageException` |
| Domain interfaces | `UploadStorageInterface`, `DownloadStorageInterface`, `FileValidatorInterface` (implemented here) |
| Application | `UploadMediaUseCase`, `DownloadMediaUseCase`, all Media DTOs |
| Infrastructure adapter | `S3StorageAdapter` — streaming PUT (multipart for files > 100 MB), streaming GET; auto-switches to LocalStack endpoint when `APP_ENV=local` |
| Infrastructure adapter | `MimeTypeValidator` — PHP `finfo` content-based MIME detection; returns `MediaFile` entity |
| Infrastructure HTTP | `MediaController`, `UploadMediaRequest` |
| DI bindings | All media interfaces → concrete adapters registered in `AppServiceProvider` |
| Routes | `POST /v1/media`, `GET /v1/media/{key}` behind `JwtAuthMiddleware` |
| PHP-FPM config | `post_max_size = 5120M`, `upload_max_filesize = 5120M` in Docker PHP-FPM config |
| Tests | Unit tests for VOs, use cases, validator; integration tests: upload image/video → correct key returned; download → streamed response; invalid MIME/size → 422; missing key → 404; all against LocalStack S3 |
| PBT tests | `S3Key` round-trip (PBT-02); `MimeType` allowlist invariant (PBT-03); using `giorgiosironi/eris` (PBT-09) |

### Completion Gate
- [ ] `POST /v1/media` with valid JPEG (≤ 20 MB) returns `{"success": true, "data": {"key": "..."}}`
- [ ] `POST /v1/media` with valid MP4 (≤ 5 GB) returns correct key
- [ ] `POST /v1/media` with disallowed MIME type returns 422 error envelope
- [ ] `POST /v1/media` with oversized file returns 422 error envelope
- [ ] `GET /v1/media/{key}` streams file with correct `Content-Type` and `Content-Length`
- [ ] `GET /v1/media/{key}` with non-existent key returns 404
- [ ] All unit, integration, and PBT tests passing
- [ ] Files are present in LocalStack S3 bucket after upload

---

## Code Organisation Strategy (Greenfield)

All three units live in the same Laravel 13 project under `app/`. The clean architecture layers (`Domain/`, `Application/`, `Infrastructure/`) are sub-namespaces of `App\`. No `src/` directory is used (Q1=A).

```
composer.json autoload:
{
  "autoload": {
    "psr-4": {
      "App\\": "app/"
    }
  }
}
```

Unit boundaries are enforced by namespace and directory convention, not by separate Composer packages or modules.
