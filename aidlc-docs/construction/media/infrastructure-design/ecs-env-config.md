# ECS Environment Configuration — Unit 3: Media

## ECS Task Definition — environment Section Addition

The following non-secret environment variables are added to the `environment` block of the ECS task definition. They are not secrets (no sensitive values), so SSM is not required.

```json
{
  "environment": [
    { "name": "APP_ENV",            "value": "production" },
    { "name": "APP_DEBUG",          "value": "false" },
    { "name": "JWT_TTL",            "value": "15" },
    { "name": "JWT_REFRESH_TTL",    "value": "10080" },
    { "name": "CACHE_DRIVER",       "value": "array" },
    { "name": "LOG_CHANNEL",        "value": "stderr" },
    { "name": "AWS_DEFAULT_REGION", "value": "us-east-1" },
    { "name": "AWS_S3_BUCKET",      "value": "media-api-production" }
  ],
  "secrets": [
    { "name": "JWT_SECRET",          "valueFrom": "arn:aws:ssm:...:parameter/media-api/production/jwt/secret" },
    { "name": "JWT_REFRESH_SECRET",  "valueFrom": "arn:aws:ssm:...:parameter/media-api/production/jwt/refresh-secret" },
    { "name": "APP_CLIENT_ID",       "valueFrom": "arn:aws:ssm:...:parameter/media-api/production/app/client-id" },
    { "name": "APP_CLIENT_SECRET",   "valueFrom": "arn:aws:ssm:...:parameter/media-api/production/app/client-secret" }
  ]
}
```

**Note**: `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY` are intentionally absent from both `environment` and `secrets`. The ECS task role provides S3 access via IAM — explicit credentials are only used locally with LocalStack.

---

## Docker Compose — No Changes Required

The Foundation `docker-compose.yml` already includes:
```yaml
environment:
  AWS_ACCESS_KEY_ID: ${AWS_ACCESS_KEY_ID:-test}
  AWS_SECRET_ACCESS_KEY: ${AWS_SECRET_ACCESS_KEY:-test}
  AWS_DEFAULT_REGION: ${AWS_DEFAULT_REGION:-us-east-1}
  AWS_S3_BUCKET: ${AWS_S3_BUCKET:-media-api-bucket}
  AWS_ENDPOINT: ${AWS_ENDPOINT:-http://localstack:4566}
```

These defaults work with LocalStack out of the box. Developers need only `cp .env.example .env` — no additional configuration.

---

## Terraform / IaC Reference (Stub)

```hcl
# S3 bucket — add to existing media-api terraform module

resource "aws_s3_bucket" "media" {
  bucket = "media-api-${var.env}"
}

resource "aws_s3_bucket_public_access_block" "media" {
  bucket                  = aws_s3_bucket.media.id
  block_public_acls       = true
  block_public_policy     = true
  ignore_public_acls      = true
  restrict_public_buckets = true
}

# S3 IAM policy — attach to existing task role
resource "aws_iam_role_policy" "media_s3" {
  name   = "media-api-s3-${var.env}"
  role   = aws_iam_role.task_role.id
  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [
      {
        Sid      = "S3MediaUpload"
        Effect   = "Allow"
        Action   = ["s3:PutObject"]
        Resource = "${aws_s3_bucket.media.arn}/*"
      },
      {
        Sid      = "S3MediaDownload"
        Effect   = "Allow"
        Action   = ["s3:GetObject"]
        Resource = "${aws_s3_bucket.media.arn}/*"
      },
      {
        Sid      = "S3MultipartUpload"
        Effect   = "Allow"
        Action   = ["s3:ListMultipartUploadParts", "s3:AbortMultipartUpload"]
        Resource = "${aws_s3_bucket.media.arn}/*"
      }
    ]
  })
}
```

---

## Summary: What Changes at Each Layer

| Layer | Change |
|---|---|
| S3 bucket | Reused (Foundation); public access block verified |
| IAM task role | New inline policy: PutObject + GetObject + multipart |
| ECS task definition `environment` | Add `AWS_DEFAULT_REGION`, `AWS_S3_BUCKET` |
| ECS task definition `secrets` | No changes (JWT/client secrets added in Unit 2) |
| Docker Compose | No changes |
| `.env.example` | No changes (AWS vars already present from Foundation) |
