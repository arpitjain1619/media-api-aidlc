# Functional Design Plan — Unit 2: Authentication

## Unit Context

**Unit**: Authentication
**Purpose**: JWT token issuance + refresh; `JwtAuthMiddleware` for protected routes; brute-force throttle on auth endpoints
**Depends on**: Unit 1 (`TokenGeneratorInterface`, `ClientCredentials`, `AccessToken`, `RefreshToken`, `TokenPair`, all exceptions)
**Requirements**: FR-01, SECURITY-05, SECURITY-08, SECURITY-12

## Artifacts to Produce
- [x] `aidlc-docs/construction/authentication/functional-design/business-logic-model.md`
- [x] `aidlc-docs/construction/authentication/functional-design/business-rules.md`
- [x] `aidlc-docs/construction/authentication/functional-design/domain-entities.md`

---

## Clarifying Questions

### Question 1 — Token Issuance HTTP Status
`POST /v1/auth/token` issues a new token pair. What HTTP status should a successful response return?

A) **200 OK** — Standard for auth endpoints that return a token (most OAuth2 implementations use 200)

B) **201 Created** — Signals that a new resource (the token) was created

[Answer]: 

---

### Question 2 — Access vs Refresh Token Discrimination
Since there is no database for token revocation, the JwtAuthMiddleware must be able to reject a refresh token if someone presents it as a Bearer access token (and vice versa). How should the JWT payload distinguish the two token types?

A) **Custom `type` claim in JWT payload** — Access token carries `"type": "access"`, refresh token carries `"type": "refresh"`. Middleware rejects any Bearer token where `type !== "access"`. Refresh endpoint rejects any token where `type !== "refresh"`. Simple and explicit.

B) **Separate JWT secrets for access vs refresh** — Access token signed with `JWT_SECRET`, refresh token signed with a separate `JWT_REFRESH_SECRET`. Attempting to use a refresh token as a Bearer fails signature verification. Requires a second env var.

C) **TTL only — no type discrimination** — Rely solely on different TTLs (`JWT_TTL=15` vs `JWT_REFRESH_TTL=10080`). A refresh token presented as a Bearer would be accepted as long as it is unexpired. Simpler but weaker.

[Answer]: 

---

### Question 3 — Log Level for Authentication Failures
`InvalidCredentialsException` (wrong client_id/secret) is thrown during normal brute-force attempts — it is a routine adversarial event, not an unexpected server failure. At what level should authentication failures be logged?

A) **`warning`** — Expected adversarial event; keeps `error` level reserved for unexpected server failures. Aligns with common security practice (auth failures at `warning`, system failures at `error`).

B) **`error`** — Log everything at `error` to ensure no auth failure is missed in alerting pipelines. Consistent with GlobalExceptionHandler's existing `error`-level logging for all exceptions.

[Answer]: 
