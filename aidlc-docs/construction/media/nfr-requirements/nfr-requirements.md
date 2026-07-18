# NFR Requirements — Unit 3: Media

## Performance

### NFR-MEDIA-01 — Upload Latency Targets
| File Category | Max Size | p99 Target |
|---|---|---|
| Image | 20 MB | ≤ 30s end-to-end (network + finfo + S3 PutObject) |
| Video (small) | ≤ 100 MB | ≤ 120s (single PutObject) |
| Video (large) | ≤ 5 GB | ≤ 600s (multipart; bounded by max_execution_time) |

Bottleneck is network throughput to the ECS task, not application logic. finfo validation adds < 50 ms regardless of file size (reads first 8 KB only).

### NFR-MEDIA-02 — Download Time-to-First-Byte
p99 ≤ 500 ms from request receipt to first streamed byte. This covers JWT validation (< 1 ms), S3 GetObject initiation, and response header flush. Total transfer time is network-limited.

### NFR-MEDIA-03 — MIME Validation Overhead
finfo detection MUST complete in ≤ 50 ms. Since finfo reads only the first few kilobytes of the temp file, this is independent of file size.

---

## Memory

### NFR-MEDIA-04 — Upload Memory Profile
PHP MUST NOT buffer the entire upload in application memory. Laravel's `UploadedFile` stores the upload in a system temp file (managed by PHP-FPM). The application reads this file via stream resource — peak heap usage per request is dominated by the 5 MB multipart chunk buffer, not the full file size.

Max per-request memory for a 5 GB upload: < 20 MB heap (5 MB chunk + overhead).
Foundation `memory_limit = 256M` is sufficient.

### NFR-MEDIA-05 — Download Memory Profile
`fpassthru()` writes directly from the S3 stream to the output buffer. PHP NEVER holds the full file in memory. Memory usage for a 5 GB download is bounded by PHP's output buffer size (typically 4–8 KB), not file size.

---

## Security

### NFR-MEDIA-06 — Input Validation at Upload Boundary (SECURITY-05)
Content-based MIME type detection via `finfo(FILEINFO_MIME_TYPE)` is the sole acceptance criterion. Client-supplied `Content-Type` header and filename extension are both ignored. This prevents MIME confusion attacks (e.g., a PHP script uploaded as `photo.jpg`).

### NFR-MEDIA-07 — S3 Server-Side Encryption (SECURITY-01 equivalent)
All S3 objects MUST use `ServerSideEncryption: AES256` (SSE-S3). This applies to every PutObject call and every CreateMultipartUpload call. No exceptions.

### NFR-MEDIA-08 — No Path Traversal Risk on Download
The download S3 key originates from the route parameter and is passed directly to the S3 API as an exact key lookup. S3 performs exact-match lookups, not filesystem path resolution, so `../` sequences have no effect. No key sanitisation is required. An invalid or non-existent key returns `NoSuchKey` from S3 → `FileNotFoundException` → HTTP 404.

### NFR-MEDIA-09 — S3 Key Unpredictability (SECURITY-10 equivalent)
S3 keys use UUID v4 (128-bit random). An authenticated client cannot enumerate or predict keys for files uploaded by other sessions.

### NFR-MEDIA-10 — Error Response Leakage Prevention (SECURITY-15)
`StorageException` messages contain S3 error details. These MUST be logged at `error` level with request_id context but MUST NOT appear in HTTP responses. GlobalExceptionHandler maps `StorageException` → 500 `STORAGE_ERROR` with no internal detail.

---

## Reliability

### NFR-MEDIA-11 — Multipart Upload Abort on Failure
If any step of a multipart upload fails (UploadPart error, CompleteMultipartUpload error, or any exception), `AbortMultipartUpload` MUST be called with the UploadId. This prevents orphaned multipart parts from accumulating in S3 and incurring storage costs.

### NFR-MEDIA-12 — S3 Client Retry Behaviour
The AWS SDK S3Client uses its built-in retry handler (3 retries with exponential backoff) for transient failures (throttling, 5xx). No application-level retry logic is required — the SDK handles this transparently.

---

## Observability

### NFR-MEDIA-13 — Structured Upload/Download Logging
Each upload and download operation MUST emit a structured log entry at `info` level with: `request_id`, `s3_key`, `mime_type`, `size_bytes` (upload only). No PII or file content in logs.

---

## Tech Stack

No new packages required. `aws/aws-sdk-php ^3.319` (already in `composer.json`) provides:
- `Aws\S3\S3Client` — PutObject, GetObject (streaming), multipart upload API
- `Aws\S3\MultipartUploader` helper (optional — or manual CreateMultipartUpload API)

PHP built-ins used:
- `finfo_open(FILEINFO_MIME_TYPE)` / `finfo_file()` / `finfo_close()` — MIME detection
- `fpassthru()` — streaming download
- `fopen()` / `fread()` — multipart chunk reading
