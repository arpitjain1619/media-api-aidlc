# Code Summary — Unit 2: Authentication

## Files Created (14 new files)

### Application Layer
| File | Purpose |
|---|---|
| `app/Application/Auth/Command/IssueTokenCommand.php` | readonly DTO carrying client_id + client_secret |
| `app/Application/Auth/Command/RefreshTokenCommand.php` | readonly DTO carrying refresh_token string |
| `app/Application/Auth/DTO/TokenPairResult.php` | readonly DTO returned from use cases; serialised by AuthController |
| `app/Application/Auth/UseCase/IssueTokenUseCase.php` | Credential verification (hash_equals + password_verify both always run) → TokenPair → TokenPairResult |
| `app/Application/Auth/UseCase/RefreshTokenUseCase.php` | Delegates to TokenGeneratorInterface::refresh() → TokenPairResult |

### Infrastructure Layer
| File | Purpose |
|---|---|
| `app/Infrastructure/Auth/Adapter/JwtTokenAdapter.php` | Implements TokenGeneratorInterface; native HS256 JWT signing; fail-fast constructor guard |
| `app/Infrastructure/Auth/Http/Controller/AuthController.php` | POST /v1/auth/token → 201; POST /v1/auth/refresh → 200; uses ApiResponse only |
| `app/Infrastructure/Auth/Http/Request/IssueTokenRequest.php` | FormRequest: client_id + client_secret validation |
| `app/Infrastructure/Auth/Http/Request/RefreshTokenRequest.php` | FormRequest: refresh_token validation |
| `app/Infrastructure/Auth/Http/Middleware/JwtAuthMiddleware.php` | Bearer token extraction → validateAccess() → sets auth_subject attribute; throws AuthenticationException on failure |

### Config (new)
| File | Purpose |
|---|---|
| `config/jwt.php` | JWT secrets and TTLs; refresh_secret key added; tymon-compatible structure |
| `config/auth.php` | Client credential config keys (client_id, client_secret) pointing to APP_CLIENT_ID / APP_CLIENT_SECRET env vars |

### Tests (5 files, 20 tests total)
| File | Tests |
|---|---|
| `tests/Unit/Auth/Adapter/JwtTokenAdapterTest.php` | 8 unit tests: issue, validateAccess, refresh, constructor guards, cross-secret rejection |
| `tests/Unit/Auth/Adapter/JwtTokenAdapterPropertyTest.php` | 2 PBT properties (PBT-02, PBT-08): subject roundtrip invariant; cross-secret always throws |
| `tests/Unit/Auth/UseCase/IssueTokenUseCaseTest.php` | 4 tests: valid creds, wrong id, wrong secret, timing-safety assertion |
| `tests/Unit/Auth/UseCase/RefreshTokenUseCaseTest.php` | 2 tests: valid refresh, exception propagation |
| `tests/Unit/Auth/Http/Middleware/JwtAuthMiddlewareTest.php` | 4 tests: missing header, malformed header, invalid token, valid token sets attribute |

## Files Updated (4 files)

| File | Change |
|---|---|
| `bootstrap/app.php` | Added `JwtAuthMiddleware` import; registered `auth.jwt` alias via `$middleware->alias()` |
| `app/Infrastructure/Foundation/Provider/AppServiceProvider.php` | Activated Unit 2 DI bindings: TokenGeneratorInterface → JwtTokenAdapter with config injection |
| `routes/api.php` | Auth stubs replaced with real `AuthController` routes; `auth:api` replaced with `auth.jwt` |
| `.env.example` | Added `JWT_REFRESH_SECRET` with comment referencing BR-AUTH-10 / SECURITY-07 |

## Key Design Points

**JwtTokenAdapter** uses native PHP HS256 (`hash_hmac` + base64url) for both token types — no coupling to tymon's internal API. Access tokens signed with `JWT_SECRET`; refresh tokens with `JWT_REFRESH_SECRET`. Signature verification uses `hash_equals()` (constant-time).

**IssueTokenUseCase** always executes both `hash_equals()` (clientId) and `password_verify()` (clientSecret) — neither comparison short-circuits on first failure (SECURITY-13).

**JwtAuthMiddleware** registered as `auth.jwt` named alias — avoids Laravel's database-backed Guard system entirely. Sets `auth_subject` on request attributes for downstream controllers.

**Fail-fast**: `JwtTokenAdapter` constructor throws `\RuntimeException` if `JWT_REFRESH_SECRET` is empty or equals `JWT_SECRET`, causing ECS task startup failure rather than silently serving insecure tokens.

## Security Baseline Compliance

| Rule | Status |
|---|---|
| SECURITY-07 (JWT secret management) | Compliant — dual secrets, fail-fast guard, SSM in prod |
| SECURITY-12 (rate limiting) | Compliant — throttle:5,1 on auth routes (Foundation ThrottleRequests) |
| SECURITY-13 (timing-safe auth) | Compliant — hash_equals + password_verify, no short-circuit |
| SECURITY-15 (no leakage in errors) | Compliant — GlobalExceptionHandler maps InvalidCredentialsException → 401 INVALID_CREDENTIALS with no message detail |

## PBT Compliance

| Rule | Status |
|---|---|
| PBT-02 (domain invariants) | Compliant — subject preserved through issue+validateAccess roundtrip |
| PBT-08 (security invariants) | Compliant — cross-secret use always throws regardless of TTL / subject |
