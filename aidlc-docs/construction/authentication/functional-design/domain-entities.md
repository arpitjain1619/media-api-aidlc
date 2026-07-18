# Domain Entities & Components — Unit 2: Authentication

> Domain VOs and exceptions (AccessToken, RefreshToken, TokenPair, ClientCredentials,
> InvalidCredentialsException, InvalidTokenException) were defined in Unit 1.
> Unit 2 implements `TokenGeneratorInterface` and adds the Application and Infrastructure layers.

---

## Application Layer

### `IssueTokenCommand` (readonly class)
```
namespace App\Application\Auth\DTO

IssueTokenCommand {
  + string $clientId
  + string $clientSecret
}
```
Simple input DTO — no validation logic; validation is in `IssueTokenRequest` (Laravel Form Request).

---

### `RefreshTokenCommand` (readonly class)
```
namespace App\Application\Auth\DTO

RefreshTokenCommand {
  + string $refreshToken
}
```

---

### `TokenPairResult` (readonly class)
```
namespace App\Application\Auth\DTO

TokenPairResult {
  + string $accessToken   // raw JWT string
  + string $refreshToken  // raw JWT string
  + int $expiresIn        // access token TTL in seconds
  + string $tokenType     // always "Bearer"
}
```

---

### `IssueTokenUseCase`
```
namespace App\Application\Auth\UseCase

IssueTokenUseCase {
  - TokenGeneratorInterface $tokenGenerator
  - string $configuredClientId     // from env('APP_CLIENT_ID')
  - string $configuredClientSecret // from env('APP_CLIENT_SECRET') — bcrypt hash

  + execute(IssueTokenCommand): TokenPairResult
      1. Build ClientCredentials VO (validates non-empty)
      2. Exact-match clientId against $configuredClientId
         → mismatch → throw InvalidCredentialsException
      3. password_verify(clientSecret, $configuredClientSecret)
         → false → throw InvalidCredentialsException
      4. $pair = $tokenGenerator->issue($credentials->clientId)
      5. return new TokenPairResult(
           accessToken:  $pair->accessToken->token,
           refreshToken: $pair->refreshToken->token,
           expiresIn:    (int)(env('JWT_TTL', 15) * 60),
           tokenType:    'Bearer'
         )
}
```
**Dependency injection**: `APP_CLIENT_ID` and `APP_CLIENT_SECRET` injected via constructor from `config('auth.client_id')` and `config('auth.client_secret')`.

---

### `RefreshTokenUseCase`
```
namespace App\Application\Auth\UseCase

RefreshTokenUseCase {
  - TokenGeneratorInterface $tokenGenerator

  + execute(RefreshTokenCommand): TokenPairResult
      1. $pair = $tokenGenerator->refresh($command->refreshToken)
         → InvalidTokenException propagates
      2. return new TokenPairResult(
           accessToken:  $pair->accessToken->token,
           refreshToken: $pair->refreshToken->token,
           expiresIn:    (int)(env('JWT_TTL', 15) * 60),
           tokenType:    'Bearer'
         )
}
```

---

## Infrastructure Layer

### `JwtTokenAdapter` (implements `TokenGeneratorInterface`)
```
namespace App\Infrastructure\Auth\Adapter

JwtTokenAdapter {
  - string $accessSecret      // JWT_SECRET
  - string $refreshSecret     // JWT_REFRESH_SECRET
  - int $accessTtlMinutes     // JWT_TTL (default 15)
  - int $refreshTtlMinutes    // JWT_REFRESH_TTL (default 10080)

  + issue(string $subject): TokenPair
      Access token: signed with $accessSecret, claims { sub, type:"access", iat, exp }
      Refresh token: signed with $refreshSecret, claims { sub, type:"refresh", iat, exp }
      Returns TokenPair { AccessToken, RefreshToken }

  + validateAccess(string $token): string
      1. Verify signature using $accessSecret → InvalidTokenException on failure
      2. Check payload.type === "access" → InvalidTokenException if mismatch
      3. Check payload.exp > now → InvalidTokenException if expired
      4. Return payload.sub

  + refresh(string $refreshToken): TokenPair
      1. Verify signature using $refreshSecret → InvalidTokenException on failure
      2. Check payload.type === "refresh" → InvalidTokenException if mismatch
      3. Check payload.exp > now → InvalidTokenException if expired
      4. Extract payload.sub
      5. Return issue($sub) — issues fresh access + refresh pair

  - buildAccessJwt(string $subject): string
      Uses tymon/jwt-auth manager to generate HS256 JWT with JWT_SECRET
      Custom claims: { type: "access" }

  - buildRefreshJwt(string $subject): string
      Uses lcobusc/jwt-framework JWSFactory directly with JWT_REFRESH_SECRET
      HS256 algorithm, custom claims: { type: "refresh" }
      (tymon/jwt-auth does not natively support a second signing key)

  - decodeJwt(string $token, string $secret): array
      Decodes JWT header+payload, verifies HMAC-SHA256 signature with $secret
      Returns decoded claims array
      Throws InvalidTokenException on any decode/verify failure
}
```

**Constructor fail-fast rule (BR-AUTH-10)**:
If `JWT_REFRESH_SECRET` is empty, throw `\RuntimeException('JWT_REFRESH_SECRET is not configured.')` at construction time.

---

### `AuthController`
```
namespace App\Infrastructure\Foundation\Http\Controller

AuthController {
  - IssueTokenUseCase $issueTokenUseCase
  - RefreshTokenUseCase $refreshTokenUseCase

  + token(IssueTokenRequest $request): JsonResponse
      command = new IssueTokenCommand(
          clientId:     $request->validated('client_id'),
          clientSecret: $request->validated('client_secret')
      )
      result = $issueTokenUseCase->execute($command)
      return ApiResponse::success([
          'access_token'  => $result->accessToken,
          'refresh_token' => $result->refreshToken,
          'expires_in'    => $result->expiresIn,
          'token_type'    => $result->tokenType,
      ], 201)

  + refresh(RefreshTokenRequest $request): JsonResponse
      command = new RefreshTokenCommand($request->validated('refresh_token'))
      result = $refreshTokenUseCase->execute($command)
      return ApiResponse::success([...], 200)
}
```

---

### `IssueTokenRequest` (Laravel Form Request)
```
namespace App\Infrastructure\Auth\Http\Request

IssueTokenRequest extends FormRequest {
  authorize(): true

  rules(): [
    'client_id':     ['required', 'string', 'max:255'],
    'client_secret': ['required', 'string', 'max:255'],
  ]
}
```

---

### `RefreshTokenRequest` (Laravel Form Request)
```
namespace App\Infrastructure\Auth\Http\Request

RefreshTokenRequest extends FormRequest {
  authorize(): true

  rules(): [
    'refresh_token': ['required', 'string'],
  ]
}
```

---

### `JwtAuthMiddleware`
```
namespace App\Infrastructure\Auth\Http\Middleware

JwtAuthMiddleware {
  - TokenGeneratorInterface $tokenGenerator

  + handle(Request $request, Closure $next): Response
      1. header = $request->header('Authorization', '')
      2. if !str_starts_with(strtolower(header), 'bearer ')
            throw new AuthenticationException()

      3. token = trim(substr(header, 7))
         if empty(token) → throw new AuthenticationException()

      4. subject = $tokenGenerator->validateAccess(token)
         → InvalidTokenException propagates to GlobalExceptionHandler → 401 INVALID_TOKEN

      5. $request->attributes->set('auth_subject', $subject)

      6. return $next($request)
}
```

---

## Authentication Configuration (`config/auth.php` — additions)

Unit 2 adds an `auth` config key for client credentials (read from env — never hardcoded):
```php
'client_id'     => env('APP_CLIENT_ID'),
'client_secret' => env('APP_CLIENT_SECRET'),
```

And new JWT keys in the `jwt` config section (or `config/jwt.php` from `tymon/jwt-auth`):
```php
'secret'         => env('JWT_SECRET'),
'refresh_secret' => env('JWT_REFRESH_SECRET'),      // new — Q2=B
'ttl'            => (int) env('JWT_TTL', 15),
'refresh_ttl'    => (int) env('JWT_REFRESH_TTL', 10080),
```

---

## AppServiceProvider — Bindings Added by Unit 2

Uncomments and activates the previously-stubbed `TokenGeneratorInterface` binding:
```php
$this->app->bind(
    \App\Domain\Auth\Contract\TokenGeneratorInterface::class,
    \App\Infrastructure\Auth\Adapter\JwtTokenAdapter::class,
);
```

`JwtTokenAdapter` is instantiated by the container and receives `JWT_SECRET`, `JWT_REFRESH_SECRET`, `JWT_TTL`, `JWT_REFRESH_TTL` from `config()` via its constructor.

---

## Route Changes

Unit 2 replaces the 501 stubs in `routes/api.php`:
```php
Route::prefix('auth')->middleware('throttle:5,1')->group(function () {
    Route::post('token',   [AuthController::class, 'token']);
    Route::post('refresh', [AuthController::class, 'refresh']);
});
```

And registers `JwtAuthMiddleware` as the `auth:api` guard alias in `bootstrap/app.php` (or via a custom guard binding in `config/auth.php`).
