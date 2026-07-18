# NFR Design Patterns — Unit 2: Authentication

## Pattern 1 — Dual-Secret JWT (SECURITY-07, BR-AUTH-02)

**Driver**: Refresh tokens presented as access tokens must be cryptographically rejected — not just claim-checked — because the system is stateless (no revocation database).

**Design**:
```
Access Token
  Header:  { "alg": "HS256", "typ": "JWT" }
  Payload: { "sub": CLIENT_ID, "type": "access", "iat": T, "exp": T+JWT_TTL×60 }
  Signed:  HMAC-SHA256(header.payload, JWT_SECRET)

Refresh Token
  Header:  { "alg": "HS256", "typ": "JWT" }
  Payload: { "sub": CLIENT_ID, "type": "refresh", "iat": T, "exp": T+JWT_REFRESH_TTL×60 }
  Signed:  HMAC-SHA256(header.payload, JWT_REFRESH_SECRET)
```

**Cross-use protection**:
```
Refresh token → Authorization: Bearer
  JwtAuthMiddleware verifies with JWT_SECRET
  → HMAC mismatch (different key) → InvalidTokenException → 401 INVALID_TOKEN
  No claim inspection needed; cryptographic failure occurs first

Access token → POST /v1/auth/refresh body
  JwtTokenAdapter::refresh() verifies with JWT_REFRESH_SECRET
  → HMAC mismatch → InvalidTokenException → 401 INVALID_TOKEN
```

**Fail-fast rule**: If `JWT_REFRESH_SECRET` is empty or equal to `JWT_SECRET`, `JwtTokenAdapter` constructor throws `\RuntimeException` at boot time.

---

## Pattern 2 — Timing-Safe Credential Verification (SECURITY-13)

**Driver**: Timing attacks can reveal whether a wrong `client_id` or `client_secret` was submitted by measuring response time differences.

**Design**:
```
1. Always execute BOTH comparisons regardless of client_id result
   (Do NOT short-circuit after client_id mismatch)

2. client_id comparison:
     hash_equals(env('APP_CLIENT_ID'), $input->clientId)
     → constant-time string comparison

3. client_secret comparison:
     password_verify($input->clientSecret, env('APP_CLIENT_SECRET'))
     → bcrypt inherently constant-time per input length bucket

4. If EITHER fails:
     throw InvalidCredentialsException
     (same exception, same message for both failures — no enumeration hint)
```

**Why `hash_equals` for client_id**: PHP's `===` operator short-circuits on the first mismatched byte. `hash_equals()` always compares the full string in constant time.

---

## Pattern 3 — Fail-Fast Configuration Guard (SECURITY-07)

**Driver**: A missing `JWT_REFRESH_SECRET` would silently fall back to an empty-string key, making all refresh tokens trivially forgeable.

**Design**:
```
JwtTokenAdapter::__construct()
  │
  ├─ $refreshSecret = config('jwt.refresh_secret', '')
  │
  ├─ if (empty($refreshSecret))
  │       throw new \RuntimeException('JWT_REFRESH_SECRET is not configured.')
  │
  ├─ if ($refreshSecret === config('jwt.secret', ''))
  │       throw new \RuntimeException('JWT_REFRESH_SECRET must differ from JWT_SECRET.')
  │
  └─ (pass) → adapter ready
```

This causes ECS task startup to fail visibly (container exit 1) rather than silently serving insecure tokens.

---

## Pattern 4 — Stateless Token Validation (Performance)

**Driver**: Token validation must add negligible latency to every protected request. No external service calls permitted on the hot path.

**Design**:
```
JwtAuthMiddleware::handle()
  │
  └─ JwtTokenAdapter::validateAccess(token)
       1. Base64url-decode header + payload   ← in-memory, ~0.1 ms
       2. HMAC-SHA256 verify with JWT_SECRET  ← in-memory, ~0.1 ms
       3. Check type claim = "access"         ← string compare, <0.01 ms
       4. Check exp > time()                  ← integer compare, <0.01 ms
       5. Return sub                          ← string return, <0.01 ms
       Total: ~0.2–0.5 ms per validated request
```

No database lookup. No Redis call. No network I/O. Validation is purely in-process.

---

## Pattern 5 — Brute-Force Rate Limiting (SECURITY-12)

**Driver**: Auth endpoints must be protected against credential stuffing; each attempt is slow (bcrypt) but rate limiting adds a second defence layer.

**Design**:
```
Route group: throttle:5,1  (5 requests per minute per IP)
  │
  ├─ Within limit → request proceeds normally
  │
  └─ Exceeded → Laravel ThrottleRequests throws TooManyRequestsHttpException
                 GlobalExceptionHandler maps → 429 TOO_MANY_REQUESTS
                 Response includes Retry-After header (Laravel built-in)

Storage: CACHE_DRIVER=array (in-memory per ECS task)
Trade-off: Per-task limit; multi-task deployments multiply the effective limit
Primary defence: bcrypt timing (~100ms per attempt = max 10 guesses/sec regardless of rate limit)
```

---

## Pattern 6 — Response Envelope Consistency (NFR-08)

**Driver**: All auth responses must use the same `{"success": true/false, "data": {...}}` envelope as every other API endpoint.

**Design**:
```
Success (201):
{
  "success": true,
  "data": {
    "access_token":  "eyJ...",
    "refresh_token": "eyJ...",
    "expires_in":    900,
    "token_type":    "Bearer"
  }
}

Failure (401):
{
  "success": false,
  "error": {
    "code":    "INVALID_CREDENTIALS",
    "message": "Invalid client credentials.",
    "details": {}
  }
}
```

`AuthController` uses `ApiResponse::success()` and `ApiResponse::error()` — no raw `response()->json()` calls in controller layer.
