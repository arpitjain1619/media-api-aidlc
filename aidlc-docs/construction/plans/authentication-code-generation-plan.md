# Code Generation Plan — Unit 2: Authentication

## JWT Implementation Decision
JwtTokenAdapter uses **native PHP HS256** (hash_hmac + base64url encoding) for both access and refresh tokens. This is Implementation B (fallback) from logical-components.md — chosen for clarity, testability, and zero coupling to tymon's internal API. `tymon/jwt-auth` remains in composer.json for its config scaffolding (`config/jwt.php`).

---

## Steps

### Step 1 — Application Commands and DTO
- [x] `app/Application/Auth/Command/IssueTokenCommand.php` — `readonly class { string $clientId, string $clientSecret }`
- [x] `app/Application/Auth/Command/RefreshTokenCommand.php` — `readonly class { string $refreshToken }`
- [x] `app/Application/Auth/DTO/TokenPairResult.php` — `readonly class { string $accessToken, string $refreshToken, int $expiresIn, string $tokenType = 'Bearer' }`

### Step 2 — Application Use Cases
- [x] `app/Application/Auth/UseCase/IssueTokenUseCase.php`
  - Constructor: `TokenGeneratorInterface $tokenGenerator`
  - `execute(IssueTokenCommand): TokenPairResult`
  - `hash_equals()` for clientId, `password_verify()` for clientSecret (both always execute)
  - throws `InvalidCredentialsException` on mismatch
  - maps `TokenPair` → `TokenPairResult`
- [x] `app/Application/Auth/UseCase/RefreshTokenUseCase.php`
  - Constructor: `TokenGeneratorInterface $tokenGenerator`
  - `execute(RefreshTokenCommand): TokenPairResult`
  - delegates to `TokenGeneratorInterface::refresh()`

### Step 3 — Infrastructure Adapter (JwtTokenAdapter)
- [x] `app/Infrastructure/Auth/Adapter/JwtTokenAdapter.php`
  - Implements `TokenGeneratorInterface`
  - Constructor: `string $accessSecret, string $refreshSecret, int $accessTtlMin, int $refreshTtlMin`
  - Fail-fast guard: throws `\RuntimeException` if `$refreshSecret` empty or equals `$accessSecret`
  - `issue(string $subject): TokenPair` — creates access + refresh tokens
  - `validateAccess(string $token): string` — validates with access secret, returns sub
  - `refresh(string $refreshToken): TokenPair` — validates with refresh secret, re-issues
  - Private helpers: `createToken()`, `validateToken()`, `base64urlEncode()`, `base64urlDecode()`

### Step 4 — HTTP Layer
- [x] `app/Infrastructure/Auth/Http/Request/IssueTokenRequest.php`
  - FormRequest: `client_id` (required, string, max:255), `client_secret` (required, string, max:255)
  - `authorize(): true`
- [x] `app/Infrastructure/Auth/Http/Request/RefreshTokenRequest.php`
  - FormRequest: `refresh_token` (required, string)
  - `authorize(): true`
- [x] `app/Infrastructure/Auth/Http/Controller/AuthController.php`
  - `token(IssueTokenRequest, IssueTokenUseCase): JsonResponse` → 201
  - `refresh(RefreshTokenRequest, RefreshTokenUseCase): JsonResponse` → 200
  - Uses `ApiResponse::success()` only — no raw `response()->json()`
- [x] `app/Infrastructure/Auth/Http/Middleware/JwtAuthMiddleware.php`
  - Reads `Authorization: Bearer {token}` header
  - Calls `TokenGeneratorInterface::validateAccess()`
  - Sets `$request->attributes->set('auth_subject', $subject)`
  - On failure: throws `AuthenticationException` (mapped to 401 by GlobalExceptionHandler)

### Step 5 — Config
- [x] `config/jwt.php` — publish tymon config and add `refresh_secret` key:
  ```php
  'refresh_secret' => env('JWT_REFRESH_SECRET'),
  'refresh_ttl'    => env('JWT_REFRESH_TTL', 10080),
  ```

### Step 6 — Bootstrap and Provider Updates
- [x] `bootstrap/app.php` — add `JwtAuthMiddleware` alias registration:
  ```php
  $middleware->alias(['auth.jwt' => JwtAuthMiddleware::class]);
  ```
- [x] `app/Infrastructure/Foundation/Provider/AppServiceProvider.php` — activate Unit 2 bindings:
  - `TokenGeneratorInterface::class` → `JwtTokenAdapter::class`
  - `when(JwtTokenAdapter::class)->needs('$accessSecret')->give(fn() => config('jwt.secret'))`
  - `when(JwtTokenAdapter::class)->needs('$refreshSecret')->give(fn() => config('jwt.refresh_secret'))`
  - `when(JwtTokenAdapter::class)->needs('$accessTtlMin')->give(fn() => (int) config('jwt.ttl', 15))`
  - `when(JwtTokenAdapter::class)->needs('$refreshTtlMin')->give(fn() => (int) config('jwt.refresh_ttl', 10080))`

### Step 7 — Routes Update
- [x] `routes/api.php` — replace stubs with real wiring:
  - Auth routes: `throttle:5,1` → `AuthController::token` and `AuthController::refresh`
  - Media routes: `auth.jwt` middleware group (stubs, replaced in Unit 3)

### Step 8 — .env.example Update
- [x] Add `JWT_REFRESH_SECRET=<separate-random-64-char-string>` after `JWT_SECRET`

### Step 9 — Unit Tests
- [x] `tests/Unit/Auth/Adapter/JwtTokenAdapterTest.php` (8 tests)
  - issue() returns TokenPair with non-empty tokens
  - validateAccess() returns subject for valid access token
  - validateAccess() throws InvalidTokenException for expired token
  - validateAccess() throws InvalidTokenException when refresh token used as access token
  - refresh() returns new TokenPair for valid refresh token
  - refresh() throws InvalidTokenException for expired refresh token
  - refresh() throws InvalidTokenException when access token used as refresh token
  - Constructor throws RuntimeException when refresh secret equals access secret
- [x] `tests/Unit/Auth/Adapter/JwtTokenAdapterPropertyTest.php` (2 PBT properties — PBT-02, PBT-08)
  - Subject is always preserved across issue+validateAccess roundtrip (elements: any non-empty string)
  - Cross-secret use always throws (elements: two distinct non-empty strings as secrets)
- [x] `tests/Unit/Auth/UseCase/IssueTokenUseCaseTest.php` (4 tests)
  - Valid credentials → TokenPairResult with token_type=Bearer
  - Wrong clientId → InvalidCredentialsException
  - Wrong clientSecret → InvalidCredentialsException
  - Both comparisons execute even when clientId mismatches (timing safety)
- [x] `tests/Unit/Auth/UseCase/RefreshTokenUseCaseTest.php` (2 tests)
  - Valid refresh token → new TokenPairResult
  - Invalid refresh token → propagates InvalidTokenException
- [x] `tests/Unit/Auth/Http/Middleware/JwtAuthMiddlewareTest.php` (4 tests)
  - Missing Authorization header → throws AuthenticationException
  - Malformed Bearer header → throws AuthenticationException
  - Invalid token → throws AuthenticationException (wraps InvalidTokenException)
  - Valid token → sets auth_subject attribute and calls next

### Step 10 — Code Summary
- [x] `aidlc-docs/construction/authentication/code/code-summary.md`

---

## Files Created: 18 total
Application (5): IssueTokenCommand, RefreshTokenCommand, TokenPairResult, IssueTokenUseCase, RefreshTokenUseCase

Infrastructure (4): JwtTokenAdapter, AuthController, IssueTokenRequest, RefreshTokenRequest, JwtAuthMiddleware (5 total)

Config/Bootstrap (3): config/jwt.php, bootstrap/app.php (update), AppServiceProvider (update)

Routes (1): routes/api.php (update)

Environment (1): .env.example (update)

Tests (5): JwtTokenAdapterTest, JwtTokenAdapterPropertyTest, IssueTokenUseCaseTest, RefreshTokenUseCaseTest, JwtAuthMiddlewareTest

Documentation (1): code-summary.md

**Correction**: 18 files (5 new app, 5 new infra, 1 new config, 2 updated bootstrap, 1 updated routes, 1 updated .env.example, 3 new unit test files + 2 new PBT = 5 test files, 1 doc)
