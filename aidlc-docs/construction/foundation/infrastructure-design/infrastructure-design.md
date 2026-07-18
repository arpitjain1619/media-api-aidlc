# Infrastructure Design — Unit 1: Foundation

## Component-to-Service Mapping

| Logical Component | Local (Docker Compose) | Production (AWS) |
|---|---|---|
| PHP-FPM application | `app` container (`php:8.4-fpm-alpine`) | ECS Fargate task (same image) |
| Web server / reverse proxy | `nginx` container (`nginx:1.27-alpine`) | ALB → ECS Fargate (Nginx sidecar or ALB direct) |
| Object storage | LocalStack S3 (`localstack:4566`) | AWS S3 (`us-east-1`) |
| Log output | `stderr` → Docker `json-file` driver | `stderr` → ECS `awslogs` driver → CloudWatch Logs |
| Health check | `GET /healthz` via Nginx | ALB target group health check → `/healthz` |
| Secrets / config | `.env` file | ECS task environment variables (from Secrets Manager or Parameter Store) |

---

## Container Architecture (Local + Production)

### Local: Docker Compose Services

**Network**: All services on a dedicated bridge network `media-api-net` so containers resolve each other by service name.

#### `app` — PHP-FPM
```yaml
image: php:8.4-fpm-alpine
volumes:
  - ./:/var/www/html
  - ./docker/php/php.ini:/usr/local/etc/php/conf.d/custom.ini
  - ./docker/php/www.conf:/usr/local/etc/php-fpm.d/www.conf
environment: [from .env]
networks: [media-api-net]
depends_on: [localstack]
```

#### `nginx` — Reverse Proxy
```yaml
image: nginx:1.27-alpine
ports: ["8080:80"]
volumes:
  - ./:/var/www/html
  - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf
depends_on: [app]
networks: [media-api-net]
```

#### `localstack` — AWS S3 Emulation
```yaml
image: localstack/localstack:3
ports: ["4566:4566"]
environment:
  SERVICES: s3
  DEFAULT_REGION: us-east-1
  LOCALSTACK_HOST: localstack
volumes:
  - ./docker/localstack/init.sh:/etc/localstack/init/ready.d/init.sh
networks: [media-api-net]
```

**Bootstrap script** (`docker/localstack/init.sh`):
```bash
#!/bin/bash
awslocal s3 mb s3://${AWS_S3_BUCKET:-media-api-bucket} --region us-east-1
echo "LocalStack S3 bucket created."
```

---

### Production: AWS ECS / Fargate Architecture

```
Internet
    |
[ALB]  (port 443 HTTPS, ACM certificate)
    |
    |  HTTP/1.1 on port 80
    v
[ECS Fargate Service]
    |  Task: 1 vCPU / 2 GB RAM
    |  Containers: nginx (port 80) + app (PHP-FPM, port 9000)
    |
    +-------> [AWS S3]  (media bucket, SSE-S3, public access blocked)
    |
    +-------> [CloudWatch Logs]  (/media-api/app log group, 90-day retention)
```

**Task definition containers**:
- `nginx`: Nginx 1.27-alpine — listens on port 80, proxies to `localhost:9000`
- `app`: PHP-FPM 8.4-alpine — listens on port 9000 (not exposed externally)
- Both containers share a task-level network namespace (communicate via `localhost`)

**ECS Service config**:
- Launch type: Fargate
- Desired count: 2 (minimum for HA)
- Auto-scaling: Target tracking, CPU ≥ 70%, min=2 / max=10
- Deployment: Rolling update, minimum healthy percent=100, maximum percent=200

---

## PHP Configuration (`docker/php/php.ini`)

```ini
; File upload limits (5 GB video support)
upload_max_filesize = 5120M
post_max_size = 5120M

; Execution time for large uploads
max_execution_time = 600
max_input_time = 600

; Memory — streaming avoids full-file buffering
memory_limit = 256M

; Hide PHP version (SECURITY-09)
expose_php = Off
```

## PHP-FPM Pool (`docker/php/www.conf`)

```ini
[www]
pm = dynamic
pm.max_children = 20
pm.start_servers = 5
pm.min_spare_servers = 3
pm.max_spare_servers = 10
pm.max_requests = 500
request_terminate_timeout = 660
```

## Nginx Config (`docker/nginx/default.conf`)

```nginx
server {
    listen 80;
    root /var/www/html/public;
    index index.php;

    # Hide server version (SECURITY-09)
    server_tokens off;

    # Large file upload support
    client_max_body_size 5120M;
    client_body_timeout 300s;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass app:9000;          # local Docker
        # fastcgi_pass 127.0.0.1:9000; # production (same task)
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_read_timeout 660s;
        fastcgi_send_timeout 660s;
    }
}
```
