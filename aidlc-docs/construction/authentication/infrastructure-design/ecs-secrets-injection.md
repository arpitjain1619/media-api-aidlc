# ECS Secrets Injection — Unit 2: Authentication

## ECS Task Definition — secrets Section Addition

The Foundation task definition is extended with a `secrets` block. ECS injects SSM SecureString values as environment variables before the container starts — the application reads them via `env()` / `config()` with no code changes.

```json
{
  "containerDefinitions": [
    {
      "name": "app",
      "image": "{ecr-uri}/media-api:{tag}",

      "environment": [
        { "name": "APP_ENV",       "value": "production" },
        { "name": "APP_DEBUG",     "value": "false" },
        { "name": "JWT_TTL",       "value": "15" },
        { "name": "JWT_REFRESH_TTL", "value": "10080" },
        { "name": "CACHE_DRIVER",  "value": "array" },
        { "name": "LOG_CHANNEL",   "value": "stderr" }
      ],

      "secrets": [
        {
          "name": "JWT_SECRET",
          "valueFrom": "arn:aws:ssm:{region}:{account}:parameter/media-api/{env}/jwt/secret"
        },
        {
          "name": "JWT_REFRESH_SECRET",
          "valueFrom": "arn:aws:ssm:{region}:{account}:parameter/media-api/{env}/jwt/refresh-secret"
        },
        {
          "name": "APP_CLIENT_ID",
          "valueFrom": "arn:aws:ssm:{region}:{account}:parameter/media-api/{env}/app/client-id"
        },
        {
          "name": "APP_CLIENT_SECRET",
          "valueFrom": "arn:aws:ssm:{region}:{account}:parameter/media-api/{env}/app/client-secret"
        }
      ]
    }
  ]
}
```

**Note**: `APP_CLIENT_ID` and `APP_CLIENT_SECRET` are included above as they were always secret values — they are added to SSM in the same deployment that introduces authentication. They are not new env vars; they were declared in `.env.example` during Foundation.

---

## Startup Sequence and Fail-Fast Behaviour

```
ECS task launch
  │
  ├─ ECS agent pulls SSM parameters (using task role)
  │   JWT_SECRET, JWT_REFRESH_SECRET, APP_CLIENT_ID, APP_CLIENT_SECRET
  │
  ├─ Parameters injected as container env vars
  │
  ├─ PHP-FPM starts → Laravel bootstrap → AppServiceProvider::register()
  │   └─ JwtTokenAdapter constructed
  │       ├─ JWT_REFRESH_SECRET empty?     → RuntimeException → container exits 1
  │       └─ JWT_REFRESH_SECRET == JWT_SECRET? → RuntimeException → container exits 1
  │
  └─ (pass) → JwtTokenAdapter ready → container healthy → ECS marks task RUNNING
```

A misconfigured SSM parameter causes **task startup failure** (ECS restarts the task with backoff and alerts via CloudWatch). This is the intended fail-fast behaviour — it prevents a misconfigured task from ever serving traffic.

---

## Deployment Procedure (JWT Secret Rotation)

1. Generate new secret value (min 64 random bytes, base64url-encoded)
2. `aws ssm put-parameter --name "/media-api/{env}/jwt/secret" --value "..." --overwrite --type SecureString`
3. Trigger new ECS deployment (forced new deployment or image redeploy)
4. Old tasks drain; in-flight access tokens (max `JWT_TTL` = 15 min) expire naturally
5. New tasks start with new secret — all new tokens use new key

**Zero-downtime window**: 15 minutes (JWT_TTL). No client impact if rotation completes within that window.

---

## Terraform / IaC Reference (Stub)

```hcl
# SSM Parameters — add to existing media-api terraform module

resource "aws_ssm_parameter" "jwt_secret" {
  name  = "/media-api/${var.env}/jwt/secret"
  type  = "SecureString"
  value = var.jwt_secret  # supplied via tfvars or CI secret
}

resource "aws_ssm_parameter" "jwt_refresh_secret" {
  name  = "/media-api/${var.env}/jwt/refresh-secret"
  type  = "SecureString"
  value = var.jwt_refresh_secret
}
```

Values are never committed to the repository. They are supplied via the CI/CD pipeline secrets manager (e.g., GitHub Actions encrypted secrets → `terraform apply -var jwt_secret=${{ secrets.JWT_SECRET }}`).
