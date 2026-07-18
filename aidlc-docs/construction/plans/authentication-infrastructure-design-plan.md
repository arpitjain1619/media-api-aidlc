# Infrastructure Design Plan — Unit 2: Authentication

## Artifacts to Produce
- [x] `aidlc-docs/construction/authentication/infrastructure-design/aws-resources.md`
- [x] `aidlc-docs/construction/authentication/infrastructure-design/ecs-secrets-injection.md`

## Questions
No questions required — no new compute, networking, or storage. Only SSM Parameter Store additions and ECS task definition secrets injection. All decisions flow from Foundation infrastructure + NFR decisions (SSM for secrets, fail-fast constructor guard).

## Steps Executed
- [x] Confirm no new AWS services needed beyond Foundation
- [x] Define SSM Parameter Store parameters (jwt/secret, jwt/refresh-secret) with SecureString type
- [x] Define IAM policy addition (ssm:GetParameter + kms:Decrypt, least privilege)
- [x] Document ECS task definition secrets block extension
- [x] Document startup fail-fast sequence
- [x] Document JWT secret rotation procedure
- [x] Document local development (Docker Compose env vars, no LocalStack change)
- [x] Update aidlc-state.md Infrastructure Design [x]
- [x] Append to audit.md
