# Shared Infrastructure

> Resources shared across all three units. Defined in Foundation; referenced by Authentication and Media units.

---

## S3 Bucket Configuration (SECURITY-01, SECURITY-09)

| Property | Value |
|---|---|
| Bucket name | `media-api-bucket` (from `AWS_S3_BUCKET` env var) |
| Region | `us-east-1` |
| Encryption at rest | SSE-S3 (`AES256`) — Q1=A |
| Public access | **Blocked** — all four public access block settings enabled |
| Versioning | Disabled (keys are UUID-based and unique; no overwrite scenario) |
| Lifecycle policy | Optional: expire objects after 365 days (not required by current spec) |

### S3 Bucket Policy (least-privilege — SECURITY-06)
```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "AllowECSTaskRoleAccess",
      "Effect": "Allow",
      "Principal": {
        "AWS": "arn:aws:iam::ACCOUNT_ID:role/media-api-task-role"
      },
      "Action": [
        "s3:PutObject",
        "s3:GetObject"
      ],
      "Resource": "arn:aws:s3:::media-api-bucket/*"
    }
  ]
}
```

**No wildcard actions. No wildcard resources. No public access.** (SECURITY-06)

---

## IAM Task Role (`media-api-task-role`) (SECURITY-06)

Attached to the ECS task definition as `taskRoleArn`. Grants the application container access to S3 only.

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "S3MediaAccess",
      "Effect": "Allow",
      "Action": [
        "s3:PutObject",
        "s3:GetObject"
      ],
      "Resource": "arn:aws:s3:::media-api-bucket/*"
    }
  ]
}
```

**Trust policy** — scoped to ECS tasks only:
```json
{
  "Version": "2012-10-17",
  "Statement": [{
    "Effect": "Allow",
    "Principal": { "Service": "ecs-tasks.amazonaws.com" },
    "Action": "sts:AssumeRole"
  }]
}
```

---

## CloudWatch Log Group (SECURITY-03, SECURITY-14)

| Property | Value |
|---|---|
| Log group name | `/media-api/app` |
| Retention | 90 days (minimum per SECURITY-14) |
| KMS encryption | Optional (use SSE-KMS if log data sensitivity requires it) |

**Application role does NOT have** `logs:DeleteLogGroup` or `logs:DeleteLogStream` permissions — logs are append-only from the application's perspective (SECURITY-14 tamper-evident requirement).

### CloudWatch Alarms (SECURITY-14)

| Alarm | Metric | Threshold | Action |
|---|---|---|---|
| High 5xx errors | `HTTPCode_Target_5XX_Count` (ALB) | ≥ 10 in 5 min | SNS alert |
| Auth failure spike | Application log filter metric on `INVALID_CREDENTIALS` | ≥ 50 in 1 min | SNS alert |
| High CPU | `ECSServiceAverageCPUUtilization` | ≥ 85% for 5 min | SNS alert |

---

## SSM Parameter Store (Secrets — SECURITY-12)

| Parameter path | Type | Description |
|---|---|---|
| `/media-api/prod/APP_KEY` | `SecureString` | Laravel app encryption key |
| `/media-api/prod/JWT_SECRET` | `SecureString` | JWT HMAC signing secret |
| `/media-api/prod/APP_CLIENT_ID` | `String` | Allowed client ID |
| `/media-api/prod/APP_CLIENT_SECRET` | `SecureString` | Bcrypt hash of client secret |

All `SecureString` parameters encrypted with AWS KMS default key. ECS task execution role has `ssm:GetParameters` permission scoped to `/media-api/prod/*` only.
