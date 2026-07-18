# Build Instructions

## Prerequisites

| Tool | Version | Purpose |
|---|---|---|
| Docker | ≥ 24.x | Container runtime |
| Docker Compose | ≥ 2.x (`docker compose`) | Local orchestration |
| PHP | 8.4.x | Local Composer runs |
| Composer | ≥ 2.7 | Dependency management |

No local PHP is required if you only run commands inside the container (see Docker path below).

---

## 1 — Clone and Configure Environment

```bash
# Copy environment template
cp .env.example .env

# Required: fill in these values in .env
#   APP_KEY          → php artisan key:generate --show
#   JWT_SECRET       → openssl rand -base64 48
#   JWT_REFRESH_SECRET → openssl rand -base64 48   (must differ from JWT_SECRET)
#   APP_CLIENT_ID    → any non-empty string (e.g. "local-client")
#   APP_CLIENT_SECRET → php -r "echo password_hash('your-secret', PASSWORD_BCRYPT);"
```

---

## 2 — Install Dependencies

```bash
# Option A — locally (requires PHP 8.4 + Composer)
composer install

# Option B — inside a temporary PHP container (no local PHP needed)
docker run --rm -v "$(pwd):/app" -w /app composer:2 install --no-interaction
```

---

## 3 — Start Local Services

```bash
docker compose up -d
```

This starts three services:
- `app` — PHP-FPM 8.4 on port 9000 (internal)
- `nginx` — reverse proxy on **http://localhost:8080**
- `localstack` — S3 emulator on port 4566; init.sh creates `media-api-bucket` automatically

Verify all services are healthy:
```bash
docker compose ps

# LocalStack health check
curl -s http://localhost:4566/_localstack/health | jq .services.s3
# Expected: "running"
```

---

## 4 — Generate Application Key

```bash
docker compose exec app php artisan key:generate
# Or if using local PHP:
php artisan key:generate
```

---

## 5 — Verify the Build

```bash
# Health check endpoint
curl -s http://localhost:8080/healthz
# Expected: {"status":"ok"}

# OpenAPI spec (requires DOCS_PUBLIC=true in .env)
curl -s http://localhost:8080/docs/api.json | jq .info
```

---

## 6 — Production Docker Image

```bash
# Build the production image
docker build -t media-api:latest .

# Verify the image runs
docker run --rm -p 9000:9000 --env-file .env media-api:latest
```

The Dockerfile uses `php:8.4-fpm-alpine`, installs extensions (fileinfo, mbstring, pcntl, bcmath, opcache), and runs `composer install --no-dev --optimize-autoloader`. The image does not include nginx — nginx runs as a separate container or ECS task.

---

## 7 — Rebuild After Code Changes

```bash
# Restart PHP-FPM only (picks up code changes in volume mount)
docker compose restart app

# Or for a full rebuild (after Dockerfile/composer.json changes)
docker compose down
docker compose build --no-cache
docker compose up -d
```
