# Unit of Work — Functional Requirements Map

> No user stories were generated for this project (M2M API, no user personas).
> Functional requirements from `requirements.md` are mapped to units instead.

---

## Requirements-to-Unit Map

| Requirement | Description | Unit |
|---|---|---|
| FR-01 | Token endpoint `POST /v1/auth/token` (client_id + client_secret → JWT pair) | Unit 2 |
| FR-01 | Refresh endpoint `POST /v1/auth/refresh` (refresh_token → new JWT pair) | Unit 2 |
| FR-01 | Brute-force throttle on auth endpoints (SECURITY-12) | Unit 2 |
| FR-01 | JWT validation middleware for all protected routes | Unit 2 |
| FR-02 | File upload `POST /v1/media` | Unit 3 |
| FR-02 | MIME type validation (content-based, `finfo`) | Unit 3 |
| FR-02 | Per-category size limits (images 20 MB, videos 5 GB) | Unit 3 |
| FR-03 | File download `GET /v1/media/{key}` (streamed via `StreamedResponse`) | Unit 3 |
| FR-04 | S3 key generation `{YYYY}/{MM}/{DD}/{uuid}.{ext}` | Unit 3 |
| FR-04 | S3 adapter with LocalStack/real-AWS switching | Unit 3 |
| FR-05 | Error response envelope `{"success": false, "error": {...}}` | Unit 1 |
| FR-05 | Global exception handler mapping all domain exceptions to HTTP responses | Unit 1 |
| FR-06 | OpenAPI 3.x spec via Scramble (`GET /docs/api.json`) | Unit 1 |
| FR-07 | `docker-compose.yml` with app, nginx, localstack | Unit 1 |
| FR-07 | LocalStack S3 bucket bootstrap script | Unit 1 |
| NFR-01 | PHP 8.4 + Laravel 13 project scaffold | Unit 1 |
| NFR-01 | All dependencies pinned in `composer.lock` (SECURITY-10) | Unit 1 |
| NFR-02 | API versioning `/v1` route prefix | Unit 1 |
| NFR-03 | Clean architecture folder structure `app/Domain/Application/Infrastructure` | Unit 1 |
| NFR-06 | Structured JSON logging to stdout + Request ID injection | Unit 1 |
| NFR-07 | PBT framework (`giorgiosironi/eris`) installed and configured | Unit 1 |
| NFR-07 | PBT round-trip tests for `S3Key` (PBT-02) | Unit 3 |
| NFR-07 | PBT invariant tests for `MimeType` allowlist (PBT-03) | Unit 3 |

---

## Unit Coverage Summary

### Unit 1 — Foundation
- Project scaffold (NFR-01, NFR-03)
- API versioning (NFR-02)
- Error envelope + exception handler (FR-05)
- Structured logging (NFR-06)
- OpenAPI/Scramble (FR-06)
- Docker/LocalStack (FR-07)
- PBT framework setup (NFR-07)
- Security baseline: dependency pinning (SECURITY-10), global error handler (SECURITY-15)

### Unit 2 — Authentication
- JWT token issuance + refresh (FR-01)
- JWT validation middleware (FR-01)
- Brute-force throttle (FR-01, SECURITY-12)
- Security baseline: token validation on every request (SECURITY-08), no hardcoded credentials (SECURITY-12)

### Unit 3 — Media
- File upload with validation (FR-02)
- S3 key generation (FR-04)
- File download via streaming (FR-03)
- S3 adapter (FR-04)
- PBT tests: S3Key round-trip, MimeType invariant (NFR-07)
- Security baseline: input validation (SECURITY-05), S3 encryption (SECURITY-01), object-level auth (SECURITY-08)

---

## Coverage Verification

| All FRs covered? | Yes |
|---|---|
| All NFRs covered? | Yes |
| All Security Baseline rules assigned to a unit? | Yes |
| PBT-02 (round-trip) assigned? | Yes — Unit 3 (S3Key) |
| PBT-03 (invariant) assigned? | Yes — Unit 3 (MimeType) |
| PBT-07 (generator quality) assigned? | Yes — Unit 3 (custom generators for S3Key, MimeType) |
| PBT-08 (shrinking + reproducibility) assigned? | Yes — Unit 3 (Eris seed logging) |
| PBT-09 (framework selection) assigned? | Yes — Unit 1 (Eris installed) |
