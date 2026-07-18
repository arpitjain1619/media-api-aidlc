# NFR Requirements — Unit 2: Authentication

> Infrastructure-level NFRs (PHP-FPM pool, ECS scaling, Nginx config, PHP ini) are inherited
> from Unit 1 Foundation and are NOT repeated here. This document covers auth-specific additions only.

---

## Performance Requirements

| Requirement | Target | Rationale |
|---|---|---|
| `POST /v1/auth/token` p99 latency | ≤ 200 ms | JWT signing (HS256) + bcrypt verify; CPU-bound; well within target at medium load |
| `POST /v1/auth/refresh` p99 latency | ≤ 150 ms | JWT decode + verify + re-sign; lighter than bcrypt; faster than token issuance |
| `JwtAuthMiddleware` overhead | ≤ 10 ms | HS256 verification only; negligible at p99 |
| bcrypt verification time | ≈ 50–100 ms | PHP default cost factor 10; dominates `POST /v1/auth/token` latency |

**bcrypt note**: `APP_CLIENT_SECRET` is stored as a pre-computed bcrypt hash (generated at deploy time). `password_verify()` timing is constant for any input (no short-circuit on mismatch), providing timing-attack resistance (SECURITY-13).

---

## Security Requirements (Auth-Specific — SECURITY Baseline)

| Rule | Requirement |
|---|---|
| SECURITY-05 | All request inputs validated via Laravel `FormRequest` before reaching use-case layer |
| SECURITY-07 | `APP_CLIENT_ID` and `APP_CLIENT_SECRET` sourced exclusively from environment variables; never hardcoded in source or committed to VCS |
| SECURITY-12 | `ThrottleRequests` middleware: `throttle:5,1` applied to both auth endpoints (5 req/min per IP) |
| SECURITY-12 | Brute-force log metric: CloudWatch alarm on ≥ 50 `INVALID_CREDENTIALS` log events within 1 minute |
| SECURITY-13 | `password_verify()` provides timing-safe bcrypt comparison; no early-exit on mismatched characters |
| SECURITY-07 | `JWT_SECRET` and `JWT_REFRESH_SECRET` sourced exclusively from environment variables; stored as SSM `SecureString` in production |

**Credential leakage prevention**:
- `client_id`, `client_secret` values MUST NOT appear in any log entry
- JWT token strings MUST NOT appear in any log entry
- `GlobalExceptionHandler` logs only `exception_class` — all auth failures satisfy this rule

---

## Reliability Requirements

| Requirement | Value |
|---|---|
| JWT clock drift tolerance | 0 s — no `leeway` / `nbf` slack; token expiry is hard |
| Token refresh behaviour | Stateless — no revocation; compromised tokens live until natural expiry |
| Auth endpoint availability | Covered by Foundation ECS multi-task (min 2 tasks); no dedicated circuit breaker needed |
| `JwtTokenAdapter` startup validation | Fail-fast on missing `JWT_SECRET` or `JWT_REFRESH_SECRET` at container boot (prevents silent misconfiguration) |

---

## Scalability Requirements (Auth-specific)

| Requirement | Value |
|---|---|
| JWT signing CPU budget | HS256 ~0.1 ms per sign/verify; bcrypt ~50–100 ms per verify; auth endpoints are the most CPU-intensive per request |
| Throttle storage | In-memory per-task (Laravel's cache driver = `array` with no database); rate limit counters reset on task restart |
| Token issuance stateless | No shared state required between ECS tasks; horizontal scaling is transparent |

**Throttle caveat**: With in-memory rate limiting per ECS task, a client can theoretically send 5 req/min × N tasks without triggering a 429. This is acceptable — the primary defence is timing-safe bcrypt making brute force slow, not the rate limit alone. ALB-level rate limiting provides the network-layer defence.

---

## Maintainability Requirements

| Requirement | Value |
|---|---|
| No new packages added | `tymon/jwt-auth ^2.1` already in `composer.json`; refresh JWT built with its bundled `lcobusc/jwt-framework` |
| Environment variable additions | `JWT_REFRESH_SECRET` added to `.env.example` and SSM Parameter Store (see BR-AUTH-10) |
| Unit test coverage target | All use-case paths (valid/invalid credentials, valid/invalid/expired tokens) covered by unit tests |
| Integration test coverage | `POST /v1/auth/token` and `POST /v1/auth/refresh` happy paths + error paths tested against LocalStack-aware app |
