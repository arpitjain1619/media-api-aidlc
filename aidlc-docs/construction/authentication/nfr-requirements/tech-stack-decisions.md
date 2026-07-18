# Tech Stack Decisions — Unit 2: Authentication

## No New Packages Required

All packages needed for Authentication are already declared in `composer.json` (Foundation):

| Package | Version | Role in Unit 2 |
|---|---|---|
| `laravel/framework` | `^13.0` | `FormRequest`, `ThrottleRequests`, `AuthenticationException`, DI container |
| `tymon/jwt-auth` | `^2.1` | HS256 JWT signing/verification for **access tokens** via `JWTManager` |
| `ramsey/uuid` | `^4.7` | Not used by Auth unit directly |

## JWT Implementation Strategy (Q2=B — Separate Secrets)

`tymon/jwt-auth` v2.x bundles `lcobusc/jwt-framework` as a transitive dependency. The library provides a full JWS (JSON Web Signature) API.

| Token type | Implementation | Signing key |
|---|---|---|
| **Access token** | `tymon/jwt-auth` `JWTManager::encode()` with custom `type: access` claim | `JWT_SECRET` (env) |
| **Refresh token** | `lcobusc/jwt-framework` `JWSBuilder` directly (same package, separate key config) | `JWT_REFRESH_SECRET` (env) |

**Alternative (simpler)**: If `lcobusc/jwt-framework` API proves brittle across versions, the `JwtTokenAdapter` can implement HS256 signing natively using PHP's built-in `hash_hmac('sha256', ...)` with base64url encoding. This is a standard, well-understood approach requiring zero additional dependencies.

The code generation phase will select the final approach based on the installed `lcobusc/jwt-framework` version available via `tymon/jwt-auth ^2.1`. The functional contract (`issue` / `validateAccess` / `refresh`) is unaffected by which approach is used.

## Algorithm

| Property | Value |
|---|---|
| Signing algorithm | HS256 (HMAC-SHA256) |
| Key length recommendation | ≥ 32 bytes (256 bits) for `JWT_SECRET` and `JWT_REFRESH_SECRET` |
| Key format | Raw string (env var); no PEM/X.509 required for HS256 |

## Laravel Auth Guard Alias

`JwtAuthMiddleware` is registered as a named middleware alias (`auth.jwt`) in `bootstrap/app.php`. The route group uses `middleware('auth.jwt')` rather than `auth:api` to avoid coupling to Laravel's Guard system (which assumes a user database).

```php
// bootstrap/app.php — added in Unit 2
->withMiddleware(function (Middleware $middleware): void {
    $middleware->alias(['auth.jwt' => JwtAuthMiddleware::class]);
})
```

Routes previously using `auth:api` stub are updated to `auth.jwt`.

## New Environment Variables

| Variable | Purpose | Example |
|---|---|---|
| `JWT_REFRESH_SECRET` | Signing key for refresh tokens (HS256) | `<separate-64-char-random-string>` |

Added to:
- `.env.example`
- SSM Parameter Store (`/media-api/prod/JWT_REFRESH_SECRET` as `SecureString`)
- ECS task definition `secrets` block

## Throttle Driver

| Property | Value |
|---|---|
| Driver | `array` (in-memory, per ECS task) |
| Storage | No Redis/Memcached required |
| Trade-off | Per-task counter; accepted (primary defence is bcrypt timing, not rate limit alone) |
| Config | `CACHE_DRIVER=array` in `.env` (no cache service in `docker-compose.yml`) |
