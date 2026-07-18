# Media API

> **Built entirely with [AIDLC](https://aws.amazon.com/marketplace/pp/prodview-oc3ob52ucqonq) — AI-Driven Development Lifecycle**
> Every requirement, design decision, architecture choice, and line of code in this repository was produced through the AIDLC structured AI workflow. See [How This Was Built with AIDLC](#how-this-was-built-with-aidlc) for the full story.

---

A production-ready REST API for media file storage and retrieval, built with **PHP 8.4** and **Laravel 13**. Implements clean architecture with SOLID principles, JWT-based authentication, and AWS S3 as the storage backend.

---

## Table of Contents

- [How This Was Built with AIDLC](#how-this-was-built-with-aidlc)
- [Overview](#overview)
- [Architecture](#architecture)
- [Tech Stack](#tech-stack)
- [Project Structure](#project-structure)
- [API Reference](#api-reference)
- [Authentication Flow](#authentication-flow)
- [File Validation Rules](#file-validation-rules)
- [Local Development](#local-development)
- [Environment Variables](#environment-variables)
- [Running Tests](#running-tests)
- [Security Design](#security-design)
- [Production Deployment](#production-deployment)

---

## How This Was Built with AIDLC

This project was developed end-to-end using **AIDLC (AI-Driven Development Lifecycle)** — a structured, phase-gated workflow where an AI model acts as a collaborative development partner across every stage of the software development lifecycle.

AIDLC is not code generation. It is a disciplined process — requirements are captured, design is validated, trade-offs are surfaced, and code is generated only after the architecture is approved. Every stage produces auditable artifacts, and nothing moves forward without explicit human sign-off.

### What Is AIDLC?

AIDLC structures AI-assisted development into three phases:

```
INCEPTION PHASE          CONSTRUCTION PHASE           OPERATIONS PHASE
─────────────────────    ──────────────────────────    ─────────────────
Workspace Detection  ──► Functional Design (×3)   ──► Deployment
Requirements         ──► NFR Requirements (×3)        Monitoring
Workflow Planning    ──► NFR Design (×3)               (future)
Application Design   ──► Infrastructure Design (×3)
Units Generation     ──► Code Generation (×3)
                     ──► Build & Test
```

Each stage produces a documentation artifact stored in `aidlc-docs/`. No stage begins without approval of the previous one. The AI adapts the depth of each stage to the complexity of the request — simple tasks skip stages, complex ones go deeper.

---

### AIDLC Journey for This Project

#### INCEPTION PHASE

**Workspace Detection**
The AI identified this as a **greenfield** project (no existing code), skipped Reverse Engineering, and proceeded directly to Requirements Analysis.

**Requirements Analysis**
A full requirements document was produced covering:
- 6 functional requirements (FR-01 to FR-06): JWT auth, upload, download, S3 key structure, error envelope, OpenAPI docs
- Non-functional requirements: performance, security baseline, scalability, observability
- Constraints: PHP 8.4, Laravel 13, no database, no cache beyond rate limiting, AWS S3 only

**Workflow Planning**
The AI determined that all optional stages were warranted given the complexity: Application Design, Units Generation, and per-unit Functional/NFR/Infrastructure Design for all three units.

**Application Design**
Architectural decisions made through structured Q&A with the developer:

| Question | Options | Choice |
|---|---|---|
| Clean architecture folder structure | `app/` sub-namespaces vs `src/` vs hybrid | `app/Domain`, `app/Application`, `app/Infrastructure` |
| PHP 8.4 readonly classes for VOs/DTOs | Yes / No | Yes — `readonly class` everywhere |
| Token response structure | `access_token` only / token pair / opaque reference | Access + refresh token pair |
| ISP compliance for storage | Single interface / two interfaces | Two interfaces: `UploadStorageInterface` + `DownloadStorageInterface` |

**Units Generation**
The system was decomposed into 3 units of work, built in sequence:

| Unit | Scope |
|---|---|
| **Unit 1 — Foundation** | App bootstrap, middleware pipeline, exception handler, API response envelope, logging, CORS |
| **Unit 2 — Authentication** | JWT adapter (native HS256), issue/refresh use cases, auth middleware, controllers |
| **Unit 3 — Media** | S3 adapter (upload + download + multipart), MIME validator, upload/download use cases, controllers |

---

#### CONSTRUCTION PHASE

For each unit, the AI executed five sub-stages in sequence:

**Functional Design** — Detailed data models, business rules, and method contracts. Key decisions per unit:

- *Foundation*: Structured JSON logging via Monolog `JsonFormatter` to stderr; `X-Request-ID` UUID v4 correlation header
- *Authentication*: Dual-secret JWT (separate signing keys for access vs refresh tokens); `hash_equals()` + `password_verify()` with no short-circuit; fail-fast constructor validation
- *Media*: Upload returns full metadata (key, mime_type, size, uploaded_at); download uses `Content-Disposition: inline`

**NFR Requirements** — Non-functional requirements assessed per unit: performance targets, security rules (SECURITY-01 through SECURITY-15 from the Security Baseline extension), scalability patterns, observability requirements.

**NFR Design** — Patterns selected to meet NFRs:
- Multipart S3 upload for files > 100 MB with abort-on-failure
- Zero-copy streaming download (`fpassthru()` — O(1) memory regardless of file size)
- SSE-S3 (`AES256`) on every PutObject and CreateMultipartUpload
- File cache driver for rate limiting (no Redis dependency in local dev)
- `CACHE_STORE` env var (Laravel 13 rename from `CACHE_DRIVER`)

**Infrastructure Design** — AWS service mapping, Docker Compose topology, ECS task role design, LocalStack integration, Nginx streaming configuration.

**Code Generation (Part 1 — Plan)** — A checklist of every file to create was produced and approved before any code was written.

**Code Generation (Part 2 — Execute)** — Code generated against the approved plan, file by file, with checkbox updates as each was completed.

---

#### CONSTRUCTION PHASE — UNIT SUMMARY

| Unit | Files Generated | Tests |
|---|---|---|
| Foundation | `bootstrap/app.php`, `AppServiceProvider`, `RequestIdMiddleware`, `GlobalExceptionHandler`, `ApiResponse`, `config/logging.php`, `config/cors.php` | 22 |
| Authentication | `JwtTokenAdapter`, `IssueTokenUseCase`, `RefreshTokenUseCase`, `JwtAuthMiddleware`, `AuthController`, `config/jwt.php`, `config/auth.php` | 31 |
| Media | `S3StorageAdapter`, `MimeTypeValidator`, `UploadMediaUseCase`, `DownloadMediaUseCase`, `MediaController`, `config/media.php` | 61 |
| **Total** | **40+ files** | **114 tests** |

---

#### BUILD AND TEST

A complete build-and-test plan was produced covering:
- Unit test execution instructions
- Integration test sequences (token → upload → download → refresh)
- Performance test guidelines (large file multipart path)
- Docker Compose setup and LocalStack S3 initialisation

All 114 unit tests pass. The full integration flow was validated end-to-end against LocalStack.

---

### AIDLC Artifacts

All design documentation produced during the AIDLC workflow is preserved in `aidlc-docs/`:

```
aidlc-docs/
├── aidlc-state.md              # Stage completion tracker (all stages checked off)
├── audit.md                    # Complete audit log of every interaction
├── inception/
│   ├── requirements/           # Full functional + NFR requirements document
│   ├── application-design/     # Component definitions, method signatures, dependency graph
│   └── plans/                  # Execution plan, unit-of-work plan, design Q&A plans
└── construction/
    ├── foundation/             # Functional design, NFR requirements/design, infra design, code plan
    ├── authentication/         # Same for Unit 2
    ├── media/                  # Same for Unit 3
    └── build-and-test/         # Build, unit test, integration test, performance test instructions
```

---

### Why AIDLC?

| Traditional AI code generation | AIDLC |
|---|---|
| Prompt → code | Requirements → Design → Approval → Code |
| No audit trail | Full audit log of every decision |
| Architecture emerges from prompts | Architecture is explicit, approved, documented |
| Tests as an afterthought | Test plans produced before code is written |
| One-shot, hard to iterate | Phase-gated — each stage can be revised before proceeding |
| Black box | Every trade-off recorded in `aidlc-docs/` |

---

## Overview

Media API accepts image and video file uploads, stores them in AWS S3 with server-side encryption, and serves them back as streaming downloads. It is a pure API — no frontend, no database, no cache store beyond the file system for rate limiting.

**Key capabilities:**

| Feature | Detail |
|---|---|
| Authentication | JWT — access + refresh token pair (HS256, dual-secret) |
| Storage | AWS S3 with SSE-S3 (AES256) encryption on every object |
| Large file support | Multipart upload for files > 100 MB; streaming download (O(1) memory) |
| MIME validation | Content-based via `finfo` — ignores file extension and `Content-Type` header |
| Supported images | JPEG, PNG, GIF, WebP — up to 20 MB |
| Supported videos | MP4, QuickTime, AVI — up to 5 GB |
| API versioning | All endpoints under `/v1/` prefix |
| Observability | Structured JSON logs, `X-Request-ID` correlation on every request |
| Local development | LocalStack S3 emulation via Docker Compose |

---

## Architecture

The codebase follows **Clean Architecture** with three layers:

```
app/
├── Domain/          # Business rules — no framework dependencies
│   ├── Auth/        # Token contracts, value objects, exceptions
│   └── Media/       # Storage contracts, file entity, value objects
│
├── Application/     # Use cases — orchestrates domain objects
│   ├── Auth/        # IssueTokenUseCase, RefreshTokenUseCase
│   └── Media/       # UploadMediaUseCase, DownloadMediaUseCase
│
└── Infrastructure/  # Framework & external service adapters
    ├── Auth/        # JwtTokenAdapter, JwtAuthMiddleware, AuthController
    ├── Media/       # S3StorageAdapter, MimeTypeValidator, MediaController
    └── Foundation/  # AppServiceProvider, GlobalExceptionHandler, ApiResponse
```

**SOLID principles applied:**

- **SRP** — Each use case class handles exactly one operation.
- **OCP** — Storage backend is swappable without touching domain or application layers.
- **LSP** — All adapters fully satisfy their domain contracts.
- **ISP** — Two separate storage interfaces: `UploadStorageInterface` and `DownloadStorageInterface`. `S3StorageAdapter` implements both.
- **DIP** — Domain depends on abstractions; infrastructure implements them. Wired in `AppServiceProvider`.

---

## Tech Stack

| Component | Choice |
|---|---|
| Language | PHP 8.4 |
| Framework | Laravel 13 |
| Web server | Nginx 1.27 (Alpine) + PHP-FPM |
| Storage | AWS S3 / LocalStack (local) |
| AWS SDK | `aws/aws-sdk-php ^3` |
| JWT | Native PHP HS256 (`hash_hmac`) — no third-party JWT library |
| UUID generation | `ramsey/uuid ^4` |
| OpenAPI docs | `dedoc/scramble ^0.13` — auto-generated at `/docs` |
| Unit testing | PHPUnit 11 + Orchestra Testbench 11 + Mockery |
| Containerisation | Docker / Docker Compose |

---

## Project Structure

```
media-api/
├── app/
│   ├── Application/           # Use cases + commands + DTOs
│   ├── Domain/                # Contracts, entities, value objects, exceptions
│   └── Infrastructure/        # Controllers, middleware, adapters, providers
├── bootstrap/
│   ├── app.php                # Laravel 13 application bootstrap
│   └── providers.php          # Service provider registration
├── config/
│   ├── app.php                # Application config
│   ├── auth.php               # Client credentials config
│   ├── cors.php               # CORS allowed origins
│   ├── jwt.php                # JWT secrets and TTLs
│   ├── logging.php            # Structured JSON logging via Monolog
│   └── media.php              # Allowed MIME types and size limits
├── docker/
│   ├── localstack/init.sh     # Auto-creates S3 bucket on LocalStack ready
│   ├── nginx/default.conf     # Nginx — streaming, large-file, security headers
│   └── php/php.ini            # PHP-FPM — 5 GB upload, 256 MB memory, OPcache
├── routes/api.php             # All API routes
├── tests/Unit/                # 114 unit tests
├── docker-compose.yml         # App + Nginx + LocalStack
├── Dockerfile                 # php:8.4-fpm-alpine, Composer 2
└── .env                       # Local environment (not committed in production)
```

---

## API Reference

**Base URL:** `http://localhost:8080`

All responses follow the envelope format:

```json
// Success
{ "success": true,  "data": { ... } }

// Error
{ "success": false, "error": { "code": "ERROR_CODE", "message": "...", "details": {} } }
```

---

### Health Check

```
GET /healthz
```

No authentication required.

**Response `200`:**
```json
{ "status": "ok" }
```

---

### Issue Token

```
POST /v1/auth/token
```

Rate limited: **5 requests per minute** per IP.

**Request body:**
```json
{
  "client_id": "local-client",
  "client_secret": "local-secret-1234"
}
```

**Response `201`:**
```json
{
  "success": true,
  "data": {
    "access_token":  "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
    "refresh_token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
    "expires_in":    900,
    "token_type":    "Bearer"
  }
}
```

| Field | Detail |
|---|---|
| `access_token` | Valid for 15 minutes (configurable via `JWT_TTL`) |
| `refresh_token` | Valid for 7 days (configurable via `JWT_REFRESH_TTL`) |
| `expires_in` | Seconds until access token expiry |

**Error responses:**

| Status | Code | Reason |
|---|---|---|
| `401` | `INVALID_CREDENTIALS` | Wrong client_id or client_secret |
| `429` | `TOO_MANY_REQUESTS` | Rate limit exceeded |

---

### Refresh Token

```
POST /v1/auth/refresh
```

Rate limited: **5 requests per minute** per IP.

**Request body:**
```json
{
  "refresh_token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9..."
}
```

**Response `200`:**
```json
{
  "success": true,
  "data": {
    "access_token":  "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
    "refresh_token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
    "expires_in":    900,
    "token_type":    "Bearer"
  }
}
```

**Error responses:**

| Status | Code | Reason |
|---|---|---|
| `401` | `INVALID_TOKEN` | Expired, malformed, or wrong token type |
| `429` | `TOO_MANY_REQUESTS` | Rate limit exceeded |

---

### Upload Media

```
POST /v1/media
```

Requires `Authorization: Bearer <access_token>`.

**Request:** `multipart/form-data`

| Field | Type | Required | Description |
|---|---|---|---|
| `file` | binary | Yes | Image or video file |

**Response `201`:**
```json
{
  "success": true,
  "data": {
    "key":         "2026/06/10/63876478-388f-4297-a346-4aafe86b0f6c.png",
    "mime_type":   "image/png",
    "size":        107008,
    "uploaded_at": "2026-06-10T11:47:19+00:00"
  }
}
```

| Field | Detail |
|---|---|
| `key` | S3 object key — use this to download the file |
| `mime_type` | Detected from file content (not the `Content-Type` header) |
| `size` | File size in bytes |
| `uploaded_at` | ISO 8601 UTC timestamp |

**Error responses:**

| Status | Code | Reason |
|---|---|---|
| `401` | `UNAUTHENTICATED` | Missing or invalid Authorization header |
| `401` | `INVALID_TOKEN` | Expired or malformed token |
| `422` | `INVALID_MIME_TYPE` | File type not in the allowed list |
| `422` | `FILE_SIZE_EXCEEDED` | File exceeds the size limit for its type |
| `500` | `STORAGE_ERROR` | S3 upload failure |

---

### Download Media

```
GET /v1/media/{key}
```

Requires `Authorization: Bearer <access_token>`.

The `{key}` parameter is the full S3 path returned by the upload endpoint, e.g.:
```
GET /v1/media/2026/06/10/63876478-388f-4297-a346-4aafe86b0f6c.png
```

**Response `200`:**

| Header | Value |
|---|---|
| `Content-Type` | MIME type of the stored file (e.g. `image/png`) |
| `Content-Length` | File size in bytes |
| `Content-Disposition` | `inline` |

Body: raw file bytes, streamed directly from S3. PHP never buffers the full file in memory.

**Error responses:**

| Status | Code | Reason |
|---|---|---|
| `401` | `UNAUTHENTICATED` | Missing or invalid Authorization header |
| `401` | `INVALID_TOKEN` | Expired or malformed token |
| `404` | `FILE_NOT_FOUND` | Key does not exist in S3 |
| `500` | `STORAGE_ERROR` | S3 retrieval failure |

---

## Authentication Flow

```
Client                        API
  |                            |
  |-- POST /v1/auth/token ---->|  client_id + client_secret
  |<-- 201 access+refresh ----|  access TTL: 15 min, refresh TTL: 7 days
  |                            |
  |-- POST /v1/media -------->|  Authorization: Bearer <access_token>
  |<-- 201 upload result ------|
  |                            |
  |  (access token expires)    |
  |                            |
  |-- POST /v1/auth/refresh -->|  refresh_token
  |<-- 200 new access+refresh -|
```

**Token design:**

- Access and refresh tokens are both signed **HS256** JWTs using **separate secrets** (`JWT_SECRET` vs `JWT_REFRESH_SECRET`). This cryptographically prevents a refresh token from being used as an access token and vice versa.
- The `JwtTokenAdapter` constructor fails at startup if `JWT_REFRESH_SECRET` is empty or equals `JWT_SECRET`, causing the process to exit before serving any traffic.
- Credential verification uses `hash_equals()` for the client ID (constant-time) and `password_verify()` with bcrypt for the client secret. Both checks always run — no short-circuit — to prevent timing attacks.

---

## File Validation Rules

| Type | Allowed MIME types | Max size |
|---|---|---|
| Image | `image/jpeg`, `image/png`, `image/gif`, `image/webp` | 20 MB |
| Video | `video/mp4`, `video/quicktime`, `video/x-msvideo` | 5 GB |

MIME type is detected from **file content** using PHP's `finfo(FILEINFO_MIME_TYPE)`. The file extension and `Content-Type` request header are ignored. These limits are configured in `config/media.php`.

---

## Local Development

### Prerequisites

- Docker and Docker Compose
- PHP 8.4 + Composer (for running tests locally without Docker)

### 1. Clone and install dependencies

```bash
git clone <repo-url>
cd media-api
composer install
```

### 2. Configure environment

The `.env` file is pre-configured for local development. The default credentials are:

| Variable | Value |
|---|---|
| `APP_CLIENT_ID` | `local-client` |
| `APP_CLIENT_SECRET` | bcrypt hash of `local-secret-1234` |

> To use a different password, regenerate the hash:
> ```bash
> php -r "echo password_hash('your-password', PASSWORD_BCRYPT, ['cost'=>12]);"
> ```
> Then update `APP_CLIENT_SECRET` in `.env`.

### 3. Start the stack

```bash
docker compose up -d
```

This starts three containers:

| Container | Role | Port |
|---|---|---|
| `media-api-app-1` | PHP-FPM 8.4 | 9000 (internal) |
| `media-api-nginx-1` | Nginx reverse proxy | **8080** |
| `media-api-localstack-1` | LocalStack S3 emulation | **4566** |

LocalStack automatically creates the `media-api-bucket` S3 bucket on startup via `docker/localstack/init.sh`.

### 4. Verify the stack

```bash
curl http://localhost:8080/healthz
# {"status":"ok"}
```

### 5. Quick start — issue a token and upload a file

```bash
# Step 1: Get a token
TOKEN=$(curl -s -X POST http://localhost:8080/v1/auth/token \
  -H "Content-Type: application/json" \
  -d '{"client_id":"local-client","client_secret":"local-secret-1234"}' \
  | python3 -c "import sys,json; print(json.load(sys.stdin)['data']['access_token'])")

# Step 2: Upload a file
curl -X POST http://localhost:8080/v1/media \
  -H "Authorization: Bearer $TOKEN" \
  -F "file=@/path/to/your/image.jpg"

# Step 3: Download it (use the key from the upload response)
curl "http://localhost:8080/v1/media/2026/06/10/<uuid>.jpg" \
  -H "Authorization: Bearer $TOKEN" \
  -o downloaded.jpg
```

### 6. OpenAPI documentation

Interactive API docs are available at:
```
http://localhost:8080/docs
```

Auto-generated by `dedoc/scramble` from route and request class annotations.

---

## Environment Variables

| Variable | Required | Default | Description |
|---|---|---|---|
| `APP_KEY` | Yes | — | Laravel application encryption key (`php artisan key:generate`) |
| `APP_ENV` | No | `production` | `local`, `production` |
| `APP_DEBUG` | No | `false` | Enable detailed error output |
| `APP_CLIENT_ID` | Yes | — | API client identifier |
| `APP_CLIENT_SECRET` | Yes | — | bcrypt hash of the client secret (`password_hash(...)`) |
| `JWT_SECRET` | Yes | — | Secret for signing access tokens (min. 32 chars recommended) |
| `JWT_REFRESH_SECRET` | Yes | — | Secret for signing refresh tokens — **must differ from `JWT_SECRET`** |
| `JWT_TTL` | No | `15` | Access token lifetime in minutes |
| `JWT_REFRESH_TTL` | No | `10080` | Refresh token lifetime in minutes (default: 7 days) |
| `AWS_ACCESS_KEY_ID` | Local only | — | AWS key (omit in production — ECS task role is used) |
| `AWS_SECRET_ACCESS_KEY` | Local only | — | AWS secret (omit in production) |
| `AWS_DEFAULT_REGION` | No | `us-east-1` | AWS region |
| `AWS_S3_BUCKET` | Yes | `media-api-bucket` | Target S3 bucket name |
| `AWS_ENDPOINT` | Local only | — | Set to `http://localstack:4566` for LocalStack |
| `CACHE_STORE` | No | `file` | Cache driver for rate limiting |
| `CORS_ALLOWED_ORIGINS` | No | `*` | Allowed CORS origins |

> In production on AWS ECS, omit `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, and `AWS_ENDPOINT`. The SDK automatically uses the **ECS task role** via the instance metadata service.

---

## Running Tests

### Unit tests

```bash
vendor/bin/phpunit --testsuite=Unit
```

Expected output:
```
OK (114 tests, 243 assertions)
```

### All test suites

```bash
vendor/bin/phpunit
```

### Test coverage overview

| Area | Files | Tests |
|---|---|---|
| JWT adapter (unit + parameterised) | `JwtTokenAdapterTest`, `JwtTokenAdapterPropertyTest` | 11 |
| Auth use cases | `IssueTokenUseCaseTest`, `RefreshTokenUseCaseTest` | 8 |
| JWT middleware | `JwtAuthMiddlewareTest` | 6 |
| S3 storage adapter | `S3StorageAdapterTest` | 5 |
| MIME validator (unit + parameterised) | `MimeTypeValidatorTest`, `MimeTypeValidatorPropertyTest` | 12 |
| Media use cases | `UploadMediaUseCaseTest`, `DownloadMediaUseCaseTest` | 6 |
| API response envelope | `ApiResponseTest`, `ApiResponsePropertyTest` | 33 |
| Exception handler | `GlobalExceptionHandlerTest` | 11 |
| Request ID middleware | `RequestIdMiddlewareTest` | 5 |
| **Total** | **14 files** | **114 tests** |

---

## Security Design

| Concern | Implementation |
|---|---|
| Credential timing attacks | `hash_equals()` for client ID + `password_verify()` (bcrypt) for secret — both always execute, no short-circuit |
| Token type confusion | Separate signing secrets for access vs refresh tokens — cryptographic separation |
| Fail-fast on misconfiguration | `JwtTokenAdapter` constructor throws `\RuntimeException` if refresh secret is empty or equals access secret |
| Signature verification | `hash_equals()` for constant-time HMAC comparison |
| MIME spoofing | Content-based detection via `finfo` — ignores `Content-Type` header and file extension |
| S3 encryption | SSE-S3 (`AES256`) applied to every `PutObject` and `CreateMultipartUpload` |
| Multipart abort | `AbortMultipartUpload` called on any error to avoid orphaned parts accumulating in S3 |
| PHP version exposure | `expose_php = Off` in `php.ini` |
| Nginx version exposure | `server_tokens off` in Nginx config |
| Security headers | `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY` |
| Dotfile access | Nginx blocks all `/.` paths (`.env`, `.git`, etc.) |
| Rate limiting | `throttle:5,1` on all auth endpoints |
| Request correlation | `X-Request-ID` header injected on every request; propagated to all log lines |

---

## Production Deployment

The application is designed for **AWS ECS (Fargate)**:

1. **Build and push the Docker image** to ECR:
   ```bash
   docker build -t media-api .
   docker tag media-api:latest <account>.dkr.ecr.<region>.amazonaws.com/media-api:latest
   docker push <account>.dkr.ecr.<region>.amazonaws.com/media-api:latest
   ```

2. **IAM Task Role** must have `s3:PutObject`, `s3:GetObject` permissions on the target bucket. Do **not** set `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` in the task definition — the SDK picks up credentials automatically from the instance metadata endpoint.

3. **Secrets** (`APP_KEY`, `JWT_SECRET`, `JWT_REFRESH_SECRET`, `APP_CLIENT_SECRET`) should be stored in **AWS SSM Parameter Store** or **Secrets Manager** and injected into the task definition as environment variables — never baked into the image.

4. **S3 bucket** should have:
   - Server-side encryption enabled by default (belt-and-suspenders alongside the per-request SSE-S3)
   - Public access fully blocked
   - A lifecycle policy to expire temporary/orphaned multipart uploads after 1 day

5. **Nginx** runs as a separate sidecar container in the same ECS task, proxying to `localhost:9000` (PHP-FPM).
