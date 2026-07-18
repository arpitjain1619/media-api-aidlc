# Tech Stack Decisions — Unit 1: Foundation

## Runtime & Framework

| Component | Choice | Version | Rationale |
|---|---|---|---|
| Language | PHP | 8.4.x | Mandatory (requirements); readonly classes, typed properties |
| Framework | Laravel | 13.x | Mandatory (requirements); routing, DI container, middleware pipeline |
| PHP-FPM | PHP-FPM | 8.4.x | Process manager for Nginx ↔ PHP communication |
| Web server | Nginx | 1.27.x-alpine | Reverse proxy + static file handling; minimal Alpine image |

## Application Dependencies

| Package | Version | Purpose |
|---|---|---|
| `tymon/jwt-auth` | `^2.1` | JWT generation and validation (Unit 2) |
| `aws/aws-sdk-php` | `^3.x` | S3 PutObject / GetObject with streaming (Unit 3) |
| `dedoc/scramble` | `^0.x` | OpenAPI 3.x spec generation from PHP docblocks |
| `ramsey/uuid` | `^4.x` | UUID v4 generation for `RequestIdMiddleware` |
| `monolog/monolog` | `^3.x` | Structured JSON log formatter (via Laravel log channels) |

## Testing Dependencies

| Package | Version | Purpose |
|---|---|---|
| `phpunit/phpunit` | `^11.x` | Primary test runner |
| `giorgiosironi/eris` | `^0.14` | Property-based testing (PBT-09 — enforced in partial mode) |
| `mockery/mockery` | `^1.x` | Mock objects for unit tests |

**PBT Framework Justification (PBT-09)**:
- `giorgiosironi/eris` supports custom generators, automatic shrinking, seed-based reproducibility, and PHPUnit integration — satisfies all PBT-09 requirements
- No native PHP PBT framework appears in the PBT-09 recommended list; `eris` is the most established PHP option

## Infrastructure

| Component | Choice | Version | Rationale |
|---|---|---|---|
| Containerisation | Docker | 27.x | Mandatory (requirements) |
| Orchestration (local) | Docker Compose | v2.x | Single-command local stack |
| Local AWS emulation | LocalStack | 3.x | S3 emulation for local dev (FR-07) |
| Production compute | AWS ECS / Fargate | — | Mandatory (requirements) |
| Object storage | AWS S3 | — | Mandatory (requirements); LocalStack S3 locally |
| Log destination (prod) | AWS CloudWatch Logs | — | ECS `awslogs` log driver; 90-day retention |

## Docker Images (Pinned — SECURITY-10)

| Image | Tag Pattern | Notes |
|---|---|---|
| `php` | `8.4-fpm-alpine` | Pinned to digest in production Dockerfile |
| `nginx` | `1.27-alpine` | Pinned to digest in production Dockerfile |
| `localstack/localstack` | `3` | Local dev only — minor version pin sufficient |

**Rule**: Production Dockerfiles MUST NOT use `latest` tags. Use explicit version tags and pin to digest with `@sha256:...` in CI builds (SECURITY-10).

## Environment Variables

All configuration is externalised via environment variables. No hardcoded values in code.

| Variable | Purpose | Example |
|---|---|---|
| `APP_ENV` | Environment (`local`/`production`) | `local` |
| `APP_KEY` | Laravel encryption key | `base64:...` |
| `APP_DEBUG` | Debug mode (`false` in production) | `false` |
| `APP_URL` | Base URL | `http://localhost` |
| `CORS_ALLOWED_ORIGINS` | Comma-separated allowed origins | `https://app.example.com` |
| `DOCS_PUBLIC` | OpenAPI endpoint public (`true`/`false`) | `false` |
| `LOG_CHANNEL` | Log channel (`stack`) | `stack` |
| `LOG_LEVEL` | Minimum log level | `info` |
| `JWT_SECRET` | JWT signing secret | `<random 64-char string>` |
| `JWT_TTL` | Access token TTL in minutes | `15` |
| `JWT_REFRESH_TTL` | Refresh token TTL in minutes | `10080` (7 days) |
| `APP_CLIENT_ID` | Allowed client ID | `my-client` |
| `APP_CLIENT_SECRET` | Allowed client secret (bcrypt hash) | `$2y$10$...` |
| `AWS_ACCESS_KEY_ID` | AWS access key (LocalStack: `test`) | `test` |
| `AWS_SECRET_ACCESS_KEY` | AWS secret key (LocalStack: `test`) | `test` |
| `AWS_DEFAULT_REGION` | AWS region | `us-east-1` |
| `AWS_S3_BUCKET` | S3 bucket name | `media-api-bucket` |
| `AWS_ENDPOINT` | Override endpoint (LocalStack only) | `http://localstack:4566` |
