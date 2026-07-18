# Logical Components — Unit 2: Authentication

## Request Flow — Token Issuance

```
POST /v1/auth/token
  │
  ▼
[ThrottleRequests]         throttle:5,1 (5 req/min per IP, array driver)
  │ exceeded → 429
  ▼
[RequestIdMiddleware]      (Foundation — already in place)
  │
  ▼
[IssueTokenRequest]        FormRequest validates: client_id (req, str, max:255)
  │ fails → 422             client_secret (req, str, max:255)
  ▼
[AuthController::token()]
  │
  ▼
[IssueTokenUseCase::execute()]
  │
  ├─ ClientCredentials VO (validates non-empty)
  ├─ hash_equals(client_id, APP_CLIENT_ID)    → mismatch → InvalidCredentialsException
  ├─ password_verify(secret, APP_CLIENT_SECRET) → false  → InvalidCredentialsException
  └─ TokenGeneratorInterface::issue(clientId)
       │
       ▼
      [JwtTokenAdapter::issue()]
        ├─ buildAccessJwt(subject)  → signs with JWT_SECRET   → AccessToken VO
        └─ buildRefreshJwt(subject) → signs with JWT_REFRESH_SECRET → RefreshToken VO
        └─ returns TokenPair
  │
  ▼
[ApiResponse::success([...], 201)]
  │
  ▼
[RequestIdMiddleware]      adds X-Request-ID to response
  │
  ▼
201 JSON response
```

---

## Request Flow — Token Refresh

```
POST /v1/auth/refresh
  │
  ▼
[ThrottleRequests]         throttle:5,1 (shared limit with /v1/auth/token by IP)
  │ exceeded → 429
  ▼
[RequestIdMiddleware]
  │
  ▼
[RefreshTokenRequest]      FormRequest validates: refresh_token (req, str)
  │ fails → 422
  ▼
[AuthController::refresh()]
  │
  ▼
[RefreshTokenUseCase::execute()]
  │
  └─ TokenGeneratorInterface::refresh(refreshToken)
       │
       ▼
      [JwtTokenAdapter::refresh()]
        ├─ decodeJwt(token, JWT_REFRESH_SECRET) → fails → InvalidTokenException
        ├─ check type === "refresh"             → fails → InvalidTokenException
        ├─ check exp > time()                   → fails → InvalidTokenException
        ├─ extract sub
        └─ issue(sub) → new TokenPair
  │
  ▼
[ApiResponse::success([...], 200)]
  │
  ▼
200 JSON response
```

---

## Request Flow — Protected Route (JwtAuthMiddleware)

```
Any request to /v1/media/* (or /docs/api.json when DOCS_PUBLIC=false)
  │
  ▼
[HandleCors]               (Foundation)
  │
  ▼
[RequestIdMiddleware]      (Foundation)
  │
  ▼
[auth.jwt] = JwtAuthMiddleware
  │
  ├─ Authorization header absent/malformed → AuthenticationException → 401 UNAUTHENTICATED
  │
  └─ TokenGeneratorInterface::validateAccess(token)
       │
       ▼
      [JwtTokenAdapter::validateAccess()]
        ├─ decodeJwt(token, JWT_SECRET) → fails → InvalidTokenException → 401 INVALID_TOKEN
        ├─ check type === "access"      → fails → InvalidTokenException
        └─ check exp > time()          → fails → InvalidTokenException
        └─ return sub (clientId)
  │
  └─ $request->attributes->set('auth_subject', $sub)
  │
  ▼
Controller → Use Case → Response
```

---

## JwtTokenAdapter Internal Architecture

```
JwtTokenAdapter
  │
  ├─ Properties (injected via constructor from config):
  │   string $accessSecret    ← JWT_SECRET
  │   string $refreshSecret   ← JWT_REFRESH_SECRET
  │   int    $accessTtlMin    ← JWT_TTL (minutes)
  │   int    $refreshTtlMin   ← JWT_REFRESH_TTL (minutes)
  │
  ├─ Constructor guard:
  │   fail-fast if $refreshSecret empty or equals $accessSecret
  │
  ├─ buildAccessJwt(subject): string
  │   Uses tymon/jwt-auth JWTManager with JWT_SECRET
  │   Injects custom claim: type = "access"
  │
  ├─ buildRefreshJwt(subject): string
  │   Implementation A: lcobusc/jwt-framework JWSBuilder with JWT_REFRESH_SECRET
  │   Implementation B (fallback): native HS256 via hash_hmac + base64url
  │   Claim: type = "refresh", exp = now + JWT_REFRESH_TTL×60
  │
  └─ decodeJwt(token, secret): array
      Split token on "." → [header, payload, sig]
      Verify: HMAC-SHA256(header.payload, secret) === base64url_decode(sig)
      Decode payload JSON → return claims array
      On any failure → throw InvalidTokenException
```

---

## Middleware Registration in bootstrap/app.php

```php
->withMiddleware(function (Middleware $middleware): void {
    // Foundation (already registered):
    $middleware->prepend(HandleCors::class);
    $middleware->append(RequestIdMiddleware::class);

    // Unit 2 addition — named alias for JwtAuthMiddleware:
    $middleware->alias([
        'auth.jwt' => JwtAuthMiddleware::class,
    ]);
})
```

Route update in `routes/api.php` — replaces `auth:api` stub:
```php
Route::middleware('auth.jwt')->group(function (): void {
    Route::post('media', ...);
    Route::get('media/{key}', ...)->where('key', '.+');
});
```

---

## DI Container Bindings (AppServiceProvider — Unit 2 additions)

```php
// Uncomment and activate in AppServiceProvider::register():

$this->app->bind(
    \App\Domain\Auth\Contract\TokenGeneratorInterface::class,
    \App\Infrastructure\Auth\Adapter\JwtTokenAdapter::class,
);

// JwtTokenAdapter receives config via constructor injection:
$this->app->when(\App\Infrastructure\Auth\Adapter\JwtTokenAdapter::class)
    ->needs('$accessSecret')
    ->give(fn () => config('jwt.secret'));

$this->app->when(\App\Infrastructure\Auth\Adapter\JwtTokenAdapter::class)
    ->needs('$refreshSecret')
    ->give(fn () => config('jwt.refresh_secret'));

$this->app->when(\App\Infrastructure\Auth\Adapter\JwtTokenAdapter::class)
    ->needs('$accessTtlMin')
    ->give(fn () => (int) config('jwt.ttl', 15));

$this->app->when(\App\Infrastructure\Auth\Adapter\JwtTokenAdapter::class)
    ->needs('$refreshTtlMin')
    ->give(fn () => (int) config('jwt.refresh_ttl', 10080));
```

---

## Configuration — `config/jwt.php` (tymon/jwt-auth publishes this)

Key values used by Unit 2:

| Config key | Env var | Default |
|---|---|---|
| `jwt.secret` | `JWT_SECRET` | — (required) |
| `jwt.refresh_secret` | `JWT_REFRESH_SECRET` | — (required, fail-fast if absent) |
| `jwt.ttl` | `JWT_TTL` | `15` (minutes) |
| `jwt.refresh_ttl` | `JWT_REFRESH_TTL` | `10080` (minutes = 7 days) |
| `jwt.algo` | — | `HS256` (hardcoded) |

---

## `.env.example` Addition

```
# JWT Refresh Secret — must be separate from JWT_SECRET (see BR-AUTH-10)
JWT_REFRESH_SECRET=<separate-random-64-char-string>
```
