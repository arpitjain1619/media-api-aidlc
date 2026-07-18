# Build and Test Summary

## Construction Phase — Complete

All three units have been built and are ready for testing.

---

## Deliverables

### Application Code (workspace root)

```
app/
├── Domain/
│   ├── Auth/
│   │   ├── Contract/        TokenGeneratorInterface
│   │   ├── Exception/       InvalidCredentialsException, InvalidTokenException
│   │   └── ValueObject/     AccessToken, RefreshToken, TokenPair, ClientCredentials
│   └── Media/
│       ├── Contract/        UploadStorageInterface, DownloadStorageInterface, FileValidatorInterface
│       ├── Entity/          MediaFile
│       ├── Exception/       InvalidMimeTypeException, FileSizeLimitExceededException,
│       │                    FileNotFoundException, StorageException
│       └── ValueObject/     S3Key, MimeType, FileSize, DownloadResult
│
├── Application/
│   ├── Auth/
│   │   ├── Command/         IssueTokenCommand, RefreshTokenCommand
│   │   ├── DTO/             TokenPairResult
│   │   └── UseCase/         IssueTokenUseCase, RefreshTokenUseCase
│   └── Media/
│       ├── Command/         UploadMediaCommand, DownloadMediaCommand
│       ├── DTO/             UploadResult
│       └── UseCase/         UploadMediaUseCase, DownloadMediaUseCase
│
└── Infrastructure/
    ├── Auth/
    │   ├── Adapter/         JwtTokenAdapter
    │   └── Http/            AuthController, IssueTokenRequest, RefreshTokenRequest,
    │                        JwtAuthMiddleware
    ├── Foundation/
    │   ├── Exception/       GlobalExceptionHandler
    │   ├── Http/            RequestIdMiddleware, ApiResponse
    │   └── Provider/        AppServiceProvider
    └── Media/
        ├── Adapter/         S3StorageAdapter, MimeTypeValidator
        └── Http/            MediaController, UploadMediaRequest

bootstrap/   app.php, providers.php
config/      app.php, auth.php, cors.php, jwt.php, logging.php, media.php, scramble.php
routes/      api.php
docker/      nginx/default.conf, php/php.ini, php/www.conf, localstack/init.sh
Dockerfile, docker-compose.yml, .env.example
```

---

## Test Coverage

| Suite | Tests | PBT | Coverage Scope |
|---|---|---|---|
| Foundation | 21 | 4 PBT | ApiResponse, RequestIdMiddleware, GlobalExceptionHandler |
| Authentication | 20 | 2 PBT | JwtTokenAdapter, IssueTokenUseCase, RefreshTokenUseCase, JwtAuthMiddleware |
| Media | 18 | 1 PBT | MimeTypeValidator, S3StorageAdapter, UploadMediaUseCase, DownloadMediaUseCase |
| **Total** | **59** | **7 PBT** | |

---

## API Surface

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/healthz` | None | Health check |
| GET | `/docs/api.json` | Optional | OpenAPI 3.x spec (Scramble) |
| POST | `/v1/auth/token` | None (throttle:5,1) | Issue access + refresh token pair |
| POST | `/v1/auth/refresh` | None (throttle:5,1) | Refresh token pair |
| POST | `/v1/media` | Bearer JWT | Upload file to S3 |
| GET | `/v1/media/{key}` | Bearer JWT | Stream file from S3 |

---

## Quick-Start Checklist

```
[ ] cp .env.example .env
[ ] Fill in APP_KEY, JWT_SECRET, JWT_REFRESH_SECRET, APP_CLIENT_ID, APP_CLIENT_SECRET
[ ] docker compose up -d
[ ] composer install
[ ] php artisan key:generate   (or docker compose exec app php artisan key:generate)
[ ] curl http://localhost:8080/healthz   → {"status":"ok"}
[ ] vendor/bin/phpunit --testsuite=Unit  → 59 tests, 0 failures
[ ] Run integration tests from integration-test-instructions.md
```

---

## Security Baseline — Final Compliance Summary

| Rule | Covered By |
|---|---|
| SECURITY-01 (SSE-S3) | S3StorageAdapter — AES256 on every upload |
| SECURITY-03 (structured logging) | config/logging.php — JsonFormatter to stderr |
| SECURITY-05 (input validation) | MimeTypeValidator — finfo content detection; FormRequest validation |
| SECURITY-07 (secret management) | Dual-secret JWT; fail-fast constructor guard; SSM in production |
| SECURITY-08 (CORS) | config/cors.php — allowlist from env, fail-closed in production |
| SECURITY-09 (server info) | php.ini expose_php=Off; nginx server_tokens off |
| SECURITY-10 (unpredictable IDs) | S3Key::generate() — UUID v4 |
| SECURITY-12 (rate limiting) | throttle:5,1 on auth endpoints |
| SECURITY-13 (timing-safe auth) | hash_equals + password_verify — no short-circuit |
| SECURITY-15 (error leakage) | GlobalExceptionHandler — fail-closed, no internal detail in 500 |

---

## PBT Compliance Summary

| Rule | Test | Invariant |
|---|---|---|
| PBT-02 | ApiResponsePropertyTest, JwtTokenAdapterPropertyTest | Domain object invariants preserved |
| PBT-03 | MimeTypeValidatorPropertyTest | All configured MIME types always accepted |
| PBT-07 | ApiResponsePropertyTest | Status codes preserved in response envelope |
| PBT-08 | JwtTokenAdapterPropertyTest | Cross-secret token use always throws |
| PBT-09 | ApiResponsePropertyTest | Error code preserved in error envelope |
