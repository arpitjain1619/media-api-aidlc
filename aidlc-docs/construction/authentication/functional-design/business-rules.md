# Business Rules — Unit 2: Authentication

## BR-AUTH-01 — Credential Verification Rules

- The `client_id` field MUST be compared against the `APP_CLIENT_ID` environment variable using an exact string equality check
- The `client_secret` field MUST be compared against the `APP_CLIENT_SECRET` environment variable using `password_verify()` (bcrypt hash comparison)
- `APP_CLIENT_SECRET` MUST be stored as a bcrypt hash (not plain text) — `password_hash($plainSecret, PASSWORD_BCRYPT)` is used to generate it
- If either the `client_id` or `client_secret` comparison fails, MUST throw `InvalidCredentialsException`
- The error response MUST NOT indicate which field (id or secret) was incorrect — both failures produce the same `INVALID_CREDENTIALS` error code (prevents enumeration)
- Credential values (client_id, client_secret) MUST NOT appear in any log entry

## BR-AUTH-02 — JWT Token Type Discrimination (Q2=B)

- Access tokens MUST be signed using `JWT_SECRET` environment variable (HS256)
- Refresh tokens MUST be signed using `JWT_REFRESH_SECRET` environment variable (HS256) — a separate secret
- Both token types MUST include a `"type"` claim: `"access"` for access tokens, `"refresh"` for refresh tokens
- `JwtAuthMiddleware` MUST verify tokens using only `JWT_SECRET`; any refresh token presented as a Bearer will fail signature verification and be rejected with `InvalidTokenException`
- The refresh endpoint MUST verify tokens using only `JWT_REFRESH_SECRET`; any access token presented as a refresh token will fail signature verification and be rejected with `InvalidTokenException`
- Token cross-use is therefore cryptographically impossible, not just claim-checked

## BR-AUTH-03 — Token Lifetime Rules

- Access token TTL: `JWT_TTL` environment variable, in minutes; default 15 minutes
- Refresh token TTL: `JWT_REFRESH_TTL` environment variable, in minutes; default 10080 minutes (7 days)
- The `expires_in` field in the response MUST equal the access token TTL converted to **seconds** (`JWT_TTL × 60`)
- An expired token of either type MUST throw `InvalidTokenException` — expiry check is mandatory
- There is no token revocation or blacklist mechanism (no database); clients with compromised tokens must wait for natural expiry

## BR-AUTH-04 — Brute-Force Throttle Rules (SECURITY-12)

- Both `POST /v1/auth/token` and `POST /v1/auth/refresh` MUST have rate limiting applied
- Limit: 5 requests per minute per source IP
- Implementation: Laravel's `ThrottleRequests` middleware with `throttle:5,1`
- When exceeded: Laravel throws `TooManyRequestsHttpException` → `GlobalExceptionHandler` maps to 429 `TOO_MANY_REQUESTS`
- The throttle applies at the route group level — both endpoints share the same limit counter per IP

## BR-AUTH-05 — JWT Claims Requirements

The JWT payload for access tokens MUST contain:
- `sub` (string): subject = `APP_CLIENT_ID` value (the client's identity)
- `type` (string): `"access"`
- `iat` (int): Unix timestamp of token issuance
- `exp` (int): Unix timestamp of expiry (`iat + JWT_TTL × 60`)

The JWT payload for refresh tokens MUST contain:
- `sub` (string): same as access token — `APP_CLIENT_ID`
- `type` (string): `"refresh"`
- `iat` (int): Unix timestamp of token issuance
- `exp` (int): Unix timestamp of expiry (`iat + JWT_REFRESH_TTL × 60`)

No additional claims (roles, permissions, scopes) are included — the system has a single client identity.

## BR-AUTH-06 — Authorization Header Format

- `JwtAuthMiddleware` accepts the `Authorization: Bearer {token}` header only
- The `Bearer ` prefix comparison MUST be case-insensitive
- If the `Authorization` header is absent, empty, or does not contain a bearer token: MUST throw `AuthenticationException` → 401 `UNAUTHENTICATED`
- If the token is present but invalid (wrong signature, expired, wrong type): MUST throw `InvalidTokenException` → 401 `INVALID_TOKEN`
- The `auth:api` guard alias in Laravel routes maps to `JwtAuthMiddleware`

## BR-AUTH-07 — Auth Failure Logging (Q3=B)

- `InvalidCredentialsException` MUST be logged at `error` level
- `InvalidTokenException` MUST be logged at `error` level
- All logging is handled by `GlobalExceptionHandler` (logs `exception_class` only)
- Credential values, token strings, and client identifiers MUST NOT be included in any log entry
- Log entry shape: `{ "message": "Exception caught", "context": { "request_id": "...", "exception_class": "InvalidCredentialsException" }, "level_name": "ERROR" }`

## BR-AUTH-08 — Request Validation Rules

`POST /v1/auth/token` request body MUST contain:
- `client_id`: required, string, max 255 characters, not empty
- `client_secret`: required, string, max 255 characters, not empty

`POST /v1/auth/refresh` request body MUST contain:
- `refresh_token`: required, string, not empty

Both accept `application/json` content type. Laravel `FormRequest` validation is used; `ValidationException` on failure → 422 `VALIDATION_ERROR`.

## BR-AUTH-09 — Response Format Rules

`POST /v1/auth/token` success (`201 Created`):
```json
{
  "success": true,
  "data": {
    "access_token":  "<JWT signed with JWT_SECRET>",
    "refresh_token": "<JWT signed with JWT_REFRESH_SECRET>",
    "expires_in":    900,
    "token_type":    "Bearer"
  }
}
```

`POST /v1/auth/refresh` success (`200 OK`):
```json
{
  "success": true,
  "data": {
    "access_token":  "<new JWT>",
    "refresh_token": "<new JWT>",
    "expires_in":    900,
    "token_type":    "Bearer"
  }
}
```

Both failure responses follow the standard error envelope (handled by `GlobalExceptionHandler`).

## BR-AUTH-10 — New Environment Variable Required (Q2=B)

- `JWT_REFRESH_SECRET` MUST be added to `.env.example` and all environment documentation
- It MUST be a separate, independent secret from `JWT_SECRET` (different random string)
- Both MUST be stored as SSM Parameter Store `SecureString` parameters in production
- If `JWT_REFRESH_SECRET` is not set, the adapter MUST throw a `\RuntimeException` at construction time (fail-fast)
