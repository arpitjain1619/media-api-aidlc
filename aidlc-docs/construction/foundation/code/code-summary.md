# Code Summary — Unit 1: Foundation

## Files Created

### Scaffold & Entry
| File | Description |
|---|---|
| `composer.json` | All PHP deps: Laravel 13, ramsey/uuid, dedoc/scramble, tymon/jwt-auth, aws/aws-sdk-php; dev: phpunit/11, eris/0.14, mockery/1 |
| `bootstrap/app.php` | Laravel 13 bootstrap: routes, CORS + RequestId middleware, exception handler delegation |
| `bootstrap/providers.php` | Registers AppServiceProvider and ScrambleServiceProvider |
| `phpunit.xml` | Unit + Feature test suites; testing env vars |
| `public/index.php` | HTTP entry point |
| `config/app.php` | Minimal app config (no DB, no cache) |
| `.env.example` | All 18 env vars documented with local defaults |
| `.gitignore` | Ignores .env, vendor, IDE files, log files |

### Domain — Auth
| File | Description |
|---|---|
| `app/Domain/Auth/ValueObject/AccessToken.php` | `readonly class` — token string + expiresAt |
| `app/Domain/Auth/ValueObject/RefreshToken.php` | `readonly class` — token string + expiresAt |
| `app/Domain/Auth/ValueObject/TokenPair.php` | `readonly class` — wraps AccessToken + RefreshToken |
| `app/Domain/Auth/ValueObject/ClientCredentials.php` | `readonly class` — clientId + clientSecret; rejects empty |
| `app/Domain/Auth/Contract/TokenGeneratorInterface.php` | Contract: issue / validateAccess / refresh |
| `app/Domain/Auth/Exception/InvalidCredentialsException.php` | Extends RuntimeException |
| `app/Domain/Auth/Exception/InvalidTokenException.php` | Extends RuntimeException |

### Domain — Media
| File | Description |
|---|---|
| `app/Domain/Media/ValueObject/S3Key.php` | `readonly class` — value + `generate(date,ext)` factory using ramsey/uuid |
| `app/Domain/Media/ValueObject/MimeType.php` | `readonly class` — validates against config allowlist; isImage/isVideo/toExtension |
| `app/Domain/Media/ValueObject/FileSize.php` | `readonly class` — validates bytes against per-category size limit from config |
| `app/Domain/Media/ValueObject/DownloadResult.php` | `readonly class` — stream + mimeType + contentLength |
| `app/Domain/Media/Entity/MediaFile.php` | Mutable entity — holds stream resource |
| `app/Domain/Media/Contract/UploadStorageInterface.php` | ISP: upload-only contract |
| `app/Domain/Media/Contract/DownloadStorageInterface.php` | ISP: download-only contract |
| `app/Domain/Media/Contract/FileValidatorInterface.php` | Validate uploadedFile → MediaFile |
| `app/Domain/Media/Exception/InvalidMimeTypeException.php` | Extends RuntimeException |
| `app/Domain/Media/Exception/FileSizeLimitExceededException.php` | Extends RuntimeException |
| `app/Domain/Media/Exception/FileNotFoundException.php` | Extends RuntimeException |
| `app/Domain/Media/Exception/StorageException.php` | Extends RuntimeException |

### Infrastructure — Foundation
| File | Description |
|---|---|
| `app/Infrastructure/Foundation/Http/Response/ApiResponse.php` | Static success/error envelope builder (BR-01) |
| `app/Infrastructure/Foundation/Http/Middleware/RequestIdMiddleware.php` | Accept upstream X-Request-ID or generate UUID v4; inject into Log::withContext; forward in response (BR-02) |
| `app/Infrastructure/Foundation/Exception/GlobalExceptionHandler.php` | 10-case match; generic 500 messages; no stack trace leakage; fail-closed inner catch (BR-03, SECURITY-15) |
| `app/Infrastructure/Foundation/Provider/AppServiceProvider.php` | DI stubs with TODO comments for Units 2 + 3 |

### Configuration
| File | Description |
|---|---|
| `config/logging.php` | Stack → stderr → JsonFormatter (Monolog); minimal fields; LOG_LEVEL from env |
| `config/cors.php` | CORS allowlist from CORS_ALLOWED_ORIGINS; fail-closed in production; local default (BR-05, SECURITY-08) |
| `config/media.php` | MIME type allowlist (4 image + 3 video) and per-category size limits (20 MB / 5 GB) |
| `config/scramble.php` | Scramble at /docs/api.json; conditional middleware per DOCS_PUBLIC env var (BR-06) |

### Routes
| File | Description |
|---|---|
| `routes/api.php` | /healthz; /v1/auth/token stub (throttle:5,1); /v1/auth/refresh stub; /v1/media stubs (auth:api); 501 responses until Units 2/3 |

### Docker
| File | Description |
|---|---|
| `Dockerfile` | php:8.4-fpm-alpine; fileinfo/mbstring/pcntl/bcmath/opcache extensions; composer install --no-dev |
| `docker-compose.yml` | app + nginx + localstack; media-api-net bridge; LocalStack health check |
| `docker/php/php.ini` | 5120M upload/post; 600s execution; 256M memory; expose_php=Off |
| `docker/php/www.conf` | pm=dynamic; max_children=20; max_requests=500; request_terminate_timeout=660 |
| `docker/nginx/default.conf` | 5120M body; 660s fastcgi timeouts; server_tokens off; fastcgi_buffering off; deny .* |
| `docker/localstack/init.sh` | Creates S3 bucket via awslocal on LocalStack ready signal |

### Tests
| File | Description |
|---|---|
| `tests/Unit/Foundation/Http/Response/ApiResponseTest.php` | 10 conventional tests: structure, status codes, code preservation, details |
| `tests/Unit/Foundation/Http/Response/ApiResponsePropertyTest.php` | 4 PBT properties using eris: success invariant, error invariant, code preservation, status preservation |
| `tests/Unit/Foundation/Http/Middleware/RequestIdMiddlewareTest.php` | 5 tests: UUID generation, upstream passthrough, format validation, empty header handling, log context |
| `tests/Unit/Foundation/Exception/GlobalExceptionHandlerTest.php` | 12 tests: all 10 exception mappings, no-leakage, envelope format, log context |

---

## Requirements Satisfied

| Requirement | Status |
|---|---|
| FR-05 — Error envelope `{"success":..., "error":{...}}` | ✅ ApiResponse + GlobalExceptionHandler |
| FR-07 — Docker Compose + LocalStack | ✅ docker-compose.yml + init.sh |
| NFR-01 — PHP 8.4, Laravel 13, all packages in composer.json | ✅ |
| NFR-02 — `/v1/` API versioning | ✅ routes/api.php |
| NFR-03 — Clean architecture: Domain / Application / Infrastructure | ✅ directory structure + all classes |
| NFR-04 — SOLID design (ISP: two separate storage interfaces) | ✅ UploadStorageInterface + DownloadStorageInterface |
| NFR-05 — No database, no cache | ✅ no DB/cache config or drivers |
| NFR-08 — Response consistency | ✅ ApiResponse |
| NFR-09 — Structured JSON logging + X-Request-ID | ✅ logging.php + RequestIdMiddleware |
| SECURITY-03 — Structured logging | ✅ JsonFormatter stderr channel |
| SECURITY-08 — CORS allowlist, no wildcard | ✅ config/cors.php fail-closed in production |
| SECURITY-09 — Hide PHP/Nginx version | ✅ expose_php=Off, server_tokens off |
| SECURITY-10 — Pinned dependency versions | ✅ explicit semver in composer.json + explicit image tags |
| SECURITY-12 — Secrets via env | ✅ .env.example; no hardcoded secrets in code |
| SECURITY-15 — Fail-closed exception handler | ✅ GlobalExceptionHandler catch-all with inner catch |
| PBT-02, PBT-03, PBT-07, PBT-08, PBT-09 | ✅ ApiResponsePropertyTest with 4 eris properties |

---

## Deferred Items (Units 2 + 3)

- `AppServiceProvider::register()` — DI bindings commented out; Units 2/3 will uncomment and implement
- Auth endpoints in `routes/api.php` — 501 stubs; controllers added in Unit 2
- Media endpoints in `routes/api.php` — 501 stubs; controllers added in Unit 3
- `JwtAuthMiddleware` — defined and registered in Unit 2
