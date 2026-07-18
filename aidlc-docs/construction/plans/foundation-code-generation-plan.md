# Code Generation Plan — Unit 1: Foundation

> This document is the single source of truth for Foundation code generation.
> Every step in Part 2 must follow this plan exactly. Mark each step [x] immediately upon completion.

---

## Unit Context

| Property | Value |
|---|---|
| Unit name | Foundation |
| Workspace root | `/home/arjain/workspace/arpit/media-api` |
| Project type | Greenfield — Laravel 13 monolith |
| Code location | Workspace root (NEVER in `aidlc-docs/`) |
| Dependencies | None — Foundation defines contracts used by Units 2 and 3 |

## Requirements Coverage

| Requirement | Covered by step(s) |
|---|---|
| FR-05 — Error envelope | Step 7 (ApiResponse), Step 9 (GlobalExceptionHandler) |
| FR-07 — Docker + LocalStack | Step 14 |
| NFR-01 — Dependency versions | Step 1 (composer.json) |
| NFR-02 — `/v1/` versioning | Step 12 (routes/api.php) |
| NFR-03 — Clean architecture dirs | Step 1 |
| NFR-04 — SOLID interfaces | Steps 2–6 |
| NFR-05 — No database/cache | Step 1 (no DB/cache drivers installed) |
| NFR-08 — Response consistency | Step 7 |
| NFR-09 — Observability | Steps 8, 11 |
| SECURITY-03 — Structured logging | Step 11 (config/logging.php) |
| SECURITY-08 — CORS allowlist | Step 11 (config/cors.php) |
| SECURITY-09 — Security hardening | Step 14 (php.ini, nginx), Step 9 |
| SECURITY-10 — Dependency pinning | Step 1 (composer.json), Step 14 (Dockerfile) |
| SECURITY-12 — Secrets via env | Steps 13, 15 (.env.example) |
| SECURITY-15 — Fail-closed handler | Step 9 |
| PBT-02, PBT-03, PBT-07, PBT-08, PBT-09 | Step 17 (property-based tests) |

---

## Part 2 — Generation Steps

### Step 1 — Laravel 13 Project Scaffold
- [x] Create `composer.json` declaring:
  - `require`: `php ^8.4`, `laravel/framework ^13.0`, `ramsey/uuid ^4.x`, `dedoc/scramble ^0.x`, `tymon/jwt-auth ^2.1`, `aws/aws-sdk-php ^3.x`
  - `require-dev`: `phpunit/phpunit ^11.x`, `giorgiosironi/eris ^0.14`, `mockery/mockery ^1.x`
  - Autoload PSR-4: `App\` → `app/`, `Database\Factories\` → `database/factories/`, `Database\Seeders\` → `database/seeders/`
  - Autoload-dev: `Tests\` → `tests/`
  - Scripts: `post-autoload-dump` for Illuminate package discovery
  - Laravel minimal: `extra.laravel.dont-discover: []`
- [x] Create `bootstrap/providers.php` registering `App\Infrastructure\Foundation\Provider\AppServiceProvider::class`
- [x] Create `phpunit.xml` with test suites: `Unit` (`tests/Unit`) and `Feature` (`tests/Feature`)
- [x] Create `app/Domain/` directory tree: `Auth/Contract/`, `Auth/Exception/`, `Auth/ValueObject/`, `Media/Contract/`, `Media/Entity/`, `Media/Exception/`, `Media/ValueObject/`
- [x] Create `app/Application/` directory tree: `Auth/UseCase/`, `Auth/DTO/`, `Media/UseCase/`, `Media/DTO/`
- [x] Create `app/Infrastructure/` directory tree: `Auth/Adapter/`, `Media/Adapter/`, `Foundation/Exception/`, `Foundation/Http/Middleware/`, `Foundation/Http/Response/`, `Foundation/Provider/`
- [x] Create `tests/Unit/Foundation/Http/Response/`, `tests/Unit/Foundation/Http/Middleware/`, `tests/Unit/Foundation/Exception/` directories (place `.gitkeep` to track in git)

---

### Step 2 — Domain Auth Value Objects
- [x] Create `app/Domain/Auth/ValueObject/AccessToken.php`:
  ```php
  readonly class AccessToken {
      public function __construct(
          public readonly string $token,
          public readonly \DateTimeImmutable $expiresAt,
      ) {}
  }
  ```
- [x] Create `app/Domain/Auth/ValueObject/RefreshToken.php`:
  ```php
  readonly class RefreshToken {
      public function __construct(
          public readonly string $token,
          public readonly \DateTimeImmutable $expiresAt,
      ) {}
  }
  ```
- [x] Create `app/Domain/Auth/ValueObject/TokenPair.php`:
  ```php
  readonly class TokenPair {
      public function __construct(
          public readonly AccessToken $accessToken,
          public readonly RefreshToken $refreshToken,
      ) {}
  }
  ```
- [x] Create `app/Domain/Auth/ValueObject/ClientCredentials.php`:
  ```php
  readonly class ClientCredentials {
      public function __construct(
          public readonly string $clientId,
          public readonly string $clientSecret,
      ) {
          if ($clientId === '' || $clientSecret === '') {
              throw new \InvalidArgumentException('ClientCredentials fields must not be empty.');
          }
      }
  }
  ```

---

### Step 3 — Domain Auth Contract and Exceptions
- [x] Create `app/Domain/Auth/Contract/TokenGeneratorInterface.php` with methods:
  - `issue(string $subject): TokenPair`
  - `validateAccess(string $token): string` (returns subject, throws `InvalidTokenException`)
  - `refresh(string $refreshToken): TokenPair` (throws `InvalidTokenException`)
- [x] Create `app/Domain/Auth/Exception/InvalidCredentialsException.php` extending `\RuntimeException`
- [x] Create `app/Domain/Auth/Exception/InvalidTokenException.php` extending `\RuntimeException`

---

### Step 4 — Domain Media Value Objects
- [x] Create `app/Domain/Media/ValueObject/S3Key.php` as `readonly class` with:
  - Constructor: `public string $value`
  - Static factory: `generate(\DateTimeImmutable $uploadedAt, string $extension): self` — produces `{YYYY}/{MM}/{DD}/{uuid}.{ext}` using `ramsey/uuid`
  - Method: `extension(): string` — returns the part after the last `.`
- [x] Create `app/Domain/Media/ValueObject/MimeType.php` as `readonly class` with:
  - Constructor: `public string $value`
  - Constructor validates against `config('media.allowed_mime_types')` flat list; throws `InvalidMimeTypeException` if not in allowlist
  - Method: `isImage(): bool`
  - Method: `isVideo(): bool`
  - Method: `toExtension(): string` — maps `image/jpeg`→`jpg`, `image/png`→`png`, `image/gif`→`gif`, `image/webp`→`webp`, `video/mp4`→`mp4`, `video/quicktime`→`mov`, `video/x-msvideo`→`avi`
- [x] Create `app/Domain/Media/ValueObject/FileSize.php` as `readonly class` with:
  - Constructor: `public int $bytes`, `public MimeType $mimeType`
  - Constructor validates against `config('media.size_limits')` by category; throws `FileSizeLimitExceededException` if exceeded
- [x] Create `app/Domain/Media/ValueObject/DownloadResult.php` as `readonly class` with:
  - Constructor: `public mixed $stream`, `public string $mimeType`, `public int $contentLength`

---

### Step 5 — Domain Media Entity and Contracts
- [x] Create `app/Domain/Media/Entity/MediaFile.php` as regular `class` (not readonly — holds a mutable stream resource):
  - Constructor: `MimeType $mimeType`, `FileSize $size`, `\DateTimeImmutable $uploadedAt`, `private mixed $stream`
  - Method: `stream(): mixed`
- [x] Create `app/Domain/Media/Contract/UploadStorageInterface.php`:
  - `upload(S3Key $key, mixed $stream, MimeType $mimeType, int $sizeBytes): void`
- [x] Create `app/Domain/Media/Contract/DownloadStorageInterface.php`:
  - `download(S3Key $key): DownloadResult`
- [x] Create `app/Domain/Media/Contract/FileValidatorInterface.php`:
  - `validate(mixed $uploadedFile, \DateTimeImmutable $uploadedAt): MediaFile`

---

### Step 6 — Domain Media Exceptions
- [x] Create `app/Domain/Media/Exception/InvalidMimeTypeException.php` extending `\RuntimeException`
- [x] Create `app/Domain/Media/Exception/FileSizeLimitExceededException.php` extending `\RuntimeException`
- [x] Create `app/Domain/Media/Exception/FileNotFoundException.php` extending `\RuntimeException`
- [x] Create `app/Domain/Media/Exception/StorageException.php` extending `\RuntimeException`

---

### Step 7 — ApiResponse Helper
- [x] Create `app/Infrastructure/Foundation/Http/Response/ApiResponse.php`:
  - Static `success(mixed $data, int $status = 200): JsonResponse`:
    - Returns `{"success": true, "data": $data}` with given HTTP status
  - Static `error(string $code, string $message, array $details = [], int $status = 400): JsonResponse`:
    - Returns `{"success": false, "error": {"code": $code, "message": $message, "details": $details}}` with given HTTP status
  - Both methods use `response()->json()`
  - `success` MUST set `success=true` and include `data`; MUST NOT include `error`
  - `error` MUST set `success=false` and include `error`; MUST NOT include `data` (BR-01)

---

### Step 8 — RequestIdMiddleware
- [x] Create `app/Infrastructure/Foundation/Http/Middleware/RequestIdMiddleware.php`:
  - `handle(Request $request, Closure $next): Response`
  - Logic:
    1. Read `X-Request-ID` header from incoming request
    2. If present and non-empty: use as-is (BR-02 — accept upstream value, Q1=A)
    3. If absent or empty: generate UUID v4 using `Ramsey\Uuid\Uuid::uuid4()->toString()`
    4. Call `Log::withContext(['request_id' => $requestId])` to inject into all subsequent log calls
    5. Call `$next($request)` and capture `$response`
    6. Add `X-Request-ID: $requestId` header to `$response`
    7. Return `$response`

---

### Step 9 — GlobalExceptionHandler
- [x] Create `app/Infrastructure/Foundation/Exception/GlobalExceptionHandler.php` extending `Illuminate\Foundation\Exceptions\Handler`:
  - Override `render(\Illuminate\Http\Request $request, \Throwable $e): \Illuminate\Http\Response|\Illuminate\Http\JsonResponse`
  - Exception-to-HTTP mapping (all 4xx/5xx go through `ApiResponse::error()`):

    | Exception class | Status | Error code |
    |---|---|---|
    | `InvalidCredentialsException` | 401 | `INVALID_CREDENTIALS` |
    | `InvalidTokenException` | 401 | `INVALID_TOKEN` |
    | `AuthenticationException` (Laravel) | 401 | `UNAUTHENTICATED` |
    | `InvalidMimeTypeException` | 422 | `INVALID_MIME_TYPE` |
    | `FileSizeLimitExceededException` | 422 | `FILE_SIZE_EXCEEDED` |
    | `FileNotFoundException` | 404 | `FILE_NOT_FOUND` |
    | `StorageException` | 500 | `STORAGE_ERROR` |
    | `ValidationException` (Laravel) | 422 | `VALIDATION_ERROR` (include `$e->errors()` in details) |
    | `ThrottleRequestsException` (Laravel) | 429 | `TOO_MANY_REQUESTS` |
    | Any other `\Throwable` | 500 | `INTERNAL_ERROR` |

  - Log every caught exception at `error` level: `Log::error('Exception caught', ['exception_class' => get_class($e)])` — MUST NOT log `$e->getMessage()` for unknown exceptions (BR-03, SECURITY-09)
  - For 500s: always return generic message `"An unexpected error occurred."` — NEVER `$e->getMessage()` (SECURITY-09)
  - For `ValidationException`: message is `"Validation failed."`, details includes `$e->errors()`
  - Handler MUST NOT re-throw; if an error occurs inside handler itself, catch it and return hardcoded 500 (BR-03)
  - Override `shouldReport(\Throwable $e): bool` to return `true` for all (for logging) except `ValidationException`

---

### Step 10 — AppServiceProvider (stub bindings)
- [x] Create `app/Infrastructure/Foundation/Provider/AppServiceProvider.php` extending `Illuminate\Support\ServiceProvider`:
  - `register()`: Add DI bindings as commented stubs with `// Unit 2: JwtTokenAdapter` and `// Unit 3: S3StorageAdapter, MimeTypeValidator` markers
  - Bind `UploadStorageInterface::class`, `DownloadStorageInterface::class`, `FileValidatorInterface::class`, `TokenGeneratorInterface::class` — bindings commented out with TODO markers (will be populated in Units 2 and 3 without touching this file again)
  - `boot()`: empty — no boot-time work needed for Foundation

---

### Step 11 — Configuration Files
- [x] Create `config/logging.php`:
  - Default channel: `stack` → single channel pointing to `stderr`
  - `stderr` channel: driver=`monolog`, handler=`Monolog\Handler\StreamHandler`, `path=php://stderr`, `formatter=Monolog\Formatter\JsonFormatter`
  - Remove all default Laravel log channels except `stack` and `stderr`
  - `LOG_CHANNEL` env var drives channel selection (default: `stack`)
  - `LOG_LEVEL` env var drives minimum level (default: `info`)

- [x] Create `config/cors.php`:
  - `paths`: `['api/*', 'v1/*']`
  - `allowed_origins`: Read from `CORS_ALLOWED_ORIGINS` env var (comma-split); empty array default
  - `allowed_methods`: `['GET', 'POST', 'OPTIONS']`
  - `allowed_headers`: `['Content-Type', 'Authorization', 'X-Request-ID']`
  - `exposed_headers`: `['X-Request-ID']`
  - `max_age`: `86400`
  - `supports_credentials`: `false`
  - CORS fail-closed logic (BR-05): if `APP_ENV=production` and `CORS_ALLOWED_ORIGINS` is empty, `allowed_origins` remains `[]` — no cross-origin requests permitted
  - CORS local default: if `APP_ENV=local` and `CORS_ALLOWED_ORIGINS` is empty, set `allowed_origins` to `['http://localhost', 'http://127.0.0.1']`

- [x] Create `config/media.php`:
  ```php
  return [
      'allowed_mime_types' => [
          'image' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
          'video' => ['video/mp4', 'video/quicktime', 'video/x-msvideo'],
      ],
      'size_limits' => [
          'image' => 20 * 1024 * 1024,       // 20 MB
          'video' => 5 * 1024 * 1024 * 1024, // 5 GB
      ],
  ];
  ```

---

### Step 12 — Routes
- [x] Create `routes/api.php`:
  - No `Route::apiResource` or DB-dependent helpers
  - Structure:
    ```
    Route::prefix('v1')->group(function () {
        // Auth routes (no JWT, throttled) — stubs, controllers added in Unit 2
        Route::prefix('auth')->middleware('throttle:5,1')->group(function () {
            Route::post('token', ...);    // stub → returns 501 until Unit 2
            Route::post('refresh', ...);  // stub → returns 501 until Unit 2
        });

        // Media routes (JWT required) — stubs, controllers added in Unit 3
        Route::middleware('auth:api')->group(function () {
            Route::post('media', ...);           // stub → returns 501 until Unit 3
            Route::get('media/{key}', ...)->where('key', '.+'); // stub
        });
    });

    // OpenAPI docs (visibility per DOCS_PUBLIC env var)
    // Registered by Scramble; conditional middleware applied in bootstrap/app.php

    // Health check — outside JWT and v1 prefix
    Route::get('healthz', fn() => response()->json(['status' => 'ok']));
    ```
  - Route stubs return `ApiResponse::error('NOT_IMPLEMENTED', 'Not implemented.', [], 501)` until Units 2/3 fill them in

---

### Step 13 — Bootstrap App Configuration
- [x] Create `bootstrap/app.php` for Laravel 13:
  - Register routing: `api` routes from `routes/api.php`, `health` route at `/healthz`
  - Register `RequestIdMiddleware` as a global API middleware (appended after built-ins)
  - Register `HandleCors` as a global middleware (use Laravel's built-in)
  - Register `GlobalExceptionHandler` as the exception handler via `$app->singleton(Illuminate\Contracts\Debug\ExceptionHandler::class, GlobalExceptionHandler::class)`
  - Set `APP_ENV`, `APP_DEBUG` from env

---

### Step 14 — Docker Artifacts
- [x] Create `Dockerfile`:
  - Base: `php:8.4-fpm-alpine`
  - Install system deps: `git`, `curl`, `zip`, `unzip`
  - Install PHP extensions: `fileinfo`, `mbstring`, `pcntl`, `bcmath`, `opcache`
  - Install Composer from `composer:2` image
  - `WORKDIR /var/www/html`
  - Copy `composer.json`, `composer.lock` first (layer caching)
  - `RUN composer install --no-dev --optimize-autoloader --no-interaction`
  - Copy remaining application files
  - `RUN chown -R www-data:www-data storage bootstrap/cache`
  - `USER www-data`
  - EXPOSE 9000
  - CMD: `php-fpm`
  - No `latest` tag; explicit `php:8.4-fpm-alpine` (SECURITY-10)

- [x] Create `docker-compose.yml`:
  - Services: `app` (PHP-FPM), `nginx` (1.27-alpine), `localstack` (3)
  - Network: `media-api-net` (bridge)
  - `app`: build from Dockerfile, volumes: `./:/var/www/html`, `./docker/php/php.ini:/usr/local/etc/php/conf.d/custom.ini:ro`, `./docker/php/www.conf:/usr/local/etc/php-fpm.d/www.conf:ro`; env_file: `.env`; depends_on: `localstack`
  - `nginx`: image `nginx:1.27-alpine`, ports `8080:80`, volumes: `./:/var/www/html:ro`, `./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro`; depends_on: `app`
  - `localstack`: image `localstack/localstack:3`, ports `4566:4566`, env `SERVICES=s3`, `DEFAULT_REGION=us-east-1`, `LOCALSTACK_HOST=localstack`; volumes: `./docker/localstack/init.sh:/etc/localstack/init/ready.d/init.sh`

- [x] Create `docker/php/php.ini`:
  ```ini
  upload_max_filesize = 5120M
  post_max_size = 5120M
  max_execution_time = 600
  max_input_time = 600
  memory_limit = 256M
  expose_php = Off
  opcache.enable = 1
  opcache.validate_timestamps = 0
  ```

- [x] Create `docker/php/www.conf`:
  ```ini
  [www]
  pm = dynamic
  pm.max_children = 20
  pm.start_servers = 5
  pm.min_spare_servers = 3
  pm.max_spare_servers = 10
  pm.max_requests = 500
  request_terminate_timeout = 660
  ```

- [x] Create `docker/nginx/default.conf`:
  - `listen 80`
  - `root /var/www/html/public`
  - `server_tokens off` (SECURITY-09)
  - `client_max_body_size 5120M`
  - `client_body_timeout 300s`
  - `location /`: `try_files $uri $uri/ /index.php?$query_string`
  - `location ~ \.php$`: `fastcgi_pass app:9000`, `fastcgi_read_timeout 660s`, `fastcgi_send_timeout 660s`, include `fastcgi_params`, `SCRIPT_FILENAME $realpath_root$fastcgi_script_name`
  - Set security headers: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY` (nginx level)

- [x] Create `docker/localstack/init.sh`:
  ```bash
  #!/bin/bash
  set -e
  awslocal s3 mb s3://${AWS_S3_BUCKET:-media-api-bucket} --region us-east-1
  echo "LocalStack S3 bucket '${AWS_S3_BUCKET:-media-api-bucket}' created."
  ```
  - `chmod +x` (executable bit) noted in file comment

---

### Step 15 — Environment Configuration
- [x] Create `.env.example` with all 18 documented env vars:
  ```
  APP_ENV=local
  APP_KEY=base64:<generate-with-php-artisan-key-generate>
  APP_DEBUG=false
  APP_URL=http://localhost:8080

  CORS_ALLOWED_ORIGINS=http://localhost:8080
  DOCS_PUBLIC=true

  LOG_CHANNEL=stack
  LOG_LEVEL=info

  JWT_SECRET=<random-64-char-string>
  JWT_TTL=15
  JWT_REFRESH_TTL=10080

  APP_CLIENT_ID=local-client
  APP_CLIENT_SECRET=<bcrypt-hash-of-local-secret>

  AWS_ACCESS_KEY_ID=test
  AWS_SECRET_ACCESS_KEY=test
  AWS_DEFAULT_REGION=us-east-1
  AWS_S3_BUCKET=media-api-bucket
  AWS_ENDPOINT=http://localstack:4566
  ```
- [x] Create `.gitignore` ensuring `.env` is ignored (`.env.example` is committed)

---

### Step 16 — Scramble OpenAPI Integration
- [x] Create `config/scramble.php` (published Scramble config):
  - `api_path`: `'v1'` (scan routes under `/v1/`)
  - `api_domain`: `null`
  - `export_path`: `'docs/api.json'` (serves at `GET /docs/api.json`)
  - `info`: `['version' => '1.0.0', 'description' => 'Media API']`
  - Middleware: conditional on `DOCS_PUBLIC` env var:
    - `DOCS_PUBLIC=true` → no auth middleware on docs endpoint
    - `DOCS_PUBLIC=false` → apply `auth:api` middleware (same JWT guard)
  - Register Scramble service provider in `bootstrap/providers.php`

---

### Step 17 — Unit Tests: ApiResponse (including PBT)
- [x] Create `tests/Unit/Foundation/Http/Response/ApiResponseTest.php`:
  - `test_success_response_has_correct_structure`: `success=true`, `data` key present, no `error` key
  - `test_error_response_has_correct_structure`: `success=false`, `error` key present, no `data` key
  - `test_success_returns_correct_http_status`: default 200; custom 201
  - `test_error_returns_correct_http_status`: default 400; custom 404, 422, 500
  - `test_error_code_is_screaming_snake_case`: assert code in response matches input
  - `test_error_details_defaults_to_empty_object`: when `$details=[]`, response `error.details` is `{}`
  - `test_error_with_details_includes_details`: when details provided, included in response

- [x] Create `tests/Unit/Foundation/Http/Response/ApiResponsePropertyTest.php` (PBT-02, PBT-03, PBT-07, PBT-08, PBT-09 using `giorgiosironi/eris`):
  - Use `Eris\TestTrait` on the test class
  - **Property 1** — Success invariant (PBT-02, PBT-03): `forAll(Generator::choose(200, 299))` → `ApiResponse::success([], $status)` always has `success=true`, always has `data`, never has `error`
  - **Property 2** — Error invariant (PBT-02, PBT-03): `forAll(Generator::choose(400, 599), Generator::string())` → `ApiResponse::error($code, $message, [], $status)` always has `success=false`, always has `error`, never has `data`
  - **Property 3** — Error code preservation (PBT-07 edge case: empty string, special chars): `forAll(Generator::printableString())` → error code in response matches input code exactly
  - **Property 4** — HTTP status preservation (PBT-08 generator design): `forAll(Generator::elements([400, 401, 403, 404, 422, 429, 500, 501, 503]))` → response status code matches input
  - Test class extends `PHPUnit\Framework\TestCase`; `use Eris\TestTrait`

---

### Step 18 — Unit Tests: RequestIdMiddleware
- [x] Create `tests/Unit/Foundation/Http/Middleware/RequestIdMiddlewareTest.php`:
  - `test_generates_uuid_when_header_absent`: no `X-Request-ID` in request → response has valid UUID v4 format in `X-Request-ID` header
  - `test_uses_upstream_header_when_present`: `X-Request-ID: my-id` in request → response `X-Request-ID` is `my-id` (not regenerated)
  - `test_request_id_injected_into_log_context`: verify `Log::withContext()` called with `request_id` key (use `Log::spy()` or Mockery)
  - `test_generated_id_is_valid_uuid_v4_format`: regex `^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$`
  - Use `Illuminate\Http\Request`, `Illuminate\Http\Response`, mock `$next` closure

---

### Step 19 — Unit Tests: GlobalExceptionHandler
- [x] Create `tests/Unit/Foundation/Exception/GlobalExceptionHandlerTest.php`:
  - Test each known exception maps to correct HTTP status and error code:
    - `InvalidCredentialsException` → 401 / `INVALID_CREDENTIALS`
    - `InvalidTokenException` → 401 / `INVALID_TOKEN`
    - `InvalidMimeTypeException` → 422 / `INVALID_MIME_TYPE`
    - `FileSizeLimitExceededException` → 422 / `FILE_SIZE_EXCEEDED`
    - `FileNotFoundException` → 404 / `FILE_NOT_FOUND`
    - `StorageException` → 500 / `STORAGE_ERROR`
  - `test_unknown_exception_returns_500_internal_error`
  - `test_500_response_never_leaks_exception_message`: response body must not contain the original exception message
  - `test_validation_exception_returns_422_with_field_details`
  - `test_throttle_exception_returns_429`
  - `test_response_always_matches_error_envelope_format`: `success=false`, `error.code`, `error.message`, `error.details`
  - Each test mocks `Log::shouldReceive('error')` to verify exception_class is logged

---

### Step 20 — Code Summary Document
- [x] Create `aidlc-docs/construction/foundation/code/code-summary.md`:
  - List all created files with brief description of each
  - Note which requirements each group of files satisfies
  - Note PBT test coverage (properties tested, eris generators used)
  - Note any deferred items (Unit 2 and 3 bindings in AppServiceProvider)

---

## Dependencies for Units 2 and 3

After Unit 1 completes, the following contracts are available for implementation:

| Interface | Package | Implemented in |
|---|---|---|
| `App\Domain\Auth\Contract\TokenGeneratorInterface` | Auth domain | Unit 2 |
| `App\Domain\Media\Contract\UploadStorageInterface` | Media domain | Unit 3 |
| `App\Domain\Media\Contract\DownloadStorageInterface` | Media domain | Unit 3 |
| `App\Domain\Media\Contract\FileValidatorInterface` | Media domain | Unit 3 |

Units 2 and 3 will **add bindings** to `AppServiceProvider::register()` — the method is intentionally left with stubs.
