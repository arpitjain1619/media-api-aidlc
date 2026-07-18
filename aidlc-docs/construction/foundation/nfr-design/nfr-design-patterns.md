# NFR Design Patterns — Unit 1: Foundation

## Pattern 1 — Structured JSON Logging (SECURITY-03)

**Driver**: Every log entry must contain `timestamp`, `request_id`, `level`, and `message`. No HTTP context fields auto-injected (Q1=A — minimal).

**Design**:
- Laravel log channel: `stack` routing to a single `stderr` handler
- Monolog formatter: `JsonFormatter` — emits one JSON object per line to stdout/stderr
- `RequestIdMiddleware` calls `Log::withContext(['request_id' => $id])` at the start of every request; Monolog automatically merges this context into every subsequent log call for that request
- Log level controlled by `LOG_LEVEL` env var (default `info`)

**Log entry shape** (minimal, Q1=A):
```json
{
  "message": "File upload failed: S3 connection refused",
  "context": { "request_id": "f47ac10b-...", "exception_class": "StorageException" },
  "level": 400,
  "level_name": "ERROR",
  "channel": "stack",
  "datetime": "2026-06-10T12:00:00.000000+00:00",
  "extra": {}
}
```

**Security constraint**: `context` values MUST be pre-screened by the calling code before logging. The `GlobalExceptionHandler` MUST log only `exception_class` (the class name), never the full exception message if it could contain user-supplied data (e.g., file paths from untrusted input).

---

## Pattern 2 — Fail-Closed Exception Handler (SECURITY-15)

**Driver**: No unhandled exception must reach the PHP runtime default handler. Every error path returns a safe, structured response.

**Design**:
```
[Any Throwable thrown anywhere in the request lifecycle]
        |
        v
GlobalExceptionHandler::render()
        |
        +-- Is it a known domain exception? --> map to status + code --> ApiResponse::error()
        |
        +-- Is it a Laravel ValidationException? --> 422 VALIDATION_ERROR + field details
        |
        +-- Is it a Laravel AuthenticationException? --> 401 UNAUTHENTICATED
        |
        +-- Is it a Laravel ThrottleRequestsException? --> 429 TOO_MANY_REQUESTS
        |
        +-- Anything else (Throwable) --> 500 INTERNAL_ERROR, generic message
        |
        v
Always returns JsonResponse — never re-throws, never leaks stack trace
```

**Production message rule**: 500-level responses always return `"An unexpected error occurred."` — never the exception `getMessage()`. 422 responses from `ValidationException` may include field-level details (safe: describes the request schema, not server internals).

---

## Pattern 3 — CORS Allowlist (SECURITY-08)

**Driver**: `Access-Control-Allow-Origin: *` must never be used on authenticated endpoints.

**Design**: Use Laravel's built-in `cors` config (`config/cors.php`) driven by the `CORS_ALLOWED_ORIGINS` env var.

```
config/cors.php:
  allowed_origins: explode(',', env('CORS_ALLOWED_ORIGINS', ''))
  allowed_methods: ['GET', 'POST', 'OPTIONS']
  allowed_headers: ['Content-Type', 'Authorization', 'X-Request-ID']
  exposed_headers: ['X-Request-ID']
  max_age: 86400
  supports_credentials: false
```

**Fail-closed rule** (BR-05): If `CORS_ALLOWED_ORIGINS` is empty in `APP_ENV=production`, no origins are allowed. Cross-origin requests receive `403`.

**Local default**: If `CORS_ALLOWED_ORIGINS` is not set and `APP_ENV=local`, default to `http://localhost,http://127.0.0.1`.

---

## Pattern 4 — Security Hardening (SECURITY-09)

**Driver**: Production responses must never expose internal state.

| Hardening point | Implementation |
|---|---|
| `APP_DEBUG=false` in production | Enforced in `.env.production` template and ECS task definition |
| Stack traces suppressed | `GlobalExceptionHandler` uses hardcoded generic messages for 500s |
| X-Powered-By header removed | `expose_php = Off` in `php.ini`; Nginx `server_tokens off` |
| API-only: no HTML | No Blade views; all responses are `application/json` |
| S3 bucket public access | Blocked via S3 bucket policy (documented in Infrastructure Design) |
| `APP_KEY` not logged | `GlobalExceptionHandler` and all log calls explicitly exclude env config values |

---

## Pattern 5 — Health Check Endpoint

**Driver**: ECS ALB target group requires a health check endpoint to determine task readiness.

**Design**: A simple public `GET /healthz` route registered outside the `/v1` prefix and outside `JwtAuthMiddleware`.

```
Response (200 OK):
{
  "status": "ok"
}
```

No database or S3 ping — Foundation has no external dependencies to check. Future units may extend this if needed. The endpoint is excluded from Scramble OpenAPI output (not part of the versioned API contract).

---

## Pattern 6 — Dependency Pinning (SECURITY-10)

**Driver**: All dependencies must use exact versions or lock files; no `latest` tags in production images.

| Artefact | Rule |
|---|---|
| `composer.json` | Use `^` constraints (compatible release); `composer.lock` committed |
| `composer install` in Docker | Always `--no-dev --optimize-autoloader` in production image |
| Docker base images | Use explicit patch version tags (e.g., `php:8.4.8-fpm-alpine3.21`) |
| LocalStack (dev only) | Minor version pin (`localstack/localstack:3`) acceptable for dev |
| CI vulnerability scan | `composer audit` as a CI step before build |
