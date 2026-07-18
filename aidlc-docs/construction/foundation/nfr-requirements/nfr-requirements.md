# NFR Requirements — Unit 1: Foundation

## Concurrency Baseline
- **Peak concurrent requests**: 100 (Q1=B — medium load)
- **Scaling model**: horizontal ECS task scaling; PHP-FPM handles concurrency within each task

---

## Scalability Requirements

| Requirement | Value | Rationale |
|---|---|---|
| PHP-FPM `pm` | `dynamic` | Adapts worker count to actual load |
| PHP-FPM `pm.max_children` | `20` | ~5 req/worker concurrency; 4–5 ECS tasks → 100 concurrent total |
| PHP-FPM `pm.start_servers` | `5` | Warm pool ready at container start |
| PHP-FPM `pm.min_spare_servers` | `3` | Keep idle workers ready |
| PHP-FPM `pm.max_spare_servers` | `10` | Prevent idle worker accumulation |
| PHP-FPM `pm.max_requests` | `500` | Recycle workers to prevent memory leaks |
| ECS min tasks | `2` | High-availability baseline; no single point of failure |
| ECS max tasks | `10` | Upper bound for auto-scaling |
| ECS scale-out trigger | CPU ≥ 70% | Target tracking auto-scaling policy |

---

## Performance Requirements

| Requirement | Target | Notes |
|---|---|---|
| Auth endpoint p99 latency | ≤ 200 ms | JWT signing is CPU-bound; acceptable at medium load |
| Upload endpoint (small files ≤ 20 MB) p99 | ≤ 3 s | Includes MIME validation + S3 PUT |
| Download endpoint (small files ≤ 20 MB) p99 | ≤ 2 s | Includes S3 GET + stream initiation |
| Large video upload (5 GB) max duration | 600 s | Network-bound; PHP execution time limit set accordingly |
| PHP `max_execution_time` | `600` | Covers 5 GB uploads at ~70 Mbps |
| PHP `memory_limit` | `256M` | Streaming PUT/GET — file bytes never fully buffered in PHP |
| PHP `upload_max_filesize` | `5120M` | Matches 5 GB video limit |
| PHP `post_max_size` | `5120M` | Must be ≥ `upload_max_filesize` |
| PHP `request_terminate_timeout` | `660` | Nginx + PHP-FPM fastcgi timeout buffer above `max_execution_time` |
| Nginx `client_max_body_size` | `5120M` | Allows 5 GB uploads at the Nginx layer |
| Nginx `client_body_timeout` | `300s` | Allow slow uploads without premature disconnect |
| Nginx `fastcgi_read_timeout` | `660s` | Matches PHP-FPM `request_terminate_timeout` |

---

## Availability Requirements

| Requirement | Value |
|---|---|
| Target uptime | 99.9% (three nines) — achieved via ECS multi-task deployment + ALB health checks |
| Health check endpoint | `GET /healthz` → `200 OK` `{"status":"ok"}` (public, no auth) |
| ECS health check grace period | 60 s |
| Container restart policy | Always restart on non-zero exit |
| Graceful shutdown | PHP-FPM `process_control_timeout = 10s`; finish in-flight requests before SIGTERM |

---

## Security Requirements (SECURITY Baseline — Foundation scope)

| Rule | Requirement |
|---|---|
| SECURITY-03 | Structured JSON logging to stdout; `request_id`, `timestamp`, `level`, `message` fields mandatory; no secrets/PII |
| SECURITY-09 | `APP_DEBUG=false` in production; stack traces never in HTTP responses; `APP_KEY` never logged |
| SECURITY-10 | `composer.lock` committed; Docker base images pinned to digest (no `latest`); Composer `--no-dev` in production image |
| SECURITY-11 | Rate limiting delegated to ALB/API Gateway; auth endpoints throttled at app level (Unit 2) |
| SECURITY-15 | `GlobalExceptionHandler` is global safety net; all S3 calls wrapped in try/catch (Units 2–3) |

---

## Reliability Requirements

| Requirement | Value |
|---|---|
| Log retention | ≥ 90 days (CloudWatch log group retention policy — SECURITY-14) |
| Log channel | `stderr`/stdout JSON (consumed by ECS log driver → CloudWatch) |
| Error alerting | CloudWatch alarm on `5xx` error count ≥ 10 within 5 minutes (SECURITY-14) |
| Auth failure alerting | CloudWatch alarm on `401` count ≥ 50 within 1 minute (SECURITY-14) |

---

## Maintainability Requirements

| Requirement | Value |
|---|---|
| PHP version | 8.4 (pinned in `composer.json` `require.php`) |
| Laravel version | 13.x (pinned) |
| Docker base image | `php:8.4.x-fpm-alpine` — pinned to patch version |
| Nginx image | `nginx:1.27.x-alpine` — pinned to patch version |
| LocalStack image | `localstack/localstack:3.x` — pinned to minor version |
| Dependency audit | `composer audit` run in CI (SECURITY-10) |
| PBT framework | `giorgiosironi/eris` — see tech-stack-decisions.md |
