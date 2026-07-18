# Requirements Document

## Intent Analysis

| Field | Value |
|---|---|
| **User Request** | Production-ready REST API using PHP 8.4 and Laravel 13, clean architecture, SOLID design, AWS S3 storage, JWT auth, file validation |
| **Request Type** | New Project (Greenfield) |
| **Scope Estimate** | System-wide — API with multiple cross-cutting concerns |
| **Complexity Estimate** | Moderate-to-Complex — authentication, file handling, S3 integration, clean architecture layering, security baseline |

---

## Functional Requirements

### FR-01 — Authentication: Self-issued JWT via Token Endpoint

- The API MUST expose a `POST /v1/auth/token` endpoint that accepts a `client_id` and `client_secret` from the request body
- Credentials (`client_id` and `client_secret`) are loaded exclusively from environment variables — no database lookup
- On success, the endpoint returns a **token pair**: a short-lived access token (`JWT_TTL` env var, e.g. 15 min) and a longer-lived refresh token (`JWT_REFRESH_TTL` env var, e.g. 7 days)
- The API MUST also expose `POST /v1/auth/refresh` accepting a `refresh_token` field; returns a new token pair on success
- All endpoints except `POST /v1/auth/token` are protected and require a valid JWT in the `Authorization: Bearer <token>` header
- The API validates JWT signature, expiry, issuer, and audience on every protected request
- **Brute-force protection**: The token endpoint MUST apply application-level throttle middleware (Laravel `ThrottleRequests`) to satisfy SECURITY-12, even though general rate limiting is delegated to the API Gateway/load-balancer layer

### FR-02 — File Upload

- The API MUST expose a `POST /v1/media` endpoint (protected) for uploading files
- Accepted file categories and their constraints:

| Category | Allowed MIME Types | Max Size |
|---|---|---|
| Image | `image/jpeg`, `image/png`, `image/gif`, `image/webp` | 20 MB |
| Video | `video/mp4`, `video/quicktime`, `video/x-msvideo` | 5 GB |

- Validation MUST be performed before any S3 interaction:
  1. MIME type check using actual file content (not only extension)
  2. File size check against per-category limits
- On validation failure, the API returns a `422 Unprocessable Entity` with the standard error envelope
- On success, the API stores the file in S3 and returns the S3 object key only

### FR-03 — File Download

- The API MUST expose a `GET /v1/media/{key}` endpoint (protected) for retrieving files
- `{key}` is the S3 object key returned from the upload endpoint
- The endpoint MUST verify the JWT before serving the file
- The response streams the file content directly from S3 with the correct `Content-Type` header
- If the key does not exist in S3, the API returns `404 Not Found` with the standard error envelope

### FR-04 — S3 Object Organisation

- S3 keys follow the pattern: `{YYYY}/{MM}/{DD}/{uuid}.{ext}`
  - `{YYYY}/{MM}/{DD}` is the UTC date of upload
  - `{uuid}` is a Version 4 UUID generated at upload time
  - `{ext}` is the canonical extension for the file's MIME type
- Example: `2026/06/10/f47ac10b-58cc-4372-a567-0e02b2c3d479.jpg`
- The bucket name is read from an environment variable (`AWS_S3_BUCKET`)
- The AWS region, access key, and secret key are read from environment variables

### FR-05 — Error Response Envelope

All error responses MUST use the following JSON envelope:

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Human-readable description",
    "details": {}
  }
}
```

- `code` is a machine-readable constant in SCREAMING_SNAKE_CASE
- `message` is a human-readable string — MUST NOT expose stack traces, internal paths, or framework details (SECURITY-09)
- `details` is an optional object for field-level validation errors (e.g., `{"file": ["The file exceeds the 20 MB limit"]}`)
- Success responses use the envelope `{"success": true, "data": {...}}`

### FR-06 — OpenAPI 3.x Documentation via Scramble

- The API MUST generate an OpenAPI 3.x specification using the `dedoc/scramble` package
- The spec is served at `GET /docs/api.json` (protected or public — configurable via env var)
- Scramble annotations MUST be added to all controllers and request classes
- The spec covers all endpoints, request/response schemas, and authentication requirements

### FR-07 — LocalStack Support for Local Development

- Local development MUST use Docker Compose
- LocalStack MUST be included as a Docker Compose service to emulate AWS S3 locally
- The application container connects to LocalStack instead of real AWS when `APP_ENV=local`
- A `docker-compose.yml` is generated with: `app` (PHP/Laravel), `nginx`, and `localstack` services
- A bootstrap script creates the required S3 bucket in LocalStack on startup

---

## Non-Functional Requirements

### NFR-01 — Technology Stack

| Component | Choice |
|---|---|
| Language | PHP 8.4 |
| Framework | Laravel 13 |
| JWT library | `tymon/jwt-auth` (Laravel-native JWT) |
| AWS SDK | `aws/aws-sdk-php` v3 |
| OpenAPI docs | `dedoc/scramble` |
| PBT framework | `giorgiosironi/eris` (PHP property-based testing) |
| Container | Docker + Docker Compose |
| Local AWS emulation | LocalStack (via Docker Compose) |
| Production deployment | AWS ECS / Fargate |
| Web server (local) | Nginx + PHP-FPM |

### NFR-02 — API Versioning

- All API routes MUST be prefixed with `/v1/` (e.g., `/v1/auth/token`, `/v1/media`)
- The version prefix is part of the URL path — header-based versioning is NOT used
- Laravel route groups are used to scope all routes under the `/v1` prefix
- When a breaking change is required in future, a `/v2/` prefix is introduced alongside `/v1/` — old versions are deprecated, not removed immediately
- The Scramble-generated OpenAPI spec MUST reflect the versioned paths

### NFR-03 — Clean Architecture

The codebase MUST be organised into three layers:

```
Domain Layer          — pure business entities, value objects, interfaces (no framework deps)
Application Layer     — use cases / services that orchestrate domain logic
Infrastructure Layer  — Laravel controllers, S3 adapter, JWT adapter, request/response DTOs
```

- No framework imports in the Domain layer
- The Application layer depends only on Domain interfaces
- The Infrastructure layer depends on Application interfaces and implements them

### NFR-04 — SOLID Design

- **SRP**: Each class has one reason to change (upload use case, validation service, S3 adapter are separate)
- **OCP**: Storage behaviour is behind a `StorageRepositoryInterface` — swappable without changing use cases
- **LSP**: All implementations honour their interface contracts
- **ISP**: Interfaces are narrowly defined (e.g., `UploadStorageInterface` is separate from `DownloadStorageInterface`)
- **DIP**: Use cases depend on abstractions, not concrete AWS SDK classes

### NFR-05 — No Database, No Cache

- Zero database dependencies (no Eloquent models, no DB connections)
- Zero cache dependencies (no Redis, no Memcached, no file cache)
- State is managed entirely via S3 and JWT claims

### NFR-06 — Security

Security Baseline is **fully enabled** (all rules blocking). Key constraints:

| Rule | Application to this project |
|---|---|
| SECURITY-01 | S3 bucket MUST have SSE-S3 or SSE-KMS encryption enabled; HTTPS enforced |
| SECURITY-02 | N/A — no load balancer or API Gateway generated in app code (infra concern) |
| SECURITY-03 | Structured logging via Laravel's Log facade, routed to stdout for container collection; no secrets in logs |
| SECURITY-04 | N/A — API-only, no HTML endpoints |
| SECURITY-05 | All request inputs validated via Laravel Form Requests; file MIME validated by content inspection |
| SECURITY-06 | IAM role/policy for ECS task MUST use least privilege (S3 GetObject + PutObject on specific bucket only) |
| SECURITY-07 | N/A — network config is infrastructure concern; documented in build instructions |
| SECURITY-08 | All routes (except `POST /v1/auth/token`) protected by JWT middleware; CORS restricted to configured origins |
| SECURITY-09 | Debug mode OFF in production; error responses never expose stack traces; S3 bucket blocks public access |
| SECURITY-10 | `composer.lock` committed; no unused packages; pinned Docker base images (no `latest`) |
| SECURITY-11 | General rate limiting at API Gateway; token endpoint throttled at app level (SECURITY-12 overlap) |
| SECURITY-12 | Token endpoint uses `ThrottleRequests` middleware (5 attempts / minute); `client_secret` hashed with bcrypt for comparison |
| SECURITY-13 | No untrusted deserialization; CI pipeline access controlled |
| SECURITY-14 | Log retention ≥ 90 days; alerts on repeated auth failures |
| SECURITY-15 | Global exception handler returns generic error envelope; all S3 calls have try/catch |

### NFR-07 — Property-Based Testing (Partial)

PBT enforcement mode: **Partial** — rules PBT-02, PBT-03, PBT-07, PBT-08, PBT-09 are enforced as blocking.

Applicable areas in this project:
- **Round-trip (PBT-02)**: S3 key generation (`generate → parse → regenerate`); JWT encode/decode round-trip
- **Invariant (PBT-03)**: MIME type validation always rejects disallowed types; file size limits always enforced
- **Framework (PBT-09)**: `giorgiosironi/eris` selected for PHP

Rules PBT-01, PBT-04, PBT-05, PBT-06, PBT-10 are advisory (non-blocking) in partial mode.

### NFR-08 — API Response Consistency

- All responses use JSON (`Content-Type: application/json`)
- HTTP status codes follow REST conventions:
  - `200 OK` — successful GET
  - `201 Created` — successful POST (upload)
  - `401 Unauthorized` — missing or invalid JWT
  - `422 Unprocessable Entity` — validation failure
  - `404 Not Found` — resource not found
  - `500 Internal Server Error` — unexpected server error (generic message only)

### NFR-09 — Observability

- Structured log output (JSON format) to stdout — consumed by container log driver
- Request ID injected into every log entry via middleware
- No secrets or PII in logs (SECURITY-03)

---

## Constraints

| Constraint | Detail |
|---|---|
| No database | Zero DB dependencies — no migrations, no Eloquent models |
| No cache | Zero cache dependencies — no Redis, no Memcached |
| Storage only | AWS S3 (real) for production, LocalStack S3 for local development |
| PHP 8.4 minimum | Must use PHP 8.4 features where appropriate (readonly properties, typed enums, fibers if needed) |
| Laravel 13 | Must use Laravel 13 conventions and directory structure |
| Docker | Must run in Docker with a single `docker compose up` for local development |

---

## Out of Scope

- File delete or list endpoints (only upload and download)
- User management or registration (credentials are static, env-var based)
- Multi-factor authentication
- Database or cache of any kind
- Frontend or web UI
- General rate limiting at the application level (delegated to API Gateway)
- AWS infrastructure provisioning (IaC is out of scope — deployment to ECS/Fargate documented in build instructions only)
