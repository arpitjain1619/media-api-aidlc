# Infrastructure Design Plan — Unit 1: Foundation

## Artifacts to Produce
- [x] `infrastructure-design.md` — component-to-service mapping (Docker, LocalStack, ECS, S3, CloudWatch)
- [x] `deployment-architecture.md` — Docker Compose spec + ECS/Fargate architecture outline
- [x] `aidlc-docs/construction/shared-infrastructure.md` — S3 bucket policy, IAM role, CloudWatch log group (shared across all units)

---

## Infrastructure Design Question

### Question 1 — S3 Encryption at Rest (SECURITY-01)
Which S3 server-side encryption type should be used for the media bucket?

A) SSE-S3 — AWS-managed keys (`AES256`); zero extra cost; simplest to configure; sufficient for most production workloads

B) SSE-KMS — AWS KMS customer-managed key; enables key rotation, audit trail via CloudTrail, and fine-grained access control; additional KMS API cost per request

X) Other (please describe after [Answer]: tag below)

[Answer]: A
