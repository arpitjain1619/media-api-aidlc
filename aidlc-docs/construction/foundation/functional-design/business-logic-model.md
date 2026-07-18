# Business Logic Model — Unit 1: Foundation

## 1. API Response Envelope

All HTTP responses from the API follow a single JSON shape.

### Success envelope
```
{
  "success": true,
  "data": <mixed>
}
```

### Error envelope
```
{
  "success": false,
  "error": {
    "code": <SCREAMING_SNAKE_CASE string>,
    "message": <human-readable string — never internal details>,
    "details": <optional object, e.g. field-level validation errors>
  }
}
```

**`ApiResponse` logic model:**
- `success(data, status)` → wraps `data` in success envelope, returns JSON response with given HTTP status
- `error(code, message, details, status)` → wraps error fields in error envelope, returns JSON response with given HTTP status
- Never throws; always returns a well-formed response

---

## 2. Request ID Lifecycle

**Strategy**: Accept and forward upstream `X-Request-ID` (Q1=A).

```
Incoming request
  |
  v
[RequestIdMiddleware]
  1. Read X-Request-ID header from request
     - If present and non-empty: use as-is
     - If absent or empty: generate UUID v4
  2. Store resolved ID in request attributes (accessible to controllers/logs)
  3. Inject into Laravel Log context: Log::withContext(['request_id' => $id])
  4. Set X-Request-ID on outgoing response
  |
  v
All log entries for this request include 'request_id' field
```

**Invariant**: Every request handled by the API has exactly one `request_id` in scope for its entire lifecycle. The ID never changes mid-request.

---

## 3. Global Exception Handler

The handler intercepts all unhandled `Throwable`s and maps them to structured JSON error responses.

### Exception-to-HTTP mapping table

| Exception Class | HTTP Status | Error Code |
|---|---|---|
| `InvalidCredentialsException` | 401 | `INVALID_CREDENTIALS` |
| `InvalidTokenException` | 401 | `INVALID_TOKEN` |
| `InvalidMimeTypeException` | 422 | `INVALID_MIME_TYPE` |
| `FileSizeLimitExceededException` | 422 | `FILE_SIZE_EXCEEDED` |
| `FileNotFoundException` | 404 | `FILE_NOT_FOUND` |
| `StorageException` | 500 | `STORAGE_ERROR` |
| Laravel `ValidationException` | 422 | `VALIDATION_ERROR` |
| Laravel `AuthenticationException` | 401 | `UNAUTHENTICATED` |
| Laravel `ThrottleRequestsException` | 429 | `TOO_MANY_REQUESTS` |
| Unhandled `Throwable` | 500 | `INTERNAL_ERROR` |

**Logic model:**
1. Intercept `Throwable`
2. Log the exception with `request_id`, level=`error`, message, and exception class — **never** log stack trace to response
3. Look up exception class in mapping table
4. If found → return `ApiResponse::error(code, safeMessage, [], status)`
5. If not found → return `ApiResponse::error('INTERNAL_ERROR', 'An unexpected error occurred.', [], 500)`
6. **Fail-closed**: on any error in the handler itself, return a hardcoded 500 response

**Safe messages**: production error messages are generic strings. For `ValidationException`, the `details` field contains field-level errors from Laravel's validator (these are safe — they describe the request schema, not internal state).

---

## 4. Structured Log Entry Model

Every log entry emitted during a request must contain:

| Field | Source | Example |
|---|---|---|
| `timestamp` | Automatic (Monolog) | `"2026-06-10T12:00:00.000Z"` |
| `level` | Log call | `"error"` |
| `message` | Log call | `"File upload failed"` |
| `request_id` | `RequestIdMiddleware` context | `"f47ac10b-..."` |
| `channel` | Laravel log channel | `"stack"` |

Optional context fields (added by the calling code, never auto-populated):
- `exception_class` — class name of caught exception (never message with sensitive data)
- `s3_key` — S3 object key (safe to log)
- `mime_type` — detected MIME type

**Never logged**: passwords, `client_secret`, JWT tokens, full S3 URLs with signed query params, PII.

---

## 5. PBT Property Identification (PBT-01 — advisory in partial mode)

| Component | Property Category | Description |
|---|---|---|
| `ApiResponse::success()` | Invariant | Output always has `"success": true`; `data` field always present |
| `ApiResponse::error()` | Invariant | Output always has `"success": false`; `error.code` is always non-empty |
| `RequestIdMiddleware` | Invariant | Output request always has exactly one `X-Request-ID` header; value is non-empty |
| `GlobalExceptionHandler` | Invariant | Any input exception always produces a well-formed error envelope (never throws) |

*No round-trip, idempotence, or oracle properties identified for Foundation components.*
