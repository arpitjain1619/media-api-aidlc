# Logical Components — Unit 1: Foundation

## Monolog Pipeline

```
Laravel Log::info() / Log::error() / etc.
        |
        v
[Stack Channel]  (config/logging.php)
        |
        v
[Stderr Handler]  (writes to stderr → captured by ECS awslogs driver → CloudWatch)
        |
        v
[JsonFormatter]  (Monolog\Formatter\JsonFormatter)
        |
        v
[ContextProcessor]  (merges Log::withContext() values — incl. request_id — into every entry)
        |
        v
One-line JSON per log call → stdout/stderr
```

**Config location**: `config/logging.php` — `stderr` channel with `JsonFormatter`.

---

## Global Middleware Stack Order

Middleware executes in the order registered in `app/Http/Kernel.php` (or `bootstrap/app.php` in Laravel 11+). Order matters — `RequestIdMiddleware` must fire before any logging occurs.

```
HTTP Request
    |
    v
1. TrustProxies            (Laravel built-in — trust ECS/ALB proxy headers)
2. HandleCors              (Laravel built-in — uses config/cors.php)
3. RequestIdMiddleware      (Foundation — injects X-Request-ID into log context)
4. [Route matching]
    |
    +-- Public routes (no auth):
    |     POST /v1/auth/token    + ThrottleRequests (5/min)
    |     POST /v1/auth/refresh  + ThrottleRequests (5/min)
    |     GET  /healthz
    |     GET  /docs/api.json    (when DOCS_PUBLIC=true)
    |
    +-- Protected routes (auth required):
    |     JwtAuthMiddleware
    |     POST /v1/media
    |     GET  /v1/media/{key}
    |     GET  /docs/api.json    (when DOCS_PUBLIC=false)
    |
    v
Controller → Use Case → Response
    |
    v
5. X-Request-ID added to response headers (by RequestIdMiddleware on the way out)
    |
    v
HTTP Response
```

---

## DI Container Bindings (AppServiceProvider)

All interface-to-implementation bindings live in `App\Infrastructure\Foundation\Provider\AppServiceProvider`.

```php
// Auth bindings (populated in Unit 2)
$this->app->bind(TokenGeneratorInterface::class, JwtTokenAdapter::class);

// Media bindings (populated in Unit 3)
$this->app->singleton(S3StorageAdapter::class, fn() => new S3StorageAdapter(
    client: new S3Client([...config from env...]),
    bucket: config('filesystems.disks.s3.bucket'),
));
$this->app->bind(UploadStorageInterface::class, S3StorageAdapter::class);
$this->app->bind(DownloadStorageInterface::class, S3StorageAdapter::class);
$this->app->bind(FileValidatorInterface::class, MimeTypeValidator::class);
```

**Unit 1 adds**: service provider registration, singleton pattern for `S3StorageAdapter` (one SDK client per request lifecycle).
**Units 2–3 add**: their own bindings inside the same provider.

---

## Response Header Chain

Every JSON response carries the following headers:

| Header | Value | Source |
|---|---|---|
| `Content-Type` | `application/json` | Laravel `JsonResponse` |
| `X-Request-ID` | UUID v4 or forwarded upstream value | `RequestIdMiddleware` |
| `Access-Control-Allow-Origin` | Configured origin (never `*` on auth'd routes) | `HandleCors` middleware |
| `Access-Control-Expose-Headers` | `X-Request-ID` | `config/cors.php` |

Headers explicitly **not** set (API-only, SECURITY-04 N/A):
- `Content-Security-Policy` — no HTML served
- `X-Frame-Options` — no HTML served
- `Strict-Transport-Security` — managed at ALB / CloudFront layer, not in app

---

## S3 Client Configuration Logic

The `S3StorageAdapter` uses an environment-aware factory pattern:

```
APP_ENV=local?
  YES → S3Client({ endpoint: AWS_ENDPOINT (localstack:4566), use_path_style_endpoint: true,
                   credentials: { key: 'test', secret: 'test' }, region: AWS_DEFAULT_REGION })
  NO  → S3Client({ region: AWS_DEFAULT_REGION })
         [uses ECS task IAM role credentials automatically via SDK credential chain]
```

`use_path_style_endpoint: true` is required for LocalStack compatibility.
IAM role credentials are resolved by the AWS SDK default credential provider chain in production (no static keys in code — SECURITY-12).

---

## Media Configuration (`config/media.php`)

```php
return [
    'allowed_mime_types' => [
        'image' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'video' => ['video/mp4', 'video/quicktime', 'video/x-msvideo'],
    ],
    'size_limits' => [
        'image' => 20 * 1024 * 1024,        // 20 MB in bytes
        'video' => 5 * 1024 * 1024 * 1024,  // 5 GB in bytes
    ],
];
```

All MIME validation and size-limit logic in Unit 3 reads from this config — no hardcoded values in domain or application code.
