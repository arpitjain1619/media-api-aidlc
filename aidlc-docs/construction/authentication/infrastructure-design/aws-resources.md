# AWS Resources — Unit 2: Authentication

## New Resources (Authentication-Specific)

### SSM Parameter Store — JWT Secrets

| Parameter Name | Type | Encryption | Description |
|---|---|---|---|
| `/media-api/{env}/jwt/secret` | `SecureString` | AWS-managed KMS key | Signs access tokens (JWT_SECRET) |
| `/media-api/{env}/jwt/refresh-secret` | `SecureString` | AWS-managed KMS key | Signs refresh tokens (JWT_REFRESH_SECRET) |

Where `{env}` is `staging` or `production`.

**Naming rationale**: Hierarchical path allows a single IAM policy statement with `arn:aws:ssm:{region}:{account}:parameter/media-api/{env}/*` to cover both parameters and any future additions without policy changes.

**Rotation**: Manual rotation only (no auto-rotation). Rotation requires:
1. Generate new value
2. Update SSM parameter
3. Deploy new ECS task revision (picks up new value on container start)
4. All in-flight tokens signed with the old key expire within `JWT_TTL` minutes after the old tasks drain

---

### IAM Policy — ECS Task Role Additions

The Foundation-created ECS Task Role (`media-api-task-role-{env}`) receives one additional inline policy:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "ReadJwtSecrets",
      "Effect": "Allow",
      "Action": [
        "ssm:GetParameter",
        "ssm:GetParameters"
      ],
      "Resource": [
        "arn:aws:ssm:{region}:{account}:parameter/media-api/{env}/jwt/secret",
        "arn:aws:ssm:{region}:{account}:parameter/media-api/{env}/jwt/refresh-secret"
      ]
    },
    {
      "Sid": "DecryptJwtSecrets",
      "Effect": "Allow",
      "Action": "kms:Decrypt",
      "Resource": "arn:aws:kms:{region}:{account}:key/aws/ssm"
    }
  ]
}
```

**Principle of least privilege**: `GetParameter` / `GetParameters` only — no `PutParameter`, `DeleteParameter`, or list operations.

---

## Unchanged Foundation Resources

The following resources defined in Unit 1 require no changes for authentication:

| Resource | Foundation Definition | Auth Impact |
|---|---|---|
| ECS Cluster | `media-api-cluster-{env}` | No change |
| ECS Fargate Task Definition | `media-api-task-{env}` | **Extended** — see ecs-secrets-injection.md |
| ECR Repository | `media-api` | No change |
| CloudWatch Log Group | `/ecs/media-api-{env}` | No change |
| VPC / Subnets / Security Groups | Foundation-defined | No change |
| ALB / Target Group | Foundation-defined | No change |

---

## Local Development (Docker Compose)

No LocalStack configuration changes required. JWT secrets are loaded from `.env` as plain environment variables in the `app` container — SSM is not emulated locally.

```yaml
# docker-compose.yml — app service (existing, no new entries needed)
environment:
  JWT_SECRET: ${JWT_SECRET}
  JWT_REFRESH_SECRET: ${JWT_REFRESH_SECRET}
  JWT_TTL: ${JWT_TTL:-15}
  JWT_REFRESH_TTL: ${JWT_REFRESH_TTL:-10080}
```

These are already declared in `.env.example`. Developers run `cp .env.example .env` and set real values locally.
