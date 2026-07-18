# Integration Test Instructions

Integration tests exercise the full HTTP stack against a running application with real LocalStack S3. They verify that all three units work together correctly.

## Prerequisites

LocalStack and the application must be running:
```bash
docker compose up -d
# Wait for LocalStack: curl -s http://localhost:4566/_localstack/health | jq .services.s3
```

---

## Authentication Flow

### 1 — Issue Token (expect 201)

```bash
curl -s -X POST http://localhost:8080/v1/auth/token \
  -H "Content-Type: application/json" \
  -d '{"client_id": "local-client", "client_secret": "your-plain-secret"}' \
  | jq .

# Expected:
# {
#   "success": true,
#   "data": {
#     "access_token":  "eyJ...",
#     "refresh_token": "eyJ...",
#     "expires_in":    900,
#     "token_type":    "Bearer"
#   }
# }
```

Set tokens for subsequent calls:
```bash
ACCESS_TOKEN=$(curl -s -X POST http://localhost:8080/v1/auth/token \
  -H "Content-Type: application/json" \
  -d '{"client_id":"local-client","client_secret":"your-plain-secret"}' \
  | jq -r .data.access_token)

REFRESH_TOKEN=$(curl -s -X POST http://localhost:8080/v1/auth/token \
  -H "Content-Type: application/json" \
  -d '{"client_id":"local-client","client_secret":"your-plain-secret"}' \
  | jq -r .data.refresh_token)
```

### 2 — Refresh Token (expect 200)

```bash
curl -s -X POST http://localhost:8080/v1/auth/refresh \
  -H "Content-Type: application/json" \
  -d "{\"refresh_token\": \"$REFRESH_TOKEN\"}" \
  | jq .
# Expected: new access_token + refresh_token pair
```

### 3 — Invalid Credentials (expect 401)

```bash
curl -s -X POST http://localhost:8080/v1/auth/token \
  -H "Content-Type: application/json" \
  -d '{"client_id":"wrong","client_secret":"wrong"}' \
  | jq .
# Expected: {"success":false,"error":{"code":"INVALID_CREDENTIALS","message":"...","details":{}}}
```

### 4 — Rate Limit (expect 429 after 6th request in 1 minute)

```bash
for i in {1..6}; do
  curl -s -o /dev/null -w "Request $i: %{http_code}\n" \
    -X POST http://localhost:8080/v1/auth/token \
    -H "Content-Type: application/json" \
    -d '{"client_id":"wrong","client_secret":"wrong"}'
done
# Expected: first 5 → 401, 6th → 429
```

---

## Media Upload Flow

### 5 — Upload Image (expect 201)

```bash
# Create a test JPEG (minimal valid JPEG)
printf '\xff\xd8\xff\xe0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00' > /tmp/test.jpg

curl -s -X POST http://localhost:8080/v1/media \
  -H "Authorization: Bearer $ACCESS_TOKEN" \
  -F "file=@/tmp/test.jpg" \
  | jq .

# Expected:
# {
#   "success": true,
#   "data": {
#     "key":         "2026/06/10/uuid4.jpg",
#     "mime_type":   "image/jpeg",
#     "size":        18,
#     "uploaded_at": "2026-06-10T09:00:00+00:00"
#   }
# }

# Save the key for the download test
S3_KEY=$(curl -s -X POST http://localhost:8080/v1/media \
  -H "Authorization: Bearer $ACCESS_TOKEN" \
  -F "file=@/tmp/test.jpg" \
  | jq -r .data.key)
```

### 6 — Download File (expect 200 streaming)

```bash
curl -v -o /tmp/downloaded.jpg \
  -H "Authorization: Bearer $ACCESS_TOKEN" \
  "http://localhost:8080/v1/media/$S3_KEY"

# Verify headers in -v output:
# < Content-Type: image/jpeg
# < Content-Disposition: inline
# < Content-Length: 18

# Verify file content matches upload
diff /tmp/test.jpg /tmp/downloaded.jpg && echo "Files match"
```

### 7 — File Not Found (expect 404)

```bash
curl -s -H "Authorization: Bearer $ACCESS_TOKEN" \
  "http://localhost:8080/v1/media/2026/01/01/nonexistent-uuid.jpg" \
  | jq .
# Expected: {"success":false,"error":{"code":"FILE_NOT_FOUND","message":"...","details":{}}}
```

### 8 — Upload Without Auth (expect 401)

```bash
curl -s -X POST http://localhost:8080/v1/media \
  -F "file=@/tmp/test.jpg" \
  | jq .
# Expected: {"success":false,"error":{"code":"UNAUTHENTICATED","message":"...","details":{}}}
```

### 9 — Upload Invalid File Type (expect 422)

```bash
echo "this is a text file" > /tmp/bad.txt
curl -s -X POST http://localhost:8080/v1/media \
  -H "Authorization: Bearer $ACCESS_TOKEN" \
  -F "file=@/tmp/bad.txt" \
  | jq .
# Expected: {"success":false,"error":{"code":"INVALID_MIME_TYPE","message":"...","details":{}}}
```

---

## Cross-Unit Integration: Token Expiry → Re-auth → Upload

```bash
# This sequence verifies the full authenticated media workflow:

# 1. Get fresh tokens
TOKENS=$(curl -s -X POST http://localhost:8080/v1/auth/token \
  -H "Content-Type: application/json" \
  -d '{"client_id":"local-client","client_secret":"your-plain-secret"}')
AT=$(echo $TOKENS | jq -r .data.access_token)
RT=$(echo $TOKENS | jq -r .data.refresh_token)

# 2. Upload with access token
KEY=$(curl -s -X POST http://localhost:8080/v1/media \
  -H "Authorization: Bearer $AT" \
  -F "file=@/tmp/test.jpg" | jq -r .data.key)

# 3. Refresh to get new token pair
NEW_AT=$(curl -s -X POST http://localhost:8080/v1/auth/refresh \
  -H "Content-Type: application/json" \
  -d "{\"refresh_token\":\"$RT\"}" | jq -r .data.access_token)

# 4. Download with refreshed token
curl -s -o /tmp/re-downloaded.jpg \
  -H "Authorization: Bearer $NEW_AT" \
  "http://localhost:8080/v1/media/$KEY"
diff /tmp/test.jpg /tmp/re-downloaded.jpg && echo "Round-trip OK"
```

---

## Automated Integration Test Suite (PHPUnit)

Create `tests/Integration/` directory and implement tests using Laravel's `TestCase` with `RefreshApplication`. These tests run against the real application with a mocked or real S3 (LocalStack):

```bash
vendor/bin/phpunit --testsuite=Integration
```

> **Note**: Integration tests are not yet implemented as PHP test files. The curl-based verification above serves as the manual integration test protocol.
