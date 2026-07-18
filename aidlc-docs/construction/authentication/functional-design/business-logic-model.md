# Business Logic Model — Unit 2: Authentication

## Design Decisions (from Q&A)
| Decision | Answer | Implication |
|---|---|---|
| Q1 — Token issuance status | B — `201 Created` | `POST /v1/auth/token` returns 201; `POST /v1/auth/refresh` returns 200 |
| Q2 — Token type discrimination | B — Separate JWT secrets | Access token signed with `JWT_SECRET`; refresh token signed with `JWT_REFRESH_SECRET` |
| Q3 — Auth failure log level | B — `error` | Consistent with GlobalExceptionHandler; all caught exceptions logged at `error` |

---

## Use Case: IssueTokenUseCase

**Trigger**: `POST /v1/auth/token`

**Orchestration flow**:
```
AuthController (HTTP layer)
  │  receives: { client_id: string, client_secret: string }
  │  validated by: IssueTokenRequest (non-empty, max 255)
  ▼
IssueTokenUseCase::execute(IssueTokenCommand)
  │
  ├─ Step 1: Build ClientCredentials VO
  │    ClientCredentials::__construct(clientId, clientSecret)
  │    → throws \InvalidArgumentException if either field is empty
  │      (caught in controller as validation error)
  │
  ├─ Step 2: Verify client_id
  │    strcmp($credentials->clientId, env('APP_CLIENT_ID'))
  │    → mismatch → throw InvalidCredentialsException
  │
  ├─ Step 3: Verify client_secret (bcrypt)
  │    password_verify($credentials->clientSecret, env('APP_CLIENT_SECRET'))
  │    → false → throw InvalidCredentialsException
  │    Note: MUST NOT reveal which field (id vs secret) failed
  │
  ├─ Step 4: Issue token pair
  │    TokenGeneratorInterface::issue($credentials->clientId)
  │    → returns TokenPair { AccessToken, RefreshToken }
  │
  └─ Step 5: Map to output DTO
       TokenPairResult {
         accessToken:  $tokenPair->accessToken->token,
         refreshToken: $tokenPair->refreshToken->token,
         expiresIn:    JWT_TTL_MINUTES × 60  (seconds),
         tokenType:    "Bearer"
       }
       → return TokenPairResult

AuthController
  └─► ApiResponse::success([...tokenPairResult fields...], 201)
```

**Input**: `IssueTokenCommand { string $clientId, string $clientSecret }`
**Output**: `TokenPairResult { string $accessToken, string $refreshToken, int $expiresIn, string $tokenType }`
**Errors**:
- `InvalidCredentialsException` → 401 `INVALID_CREDENTIALS`
- Laravel `ValidationException` → 422 `VALIDATION_ERROR`

---

## Use Case: RefreshTokenUseCase

**Trigger**: `POST /v1/auth/refresh`

**Orchestration flow**:
```
AuthController (HTTP layer)
  │  receives: { refresh_token: string }
  │  validated by: RefreshTokenRequest (non-empty)
  ▼
RefreshTokenUseCase::execute(RefreshTokenCommand)
  │
  └─ Step 1: Refresh token via adapter
       TokenGeneratorInterface::refresh($command->refreshToken)
       ├─ Validates signature using JWT_REFRESH_SECRET
       ├─ Verifies "type" claim = "refresh"
       ├─ Verifies token not expired
       ├─ Extracts "sub" claim
       ├─ Issues new TokenPair via issue($sub)
       └─ Invalid/expired → throw InvalidTokenException

  └─ Step 2: Map to output DTO (same as IssueTokenUseCase)
       → return TokenPairResult

AuthController
  └─► ApiResponse::success([...tokenPairResult fields...], 200)
```

**Input**: `RefreshTokenCommand { string $refreshToken }`
**Output**: `TokenPairResult`
**Errors**: `InvalidTokenException` → 401 `INVALID_TOKEN`

---

## Adapter: JwtTokenAdapter

Implements `TokenGeneratorInterface`. Wraps `tymon/jwt-auth` for access tokens and uses
`lcobusc/jwt-framework` (bundled with tymon v2.x) directly for refresh tokens with a separate signing key.

### `issue(string $subject): TokenPair`

```
1. Compute access token:
     Sign with JWT_SECRET
     Claims: { sub: $subject, type: "access", iat: now, exp: now + JWT_TTL_MINUTES×60 }
     → string $accessTokenStr

2. Compute refresh token:
     Sign with JWT_REFRESH_SECRET
     Claims: { sub: $subject, type: "refresh", iat: now, exp: now + JWT_REFRESH_TTL_MINUTES×60 }
     → string $refreshTokenStr

3. Construct and return:
     AccessToken { token: $accessTokenStr, expiresAt: now + JWT_TTL_MINUTES×60 }
     RefreshToken { token: $refreshTokenStr, expiresAt: now + JWT_REFRESH_TTL_MINUTES×60 }
     TokenPair { $accessToken, $refreshToken }
```

### `validateAccess(string $token): string`

```
1. Verify JWT signature using JWT_SECRET
     → signature failure → throw InvalidTokenException("Token signature invalid.")

2. Check claims:
     type === "access"
     → type mismatch → throw InvalidTokenException("Token type is not access.")

     exp > now
     → expired → throw InvalidTokenException("Token has expired.")

3. Return sub claim (the clientId)
```

### `refresh(string $refreshToken): TokenPair`

```
1. Verify JWT signature using JWT_REFRESH_SECRET
     → signature failure → throw InvalidTokenException("Refresh token signature invalid.")

2. Check claims:
     type === "refresh"
     → type mismatch → throw InvalidTokenException("Token type is not refresh.")

     exp > now
     → expired → throw InvalidTokenException("Refresh token has expired.")

3. Extract sub claim

4. Call issue($sub) → return new TokenPair
```

---

## Middleware: JwtAuthMiddleware

**Applies to**: All routes in the `auth:api` middleware group (POST /v1/media, GET /v1/media/{key}, GET /docs/api.json when DOCS_PUBLIC=false)

```
handle(Request $request, Closure $next): Response
  │
  ├─ Step 1: Extract Authorization header
  │    header = $request->header('Authorization')
  │    → absent or not starting with "Bearer " → throw AuthenticationException
  │
  ├─ Step 2: Extract token string
  │    token = substr(header, 7)  [strip "Bearer "]
  │    → empty after strip → throw AuthenticationException
  │
  ├─ Step 3: Validate access token
  │    subject = TokenGeneratorInterface::validateAccess(token)
  │    → InvalidTokenException → propagates → 401 INVALID_TOKEN
  │    → AuthenticationException → propagates → 401 UNAUTHENTICATED
  │
  ├─ Step 4: Store subject on request
  │    $request->attributes->set('auth_subject', $subject)
  │
  └─ Step 5: Proceed
       return $next($request)
```

---

## Controller: AuthController

```
token(IssueTokenRequest $request): JsonResponse
  → calls IssueTokenUseCase::execute(IssueTokenCommand)
  → returns ApiResponse::success([token fields], 201)

refresh(RefreshTokenRequest $request): JsonResponse
  → calls RefreshTokenUseCase::execute(RefreshTokenCommand)
  → returns ApiResponse::success([token fields], 200)
```

---

## JWT Payload Structures

### Access Token Payload
```json
{
  "sub": "APP_CLIENT_ID_VALUE",
  "type": "access",
  "iat": 1749123456,
  "exp": 1749124356
}
```
Signed with `JWT_SECRET` (HS256).

### Refresh Token Payload
```json
{
  "sub": "APP_CLIENT_ID_VALUE",
  "type": "refresh",
  "iat": 1749123456,
  "exp": 1749727456
}
```
Signed with `JWT_REFRESH_SECRET` (HS256). Cross-use impossible: wrong secret → signature verification fails.

---

## Error Handling Summary

| Error scenario | Exception thrown | HTTP | Code |
|---|---|---|---|
| Empty client_id or secret in request | `ValidationException` | 422 | `VALIDATION_ERROR` |
| client_id mismatch | `InvalidCredentialsException` | 401 | `INVALID_CREDENTIALS` |
| client_secret bcrypt mismatch | `InvalidCredentialsException` | 401 | `INVALID_CREDENTIALS` |
| Missing / malformed Authorization header | `AuthenticationException` | 401 | `UNAUTHENTICATED` |
| Invalid / expired access token (middleware) | `InvalidTokenException` | 401 | `INVALID_TOKEN` |
| Invalid / expired refresh token | `InvalidTokenException` | 401 | `INVALID_TOKEN` |
| Refresh token used as access token | `InvalidTokenException` (wrong secret) | 401 | `INVALID_TOKEN` |
| Access token used as refresh token | `InvalidTokenException` (wrong secret) | 401 | `INVALID_TOKEN` |
| Rate limit exceeded | `TooManyRequestsHttpException` | 429 | `TOO_MANY_REQUESTS` |

All exceptions delegated to `GlobalExceptionHandler`. Auth failures logged at `error` level (Q3=B).
