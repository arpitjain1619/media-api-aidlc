# Infrastructure Design Plan — Unit 3: Media

## Artifacts to Produce
- [x] `aidlc-docs/construction/media/infrastructure-design/aws-resources.md`
- [x] `aidlc-docs/construction/media/infrastructure-design/ecs-env-config.md`

## Questions
No questions required — S3 bucket exists from Foundation; IAM policy additions are minimal (PutObject, GetObject, multipart); production uses ECS task role (no explicit credentials); local uses LocalStack test creds already in docker-compose.yml.

## Steps Executed
- [x] Confirm S3 bucket reuse (no new bucket needed)
- [x] Define IAM policy addition (S3MediaUpload + S3MediaDownload + S3MultipartUpload, least privilege)
- [x] Document production credential strategy (ECS task role, no AWS_ACCESS_KEY_ID in task def)
- [x] Document local credential strategy (LocalStack test creds, no changes needed)
- [x] Document ECS task definition environment additions (AWS_DEFAULT_REGION, AWS_S3_BUCKET)
- [x] Confirm Docker Compose needs no changes
- [x] Terraform stub for S3 bucket + IAM policy
- [x] Update aidlc-state.md Infrastructure Design [x]
- [x] Append to audit.md
