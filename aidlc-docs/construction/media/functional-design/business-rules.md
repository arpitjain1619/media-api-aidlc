# Business Rules — Unit 3: Media

## BR-MEDIA-01 — MIME Type Detection Is Content-Based

MIME type MUST be detected using PHP `finfo` (`FILEINFO_MIME_TYPE`) on the file's actual bytes, not from the filename extension or the `Content-Type` request header. A file's extension is irrelevant to acceptance or rejection.

---

## BR-MEDIA-02 — Allowed Image MIME Types and Size Limit

The following MIME types are accepted as images with a maximum size of **20 MB**:
- `image/jpeg`
- `image/png`
- `image/gif`
- `image/webp`

---

## BR-MEDIA-03 — Allowed Video MIME Types and Size Limit

The following MIME types are accepted as videos with a maximum size of **5 GB**:
- `video/mp4`
- `video/quicktime`
- `video/x-msvideo`

---

## BR-MEDIA-04 — S3 Key Format

Every stored file MUST use the key pattern: `{YYYY}/{MM}/{DD}/{uuid4}.{ext}`

- Date is the UTC upload timestamp
- UUID is version 4 (random), generated per upload
- Extension is derived from the detected MIME type via `MimeType::toExtension()` mapping:
  - `image/jpeg` → `jpg`
  - `image/png` → `png`
  - `image/gif` → `gif`
  - `image/webp` → `webp`
  - `video/mp4` → `mp4`
  - `video/quicktime` → `mov`
  - `video/x-msvideo` → `avi`

---

## BR-MEDIA-05 — S3 Multipart Upload Threshold

Files **larger than 100 MB** MUST use the S3 multipart upload API (CreateMultipartUpload → UploadPart → CompleteMultipartUpload). Files at or below 100 MB use a single PutObject call.

On multipart upload failure, AbortMultipartUpload MUST be called to prevent orphaned parts from incurring S3 storage costs.

---

## BR-MEDIA-06 — S3 Server-Side Encryption

All S3 objects MUST be stored with SSE-S3 encryption (`ServerSideEncryption: AES256`). This applies to both single PutObject and multipart upload operations.

---

## BR-MEDIA-07 — Download Streaming — No Full Buffering

File downloads MUST stream directly from S3 to the HTTP response using PHP `fpassthru()` wrapped in a Laravel `StreamedResponse`. The full file content MUST NOT be loaded into PHP memory.

---

## BR-MEDIA-08 — Upload Success Response (Q1=B)

A successful upload MUST return HTTP 201 Created with the following JSON body:
```json
{
  "success": true,
  "data": {
    "key":         "2026/06/10/uuid4.jpg",
    "mime_type":   "image/jpeg",
    "size":        204800,
    "uploaded_at": "2026-06-10T07:51:00Z"
  }
}
```
`size` is in bytes. `uploaded_at` is ISO 8601 UTC.

---

## BR-MEDIA-09 — Download Content-Disposition (Q2=B)

All download responses MUST include `Content-Disposition: inline`. The client (browser or API consumer) decides how to handle the content. `Content-Type` and `Content-Length` headers MUST also be set from S3 object metadata.

---

## BR-MEDIA-10 — File Not Found

When a requested S3 key does not exist, the adapter MUST throw `FileNotFoundException`. GlobalExceptionHandler maps this to HTTP 404 with error code `FILE_NOT_FOUND`.

---

## BR-MEDIA-11 — Storage Errors

Any unrecoverable S3 API error (network failure, permissions error, service unavailable) MUST be wrapped in `StorageException` and allowed to propagate to GlobalExceptionHandler, which maps it to HTTP 500 `STORAGE_ERROR`. The original S3 error MUST be logged at `error` level with `request_id` context but MUST NOT appear in the response body.

---

## BR-MEDIA-12 — Upload Field Name

The upload endpoint MUST accept the file via a `multipart/form-data` request with the field named `file`. No other field name is supported.
