# Business Rules — Unit 1: Foundation

## BR-01 — Response Envelope Format
- Every HTTP response from the API MUST use the standard envelope
- `success` field MUST be a boolean — never a string
- `data` field MUST be present on all 2xx responses
- `error` field MUST be present on all 4xx/5xx responses; `data` field MUST NOT be present
- `error.code` MUST be a non-empty SCREAMING_SNAKE_CASE string
- `error.message` MUST be a human-readable string safe for external consumption — MUST NOT contain stack traces, file paths, framework versions, or database details
- `error.details` is optional; when present it MUST be a JSON object

## BR-02 — Request ID Rules
- Every request MUST be assigned exactly one request ID for its entire lifecycle
- If the incoming `X-Request-ID` header is present and non-empty: use it as-is
- If absent or empty: generate a new UUID v4 (RFC 4122 compliant, lowercase, hyphens)
- The request ID MUST be added to every log entry emitted during the request via `Log::withContext()`
- The request ID MUST be forwarded in the `X-Request-ID` response header
- The request ID MUST NOT be altered after it is assigned (immutable for the request lifecycle)

## BR-03 — Exception Handler Rules
- The `GlobalExceptionHandler` MUST catch all `Throwable` — no exception must escape unhandled
- Every caught exception MUST be logged at `error` level before responding
- Log entries for caught exceptions MUST include: `request_id`, `exception_class`, `message` — MUST NOT include stack trace in the log value written to stdout (the framework may write a trace to a separate error log channel if configured, but it MUST NOT appear in the JSON stdout channel)
- The handler MUST return an `ApiResponse::error()` response for every exception — it MUST NOT re-throw
- If the exception is in the known mapping table → use the mapped status code and error code
- If the exception is unknown → use `500` / `INTERNAL_ERROR` with a generic message
- The handler itself MUST NOT throw — if an error occurs inside the handler, return a hardcoded 500 response

## BR-04 — Error Code Taxonomy
Error codes are SCREAMING_SNAKE_CASE constants. Codes owned by Foundation:

| Code | Meaning |
|---|---|
| `INTERNAL_ERROR` | Unhandled server-side failure |
| `UNAUTHENTICATED` | Missing or invalid authentication |
| `INVALID_TOKEN` | JWT token invalid or expired |
| `INVALID_CREDENTIALS` | client_id or client_secret incorrect |
| `TOO_MANY_REQUESTS` | Rate limit exceeded |
| `VALIDATION_ERROR` | Request failed schema/field validation |
| `INVALID_MIME_TYPE` | File MIME type not in allowlist |
| `FILE_SIZE_EXCEEDED` | File exceeds per-category size limit |
| `FILE_NOT_FOUND` | Requested S3 object does not exist |
| `STORAGE_ERROR` | S3 operation failed |

## BR-05 — CORS Policy Rules
- Allowed origins MUST be read from `CORS_ALLOWED_ORIGINS` environment variable (comma-separated)
- `Access-Control-Allow-Origin: *` MUST NOT be used on authenticated endpoints (SECURITY-08)
- In `APP_ENV=local`, allowed origins default to `http://localhost` and `http://127.0.0.1` if env var is not set
- In `APP_ENV=production`, if `CORS_ALLOWED_ORIGINS` is not set the API MUST reject cross-origin requests entirely (fail-closed)
- Allowed methods: `GET, POST, OPTIONS`
- Allowed headers: `Content-Type, Authorization, X-Request-ID`

## BR-06 — API Documentation Rules
- The Scramble OpenAPI spec MUST be served at `GET /docs/api.json`
- The endpoint visibility is controlled by `DOCS_PUBLIC` environment variable (`true`/`false`)
- When `DOCS_PUBLIC=false`: the endpoint requires a valid JWT (same `JwtAuthMiddleware` as other protected routes)
- When `DOCS_PUBLIC=true`: the endpoint is public (suitable for development environments)
- Default: `DOCS_PUBLIC=false`

## BR-07 — Environment-Aware Behaviour
- `APP_ENV=local`: connects to LocalStack S3 (endpoint from `AWS_ENDPOINT` env var); uses LocalStack credentials
- `APP_ENV=production`: connects to real AWS S3; uses IAM role credentials (no static keys)
- `APP_DEBUG=false` MUST be enforced in production — stack traces MUST NOT appear in HTTP responses
- `APP_DEBUG=true` is only permitted in local/testing environments
