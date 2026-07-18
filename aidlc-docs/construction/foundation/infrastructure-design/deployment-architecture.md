# Deployment Architecture — Unit 1: Foundation

## Local Development (`docker compose up`)

```
Developer machine
    |
    | docker compose up
    v
+------------------------------------------+
|  Docker network: media-api-net           |
|                                          |
|  +----------+    +-------------------+  |
|  |  nginx   |    |       app         |  |
|  | :8080→80 |--->|  PHP-FPM :9000    |  |
|  +----------+    | (Laravel 13)      |  |
|                  +-------------------+  |
|                          |              |
|                  +-------------------+  |
|                  |    localstack     |  |
|                  |  S3 @ :4566       |  |
|                  +-------------------+  |
+------------------------------------------+

Access: http://localhost:8080/v1/...
S3 endpoint: http://localstack:4566 (internal)
```

### Startup sequence
1. `localstack` starts first; `init.sh` creates the S3 bucket via `awslocal s3 mb`
2. `app` starts; PHP-FPM workers initialise
3. `nginx` starts; ready to accept connections
4. `docker compose up` resolves when all health checks pass

### Environment switching
`APP_ENV=local` in `.env` triggers the `S3StorageAdapter` to use `AWS_ENDPOINT=http://localstack:4566` with path-style addressing and static credentials (`test`/`test`).

---

## Production Deployment (AWS ECS / Fargate)

```
                            ┌─────────────────────────────────────────┐
                            │           AWS Region: us-east-1         │
                            │                                         │
Internet ──HTTPS:443──► ALB │                                         │
                        │   │  ┌──────────────────────────────────┐  │
                        │   │  │   ECS Fargate Service            │  │
                        └───┼─►│                                  │  │
                            │  │  Task (1 vCPU / 2 GB)            │  │
                            │  │  ┌────────┐  ┌────────────────┐  │  │
                            │  │  │ nginx  │  │   PHP-FPM app  │  │  │
                            │  │  │ :80    │─►│   :9000        │  │  │
                            │  │  └────────┘  └───────┬────────┘  │  │
                            │  │                      │           │  │
                            │  │  (min 2, max 10 tasks)           │  │
                            │  └──────────────────────┼───────────┘  │
                            │                         │              │
                            │              ┌──────────┴──────────┐   │
                            │              │      AWS S3         │   │
                            │              │  media-api-bucket   │   │
                            │              │  SSE-S3 / no-public │   │
                            │              └─────────────────────┘   │
                            │                                         │
                            │              ┌─────────────────────┐   │
                            │              │  CloudWatch Logs     │   │
                            │              │  /media-api/app      │   │
                            │              │  Retention: 90 days  │   │
                            │              └─────────────────────┘   │
                            └─────────────────────────────────────────┘
```

### ALB Configuration
- Listener: HTTPS 443 with ACM certificate
- HTTP 80 → redirect to HTTPS 443
- Target group: Fargate tasks on port 80
- Health check: `GET /healthz`, healthy threshold=2, interval=30s, timeout=5s

### ECS Task Definition
```json
{
  "family": "media-api",
  "cpu": "1024",
  "memory": "2048",
  "networkMode": "awsvpc",
  "requiresCompatibilities": ["FARGATE"],
  "executionRoleArn": "arn:aws:iam::ACCOUNT:role/ecsTaskExecutionRole",
  "taskRoleArn": "arn:aws:iam::ACCOUNT:role/media-api-task-role",
  "containerDefinitions": [
    {
      "name": "nginx",
      "image": "ACCOUNT.dkr.ecr.us-east-1.amazonaws.com/media-api-nginx:TAG",
      "portMappings": [{ "containerPort": 80 }],
      "logConfiguration": {
        "logDriver": "awslogs",
        "options": {
          "awslogs-group": "/media-api/app",
          "awslogs-region": "us-east-1",
          "awslogs-stream-prefix": "nginx"
        }
      }
    },
    {
      "name": "app",
      "image": "ACCOUNT.dkr.ecr.us-east-1.amazonaws.com/media-api-app:TAG",
      "environment": [
        { "name": "APP_ENV", "value": "production" },
        { "name": "APP_DEBUG", "value": "false" }
      ],
      "secrets": [
        { "name": "APP_KEY", "valueFrom": "arn:aws:ssm:...APP_KEY" },
        { "name": "JWT_SECRET", "valueFrom": "arn:aws:ssm:...JWT_SECRET" },
        { "name": "APP_CLIENT_ID", "valueFrom": "arn:aws:ssm:...CLIENT_ID" },
        { "name": "APP_CLIENT_SECRET", "valueFrom": "arn:aws:ssm:...CLIENT_SECRET" }
      ],
      "logConfiguration": {
        "logDriver": "awslogs",
        "options": {
          "awslogs-group": "/media-api/app",
          "awslogs-region": "us-east-1",
          "awslogs-stream-prefix": "app"
        }
      }
    }
  ]
}
```

**Notes**:
- Sensitive env vars (`APP_KEY`, `JWT_SECRET`, credentials) sourced from SSM Parameter Store — never hardcoded (SECURITY-12)
- `APP_CLIENT_SECRET` stored as a bcrypt hash in SSM
- `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` NOT set in production — SDK uses ECS task IAM role credentials automatically

### Auto-scaling Policy
```
Target tracking: ECSServiceAverageCPUUtilization = 70%
Scale-out cooldown: 60s
Scale-in cooldown: 300s
Min capacity: 2
Max capacity: 10
```
