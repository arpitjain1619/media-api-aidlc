# Business Logic Model — Unit 3: Media

## Upload Flow

```
POST /v1/media  (multipart/form-data, field: "file")
  │
  ▼
[auth.jwt]                  JwtAuthMiddleware validates Bearer token → sets auth_subject
  │ invalid → 401
  ▼
[UploadMediaRequest]        FormRequest: file (required, max size enforced by nginx/php.ini)
  │ fails → 422
  ▼
[MediaController::upload()]
  │
  ▼
[UploadMediaUseCase::execute(UploadMediaCommand)]
  │
  ├─ FileValidatorInterface::validate(filePath, uploadedAt)
  │    └─ MimeTypeValidator:
  │         finfo_open(FILEINFO_MIME_TYPE) → detect MIME from content (not extension)
  │         MimeType VO: check against config('media.allowed_mime_types')
  │         → fail → InvalidMimeTypeException → 422 INVALID_MIME_TYPE
  │         FileSize VO: check bytes against config("media.size_limits.{category}")
  │         → fail → FileSizeLimitExceededException → 422 FILE_SIZE_EXCEEDED
  │         → pass → MediaFile { stream: fopen(filePath,'r'), mimeType, fileSize }
  │
  ├─ S3Key::generate(uploadedAt, mimeType->toExtension())
  │    → "{YYYY}/{MM}/{DD}/{uuid4}.{ext}"
  │
  ├─ UploadStorageInterface::upload(S3Key, stream, MimeType, bytes)
  │    └─ S3StorageAdapter:
  │         size ≤ 100 MB  → PutObject (SSE-S3, ContentType = mimeType)
  │         size >  100 MB → CreateMultipartUpload → UploadPart (5 MB chunks) → CompleteMultipartUpload
  │         → fail → StorageException → 500 STORAGE_ERROR
  │
  └─ return UploadResult { key, mimeType, size, uploadedAt }
  │
  ▼
[ApiResponse::success([
  'key'         => '2026/06/10/uuid.jpg',
  'mime_type'   => 'image/jpeg',
  'size'        => 204800,
  'uploaded_at' => '2026-06-10T07:51:00Z',
], 201)]
```

---

## Download Flow

```
GET /v1/media/{key}   (key may contain slashes: 2026/06/10/uuid.jpg)
  │
  ▼
[auth.jwt]                  JwtAuthMiddleware validates Bearer token
  │ invalid → 401
  ▼
[MediaController::download(string $key)]
  │
  ▼
[DownloadMediaUseCase::execute(DownloadMediaCommand)]
  │
  └─ DownloadStorageInterface::download(S3Key)
       └─ S3StorageAdapter:
            GetObject (stream=true) → DownloadResult { stream, mimeType, contentLength }
            → key not found → FileNotFoundException → 404 FILE_NOT_FOUND
            → S3 error     → StorageException → 500 STORAGE_ERROR
  │
  ▼
[StreamedResponse]
  Content-Type:        {mimeType}
  Content-Disposition: inline
  Content-Length:      {contentLength}
  X-Request-ID:        {request-id}   (added by RequestIdMiddleware)
  Body: fpassthru($stream)            (streams directly, no in-memory buffering)
```

---

## Multipart Upload Strategy (> 100 MB)

```
CreateMultipartUpload
  │  → returns UploadId
  ▼
Loop: read 5 MB chunk from stream
  │  UploadPart(PartNumber, UploadId, Body=chunk)
  │  → collect ETag per part
  ▼
CompleteMultipartUpload(UploadId, [{PartNumber, ETag}, ...])
  │
  └─ On any failure → AbortMultipartUpload(UploadId) + throw StorageException
```

5 MB is the S3 minimum part size. A 5 GB video requires ~1024 parts — well within S3's 10,000-part limit.

---

## S3Key Generation

```
S3Key::generate(DateTimeImmutable $now, string $extension): self
  │
  ├─ format: "{YYYY}/{MM}/{DD}/{uuid4}.{extension}"
  ├─ example: "2026/06/10/a7b3c9d1-e2f4-4a5b-8c6d-7e8f9a0b1c2d.jpg"
  └─ uuid4: Ramsey\Uuid\Uuid::uuid4()->toString()
```

Slashes in the key are intentional — they create a pseudo-directory structure in S3 and match the `GET /v1/media/{key}` route pattern (`.+` regex allows slashes in the path segment).

---

## MIME Type Detection

```
MimeTypeValidator::validate(string $filePath, DateTimeImmutable $uploadedAt): MediaFile
  │
  ├─ $finfo = finfo_open(FILEINFO_MIME_TYPE)
  ├─ $detectedMime = finfo_file($finfo, $filePath)
  ├─ finfo_close($finfo)
  │
  ├─ MimeType VO::from($detectedMime)
  │   → not in allowed list → InvalidMimeTypeException
  │
  ├─ FileSize VO::from(filesize($filePath), $detectedMime->category())
  │   → exceeds limit for category → FileSizeLimitExceededException
  │
  └─ return new MediaFile(
         stream:   fopen($filePath, 'rb'),
         mimeType: $mimeType,
         fileSize: $fileSize,
     )
```

Content-based detection means a file uploaded as `photo.txt` with JPEG content is accepted as `image/jpeg`. A file with a `.jpg` extension but invalid content is rejected.
