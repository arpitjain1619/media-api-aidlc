# AWS Resources — Unit 3: Media

## S3 Bucket

The S3 bucket was created in Foundation (`docker/localstack/init.sh`). No new bucket is needed.

### Bucket Configuration (Production)

| Setting | Value | Reason |
|---|---|---|
| Name | `media-api-{env}` | Environment-isolated |
| Region | Same as ECS cluster | Avoids cross-region transfer fees |
| Versioning | Disabled | Files are write-once (immutable key = uuid4); versioning adds cost without benefit |
| Server-side encryption | SSE-S3 (`AES256`) | Enforced at object level (PutObject param), not bucket default — guarantees encryption even if bucket default is misconfigured |
| Public access block | All four public access block settings = `true` | No public access; all access via IAM role |
| Lifecycle rules | None required | No expiry or tiering needed per requirements |

### S3 CORS

Not configured. The API streams files through PHP — browsers never access S3 directly. No presigned URL downloads, so no S3 CORS policy is needed.

---

## IAM Policy — ECS Task Role Addition

The Foundation-created ECS Task Role (`media-api-task-role-{env}`) receives one additional inline policy for S3 access:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "S3MediaUpload",
      "Effect": "Allow",
      "Action": [
        "s3:PutObject"
      ],
      "Resource": "arn:aws:s3:::media-api-{env}/*"
    },
    {
      "Sid": "S3MediaDownload",
      "Effect": "Allow",
      "Action": [
        "s3:GetObject"
      ],
      "Resource": "arn:aws:s3:::media-api-{env}/*"
    },
    {
      "Sid": "S3MultipartUpload",
      "Effect": "Allow",
      "Action": [
        "s3:ListMultipartUploadParts",
        "s3:AbortMultipartUpload"
      ],
      "Resource": "arn:aws:s3:::media-api-{env}/*"
    }
  ]
}
```

**Principle of least privilege**: No `s3:DeleteObject`, `s3:ListBucket`, or `s3:*` wildcards. The API can only write new objects and read existing ones. `AbortMultipartUpload` and `ListMultipartUploadParts` are scoped to the same `/*` resource (required for the abort-on-failure pattern).

---

## Credential Strategy: Production vs Local

| Environment | How S3Client authenticates |
|---|---|
| **Production (ECS Fargate)** | IAM task role — no access key/secret needed; AWS SDK uses instance metadata endpoint automatically |
| **Local (Docker Compose)** | `AWS_ACCESS_KEY_ID=test` + `AWS_SECRET_ACCESS_KEY=test` → LocalStack ignores these values; any non-empty string works |

In production, `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY` environment variables are **not set** in the ECS task definition. The AWS SDK falls back to the EC2/ECS metadata credential provider automatically. This is already handled in the S3Client DI factory:

```php
// S3Client factory in AppServiceProvider:
// When AWS_ACCESS_KEY_ID is not set, the SDK uses the default credential chain,
// which resolves to the ECS task role in production.
$credentials = env('AWS_ACCESS_KEY_ID')
    ? ['key' => env('AWS_ACCESS_KEY_ID'), 'secret' => env('AWS_SECRET_ACCESS_KEY')]
    : null;  // null = SDK uses default credential chain (task role)

$config = ['version' => 'latest', 'region' => env('AWS_DEFAULT_REGION', 'us-east-1')];
if ($credentials) {
    $config['credentials'] = $credentials;
}
if ($endpoint = env('AWS_ENDPOINT')) {
    $config['endpoint']                = $endpoint;
    $config['use_path_style_endpoint'] = true;
}
return new S3Client($config);
```

---

## Unchanged Foundation Resources

| Resource | Impact |
|---|---|
| ECS Cluster / Service / Task Definition | **Extended** — environment variables added (see ecs-env-config.md) |
| S3 Bucket | **Reused** — no new bucket |
| LocalStack container | **Reused** — bucket already created by init.sh |
| ECR Repository | No change |
| CloudWatch Log Group | No change |
| VPC / ALB / Security Groups | No change |
