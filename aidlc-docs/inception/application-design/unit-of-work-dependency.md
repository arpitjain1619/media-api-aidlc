# Unit of Work — Dependency Matrix

## Dependency Summary

| Unit | Depends On | Can Start When |
|---|---|---|
| Unit 1 — Foundation | Nothing | Immediately |
| Unit 2 — Authentication | Unit 1 (interfaces + scaffold) | Unit 1 interfaces defined |
| Unit 3 — Media | Unit 1 (interfaces + scaffold), Unit 2 (JWT middleware) | Unit 1 interfaces defined; Unit 2 JWT middleware complete for integration tests |

---

## Dependency Detail

### Unit 1 → Unit 2

Unit 2 requires from Unit 1:
- `TokenGeneratorInterface` contract defined (empty interface is sufficient)
- Laravel project scaffold and DI container initialised
- `AppServiceProvider` stub present (Unit 2 adds its binding)
- `routes/api.php` `/v1` route group present
- `GlobalExceptionHandler` and `ApiResponse` in place (Unit 2 controllers use these)
- Docker Compose running (required for integration tests)

Unit 2 does NOT need from Unit 1:
- Docker/LocalStack fully working (auth integration tests use the app container only, no S3)
- `UploadStorageInterface`, `DownloadStorageInterface`, `FileValidatorInterface`

### Unit 1 → Unit 3

Unit 3 requires from Unit 1:
- `UploadStorageInterface`, `DownloadStorageInterface`, `FileValidatorInterface` contracts defined
- Laravel scaffold, DI container, `AppServiceProvider` stub
- `routes/api.php` `/v1` route group
- `GlobalExceptionHandler` and `ApiResponse`
- LocalStack S3 fully running (required for upload/download integration tests)
- `config/media.php` (MIME allowlist, size limits)

### Unit 2 → Unit 3

Unit 3 requires from Unit 2:
- `JwtAuthMiddleware` complete and registered (Unit 3's routes are protected)
- `JwtAuthMiddleware` needed only for integration tests; Unit 3 use cases and adapters can be developed independently of Unit 2

---

## Sequencing Diagram

```
Timeline:

Unit 1  [===Foundation: scaffold + interfaces + Docker===]
                                         |
                                         v interfaces defined
Unit 2                         [===Auth: VOs + use cases + JWT adapter===]
                                         |
                                         v interfaces defined (LocalStack for Unit 3)
Unit 3                         [===Media: VOs + use cases + S3 adapter===]
                                                             |
                                                             v JwtMiddleware complete
                                                 [Integration tests for Unit 3]
```

**Notes:**
- Unit 2 and Unit 3 can be developed **concurrently** once Unit 1's interfaces are defined
- Unit 3 integration tests (protected endpoints) require Unit 2's `JwtAuthMiddleware` to be complete
- Unit 3 unit tests (VOs, use cases, validator, S3 adapter with mocked AWS SDK) can run before Unit 2 is complete

---

## Interface Ownership

| Interface | Defined In | Implemented In |
|---|---|---|
| `TokenGeneratorInterface` | Unit 1 (stub) / Unit 2 (final) | Unit 2 (`JwtTokenAdapter`) |
| `UploadStorageInterface` | Unit 1 (stub) / Unit 3 (final) | Unit 3 (`S3StorageAdapter`) |
| `DownloadStorageInterface` | Unit 1 (stub) / Unit 3 (final) | Unit 3 (`S3StorageAdapter`) |
| `FileValidatorInterface` | Unit 1 (stub) / Unit 3 (final) | Unit 3 (`MimeTypeValidator`) |

---

## Risk Matrix

| Risk | Affected Units | Mitigation |
|---|---|---|
| LocalStack S3 startup fails | Unit 1, Unit 3 | Bootstrap script with health check; `depends_on` in docker-compose |
| PHP-FPM memory/upload limits for 5 GB videos | Unit 3 | Custom PHP-FPM config in Docker; streaming (no in-memory buffering) |
| `tymon/jwt-auth` refresh token rotation | Unit 2 | Pin to compatible version; test rotation explicitly |
| `finfo` MIME detection unreliable for edge cases | Unit 3 | PBT invariant test (PBT-03) ensures allowlist enforced for all generated inputs |
| Overlapping development breaks interfaces | Unit 2, Unit 3 | Interfaces locked in Unit 1 before Unit 2/3 begin; no interface changes without updating both consumers |
