# NFR Design Patterns — Unit 3: Media

## Pattern 1 — Zero-Copy Upload Streaming (NFR-MEDIA-04)

**Driver**: A 5 GB video upload must not cause PHP to exhaust its 256 MB memory limit. The file must never be fully loaded into heap memory.

**Design**:
```
PHP-FPM receives multipart/form-data
  │
  └─ OS writes upload to temp file (/tmp/phpXXXXXX) — managed by PHP, not by application code
       │
       ▼
  UploadedFile::getRealPath() → "/tmp/phpXXXXXX"   ← just a path string, no memory
       │
       ▼
  fopen($path, 'rb') → PHP stream resource           ← file descriptor, not file contents
       │
       ▼
  S3Client::putObject(['Body' => $stream])
    or
  S3Client::uploadPart(['Body' => fread($stream, 5_242_880)])   ← 5 MB at a time, then GC'd
```

Peak heap usage: ~5 MB (one multipart chunk) regardless of total file size.

---

## Pattern 2 — Zero-Copy Download Streaming (NFR-MEDIA-05, BR-MEDIA-07)

**Driver**: A 5 GB download must stream directly from S3 to the HTTP client without buffering in PHP.

**Design**:
```
S3Client::getObject(['@http' => ['stream' => true]])
  │
  └─ returns GuzzleHttp\Psr7\Stream wrapping a curl socket
       │
       ▼
  $stream->detach()   → raw PHP resource (socket)
       │
       ▼
  new StreamedResponse(
      fn() => fpassthru($resource),  ← kernel copies socket → output buffer → TCP
      200,
      ['Content-Type' => ..., 'Content-Length' => ..., 'Content-Disposition' => 'inline']
  )
```

`fpassthru()` uses the PHP stream layer's internal buffer (typically 8 KB). PHP heap stays at O(1) relative to file size. Response headers (including `Content-Length`) are sent before the body callback runs, so the client can show accurate progress.

---

## Pattern 3 — Multipart Upload with Guaranteed Abort (NFR-MEDIA-11)

**Driver**: An interrupted multipart upload leaves orphaned parts in S3 that incur storage costs. The abort must run even if the failure occurs mid-upload.

**Design**:
```php
$uploadId = $client->createMultipartUpload([...])->get('UploadId');
$parts = [];
try {
    foreach (readChunks($stream, 5_242_880) as $partNumber => $chunk) {
        $etag = $client->uploadPart([..., 'PartNumber' => $partNumber, 'Body' => $chunk])->get('ETag');
        $parts[] = ['PartNumber' => $partNumber, 'ETag' => $etag];
    }
    $client->completeMultipartUpload([..., 'MultipartUpload' => ['Parts' => $parts]]);
} catch (\Throwable $e) {
    $client->abortMultipartUpload([..., 'UploadId' => $uploadId]);
    throw new StorageException('Multipart upload failed.', previous: $e);
}
```

`\Throwable` catches both `\Exception` and `\Error` — the abort runs for any failure, including SDK errors, memory errors, and timeouts.

---

## Pattern 4 — Content-Based MIME Validation (NFR-MEDIA-06, SECURITY-05)

**Driver**: Clients can falsify file extensions and `Content-Type` headers. Validation must be immune to these inputs.

**Design**:
```php
$finfo   = finfo_open(FILEINFO_MIME_TYPE);
$detected = finfo_file($finfo, $filePath);   // reads magic bytes from file content
finfo_close($finfo);
// $detected is based solely on file bytes — extension and Content-Type are never consulted
```

`finfo` reads the first few hundred bytes (magic number bytes). A PHP script renamed to `photo.jpg` detects as `text/x-php` and is rejected. A legitimate JPEG with no extension detects as `image/jpeg` and is accepted.

---

## Pattern 5 — S3 Key Unpredictability (NFR-MEDIA-09)

**Driver**: Authenticated clients must not be able to guess or enumerate keys for files they did not upload.

**Design**:
```
S3Key::generate($now, $extension)
  │
  ├─ $date    = $now->format('Y/m/d')           → "2026/06/10"
  ├─ $uuid    = Uuid::uuid4()->toString()        → 128-bit cryptographically random
  └─ $key     = "{$date}/{$uuid}.{$extension}"   → "2026/06/10/a7b3c9d1-....jpg"
```

With 2^122 effective UUID v4 entropy (6 bits fixed), brute-force enumeration over HTTPS is computationally infeasible. Date prefix provides S3 pseudo-directory structure and aids operational debugging.

---

## Pattern 6 — Dual Interface Binding (ISP — Q5=B)

**Driver**: The ISP decision (Q5=B) requires two separate storage contracts. `S3StorageAdapter` is the single concrete class but is bound to both interfaces independently in the DI container.

**Design**:
```
S3StorageAdapter
  implements UploadStorageInterface   (upload method)
  implements DownloadStorageInterface (download method)

DI container:
  UploadStorageInterface   → S3StorageAdapter (singleton)
  DownloadStorageInterface → S3StorageAdapter (same singleton instance)

Domain use cases:
  UploadMediaUseCase   depends on UploadStorageInterface   only — cannot accidentally call download()
  DownloadMediaUseCase depends on DownloadStorageInterface only — cannot accidentally call upload()
```

The adapter is a singleton so the S3Client (and its HTTP connection pool) is shared — no redundant connections.

---

## Pattern 7 — Structured Upload/Download Audit Logging (NFR-MEDIA-13)

**Driver**: Every file operation must be traceable via `request_id` without logging PII or file content.

**Design**:
```php
// In UploadMediaUseCase::execute() — after successful upload:
Log::info('media.uploaded', [
    's3_key'     => $s3Key->value,
    'mime_type'  => $mediaFile->mimeType->value,
    'size_bytes' => $mediaFile->fileSize->bytes,
]);

// In DownloadMediaUseCase::execute() — after successful GetObject initiation:
Log::info('media.downloaded', [
    's3_key'     => $command->key,
    'mime_type'  => $result->mimeType,
    'size_bytes' => $result->contentLength,
]);
```

`Log::withContext(['request_id' => ...])` is set by `RequestIdMiddleware` (Foundation), so `request_id` appears in every log line automatically — no manual threading needed.
