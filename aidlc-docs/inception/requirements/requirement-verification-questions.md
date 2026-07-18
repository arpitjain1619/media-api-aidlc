# Requirements Clarification Questions

Please answer the following questions by filling in the letter choice after each `[Answer]:` tag.
If none of the provided options match your needs, choose the last option (Other) and describe your preference after the tag.

Let me know when you are done answering.

---

## Question 1
What types of media files should the API accept?

A) Images only (e.g., JPEG, PNG, GIF, WebP)

B) Images and videos (e.g., JPEG, PNG, MP4, MOV)

C) Images, videos, and documents (e.g., JPEG, PNG, MP4, PDF)

D) All file types (any MIME type allowed, validated by configurable allowlist)

X) Other (please describe after [Answer]: tag below)

[Answer]: B

---

## Question 2
What are the file size limits for uploads?

A) Small files only — max 10 MB per file

B) Medium files — max 100 MB per file

C) Large files — max 1 GB per file, with multipart upload support for files over 100 MB

D) Configurable — size limit is an environment variable with a sensible default

X) Other (please describe after [Answer]: tag below)

[Answer]: X Image - 20 MB, Video - 5 GB

---

## Question 3
Which S3 operations should the API expose as endpoints?

A) Upload only (POST)

B) Upload and Download (POST, GET)

C) Upload, Download, and Delete (POST, GET, DELETE)

D) Full CRUD — Upload, Download, Delete, and List files (POST, GET, DELETE, GET list)

X) Other (please describe after [Answer]: tag below)

[Answer]: B

---

## Question 4
How should JWT authentication be handled?

A) Self-issued JWTs — the API itself issues tokens via a login endpoint (username + password stored in a config file or environment variables)

B) External identity provider — the API only validates JWTs issued by an external IdP (e.g., AWS Cognito, Auth0, Keycloak); no login endpoint needed

C) Both — the API issues JWTs for simple use cases AND can validate externally-issued tokens

X) Other (please describe after [Answer]: tag below)

[Answer]: A - environment variables

---

## Question 5
How should S3 objects be organised within the bucket?

A) Flat structure — all files stored at the bucket root with a UUID filename

B) Per-user prefix — files stored under `{user-id}/{filename}` so each user's files are isolated

C) Configurable prefix — a configurable root prefix (e.g., `media/`) with UUID filenames underneath

D) Date-based prefix — files stored under `{YYYY}/{MM}/{DD}/{uuid}` for chronological organisation

X) Other (please describe after [Answer]: tag below)

[Answer]: D

---

## Question 6
What should the API return after a successful file upload?

A) The S3 object key only (lightweight response)

B) A pre-signed S3 URL valid for a configurable TTL (e.g., 15 minutes) so the caller can immediately access the file

C) Full metadata — object key, pre-signed URL, file size, MIME type, and upload timestamp

D) Public S3 URL (only valid when the bucket is public — not recommended for production)

X) Other (please describe after [Answer]: tag below)

[Answer]: A

---

## Question 7
What error response format should the API use?

A) RFC 7807 Problem Details (`application/problem+json`) — standard, machine-readable error format

B) Custom JSON envelope — e.g., `{"success": false, "error": {"code": "...", "message": "..."}}`

C) Simple JSON message — e.g., `{"message": "File too large"}`

X) Other (please describe after [Answer]: tag below)

[Answer]: B

---

## Question 8
What is the expected deployment target for this API?

A) AWS Lambda (serverless) — Laravel via Bref or Vapor

B) Amazon ECS / Fargate — containerised deployment

C) Amazon EC2 — traditional VM deployment

D) Platform-agnostic — just generate a Dockerised app, deployment target decided later

X) Other (please describe after [Answer]: tag below)

[Answer]: B for Prod deployment, D for local deployment

---

## Question 9
Should rate limiting be applied to API endpoints?

A) Yes — apply rate limiting per authenticated user (configurable via environment variable, e.g., 60 requests/minute)

B) Yes — apply rate limiting per IP address (suitable before authentication is known)

C) No — rate limiting will be handled at the API Gateway / load-balancer level, not in the application

X) Other (please describe after [Answer]: tag below)

[Answer]: C

---

## Question 10
What level of API documentation should be generated?

A) OpenAPI 3.x spec only (machine-readable; consumed by Swagger UI, Postman, etc.)

B) OpenAPI 3.x spec + a README with example curl commands

C) No formal documentation — code must be self-explanatory via clean architecture and tests

X) Other (please describe after [Answer]: tag below)

[Answer]: A (Scramble)

---

## Extension Questions

---

## Question 11 — Security Extensions
Should security extension rules be enforced for this project?

A) Yes — enforce all SECURITY rules as blocking constraints (recommended for production-grade applications)

B) No — skip all SECURITY rules (suitable for PoCs, prototypes, and experimental projects)

X) Other (please describe after [Answer]: tag below)

[Answer]: A

---

## Question 12 — Resiliency Extensions
Should the resiliency baseline be applied to this project?

**What this extension is.** Enabling it applies a set of **directional, design-time best practices** for building resilient systems, derived from the **AWS Well-Architected Framework (Reliability Pillar)** and resilience-review guidance. It steers requirements, design, and code toward fault tolerance, high availability, observability, and recoverability — covering 15 practice areas across business goals, change management, observability, high availability, disaster recovery, and continuous improvement.

**What this extension is NOT.** Enabling it does **not** make your workload production-ready, nor does it certify or guarantee any availability, RTO, or RPO target. It is a **starting point** that scaffolds good resiliency decisions early — it is not a substitute for a formal **AWS Well-Architected Review** of the built system.

A) Yes — apply the resiliency baseline as directional best practices and design-time guidance (recommended for business-critical workloads, as an informed starting point that you can validate and harden before go-live)

B) No — skip the resiliency baseline (suitable for PoCs, prototypes, and experimental projects where rapid iteration matters more than reliability)

X) Other (please describe after [Answer]: tag below)

[Answer]: B

---

## Question 13 — Property-Based Testing Extension
Should property-based testing (PBT) rules be enforced for this project?

A) Yes — enforce all PBT rules as blocking constraints (recommended for projects with business logic, data transformations, serialization, or stateful components)

B) Partial — enforce PBT rules only for pure functions and serialization round-trips (suitable for projects with limited algorithmic complexity)

C) No — skip all PBT rules (suitable for simple CRUD applications, UI-only projects, or thin integration layers with no significant business logic)

X) Other (please describe after [Answer]: tag below)

[Answer]: B
