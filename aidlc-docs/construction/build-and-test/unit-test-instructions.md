# Unit Test Instructions

## Overview

| Suite | Files | Tests |
|---|---|---|
| Foundation | ApiResponseTest, ApiResponsePropertyTest, RequestIdMiddlewareTest, GlobalExceptionHandlerTest | 21 |
| Authentication | JwtTokenAdapterTest, JwtTokenAdapterPropertyTest, IssueTokenUseCaseTest, RefreshTokenUseCaseTest, JwtAuthMiddlewareTest | 20 |
| Media | MimeTypeValidatorTest, MimeTypeValidatorPropertyTest, S3StorageAdapterTest, UploadMediaUseCaseTest, DownloadMediaUseCaseTest | 18 |
| **Total** | **14 files** | **59 tests** |

PBT tests (eris): ApiResponsePropertyTest (4), JwtTokenAdapterPropertyTest (2), MimeTypeValidatorPropertyTest (1) = **7 property-based tests**.

---

## Run All Unit Tests

```bash
# Option A — locally (requires PHP 8.4)
vendor/bin/phpunit --testsuite=Unit

# Option B — inside the container
docker compose exec app vendor/bin/phpunit --testsuite=Unit
```

---

## Run by Unit

```bash
# Unit 1 — Foundation
vendor/bin/phpunit tests/Unit/Foundation/

# Unit 2 — Authentication
vendor/bin/phpunit tests/Unit/Auth/

# Unit 3 — Media
vendor/bin/phpunit tests/Unit/Media/
```

---

## Run a Single File

```bash
vendor/bin/phpunit tests/Unit/Auth/Adapter/JwtTokenAdapterTest.php
```

---

## Coverage Report (optional)

```bash
# Requires Xdebug or PCOV extension
XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-html coverage/

# View: open coverage/index.html in a browser
```

---

## phpunit.xml Configuration

Ensure `phpunit.xml` (or `phpunit.xml.dist`) defines a `Unit` testsuite pointing at `tests/Unit/`:

```xml
<testsuites>
    <testsuite name="Unit">
        <directory>tests/Unit</directory>
    </testsuite>
    <testsuite name="Integration">
        <directory>tests/Integration</directory>
    </testsuite>
</testsuites>
```

---

## Expected PBT Behaviour

`giorgiosironi/eris` runs each property multiple times (default 100 iterations). On first run, PBT tests are slower than regular tests. This is expected.

If a property fails, eris shrinks the failing input and reports the minimal counterexample:
```
Falsified after 12 attempts with "some-input"
Smallest shrunk value: ""
```

---

## Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| `Class 'Eris\TestTrait' not found` | `giorgiosironi/eris` not installed | Run `composer install` |
| `RuntimeException: JWT_REFRESH_SECRET is not configured` | `.env` missing `JWT_REFRESH_SECRET` | Copy `.env.example`, set all JWT values |
| `config() returns null` | Tests calling `config()` without Laravel bootstrap | Add `bootstrap/app.php` to `phpunit.xml` `bootstrap` attribute |
| finfo MIME test failures | `fileinfo` extension not loaded | Add `extension=fileinfo` to `php.ini` or use the Docker container |
