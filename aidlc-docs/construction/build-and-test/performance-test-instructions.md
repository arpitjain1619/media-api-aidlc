# Performance Test Instructions

## NFR Targets (from Unit NFR Requirements)

| Operation | Target | Measurement |
|---|---|---|
| Token issuance p99 | ≤ 200 ms | End-to-end HTTP response time |
| Token refresh p99 | ≤ 200 ms | End-to-end HTTP response time |
| Download TTFB p99 | ≤ 500 ms | Time to first byte |
| Image upload p99 (20 MB) | ≤ 30 s | End-to-end including S3 PutObject |
| MIME validation overhead | ≤ 50 ms | finfo call (included in upload total) |

---

## Prerequisites

```bash
# Ensure application and LocalStack are running
docker compose up -d

# Install wrk (HTTP benchmarking tool)
# macOS: brew install wrk
# Ubuntu: apt install wrk

# Or use Apache Bench (ab):
# macOS: included with Xcode CLI tools
# Ubuntu: apt install apache2-utils

# Get a valid access token first
ACCESS_TOKEN=$(curl -s -X POST http://localhost:8080/v1/auth/token \
  -H "Content-Type: application/json" \
  -d '{"client_id":"local-client","client_secret":"your-plain-secret"}' \
  | jq -r .data.access_token)
```

---

## Test 1 — Token Endpoint Throughput

```bash
# 30 seconds, 10 concurrent connections
wrk -t4 -c10 -d30s \
  -s <(cat <<'EOF'
wrk.method = "POST"
wrk.headers["Content-Type"] = "application/json"
wrk.body = '{"client_id":"local-client","client_secret":"your-plain-secret"}'
EOF
) http://localhost:8080/v1/auth/token

# Expected: p99 latency ≤ 200 ms
# Note: bcrypt adds ~100ms per request by design — throughput is intentionally limited
```

---

## Test 2 — Authenticated Endpoint Latency (JWT Validation Hot Path)

```bash
# Measure JWT validation overhead on a protected endpoint
# Using the download endpoint with a pre-uploaded key

S3_KEY="2026/06/10/test-uuid.jpg"  # use a key from a prior upload

ab -n 1000 -c 10 \
  -H "Authorization: Bearer $ACCESS_TOKEN" \
  "http://localhost:8080/v1/media/$S3_KEY" \
  2>&1 | grep -E "Requests per second|Time per request|99%"

# Expected: p99 ≤ 500 ms (TTFB; total time includes S3 GetObject + streaming)
```

---

## Test 3 — Image Upload Latency (20 MB)

```bash
# Create a 20 MB test image (random bytes — finfo will reject it as not a valid JPEG)
# Use a real 20 MB JPEG for realistic testing; minimal synthetic file for timing:
dd if=/dev/urandom bs=1M count=20 of=/tmp/large-test.bin 2>/dev/null

# Note: random bytes won't pass finfo validation.
# For realistic upload timing, use an actual JPEG:
# curl -L "https://sample-videos.com/img/Sample-jpg-image-20mb.jpg" -o /tmp/20mb.jpg

time curl -s -X POST http://localhost:8080/v1/media \
  -H "Authorization: Bearer $ACCESS_TOKEN" \
  -F "file=@/tmp/20mb.jpg" \
  | jq .data.key

# Expected: < 30 seconds total (network + validation + S3 PutObject)
```

---

## Test 4 — Large Video Upload (> 100 MB — Multipart Path)

```bash
# Create a 150 MB synthetic MP4 (magic bytes + padding)
printf '\x00\x00\x00\x20\x66\x74\x79\x70\x69\x73\x6f\x6d' > /tmp/synthetic.mp4
dd if=/dev/zero bs=1M count=149 >> /tmp/synthetic.mp4 2>/dev/null

# Note: synthetic MP4 may not pass finfo as video/mp4.
# Use a real MP4 for accurate testing.

time curl -s -X POST http://localhost:8080/v1/media \
  -H "Authorization: Bearer $ACCESS_TOKEN" \
  -F "file=@/tmp/real-150mb.mp4" \
  | jq .

# Expected: multipart upload completes within php.ini max_execution_time (600s)
# Verify in docker compose logs that "multipart" path was taken (no error)
```

---

## Test 5 — Download Streaming (Time to First Byte)

```bash
# Upload a file first, capture the key
S3_KEY=$(curl -s -X POST http://localhost:8080/v1/media \
  -H "Authorization: Bearer $ACCESS_TOKEN" \
  -F "file=@/tmp/test.jpg" | jq -r .data.key)

# Measure TTFB with curl's time_starttransfer
curl -s -o /dev/null \
  -w "TTFB: %{time_starttransfer}s  Total: %{time_total}s\n" \
  -H "Authorization: Bearer $ACCESS_TOKEN" \
  "http://localhost:8080/v1/media/$S3_KEY"

# Expected: TTFB ≤ 0.500s
```

---

## Observing Performance via Logs

```bash
# Watch structured logs during testing
docker compose logs -f app | jq 'select(.message | test("media\\.(uploaded|downloaded)"))'

# Expected log fields:
# {"level":"INFO","message":"media.uploaded","s3_key":"...","mime_type":"...","size_bytes":...,"request_id":"..."}
```

---

## Load Test Caveats

- **LocalStack**: S3 operations against LocalStack are faster than real AWS — production latency will be higher. LocalStack numbers verify code correctness, not production SLA.
- **bcrypt throttle**: The token endpoint is intentionally slow (~100ms/request) — this is the primary brute-force defence, not a performance bug.
- **ECS task**: Production has min 2 / max 10 tasks at CPU 70% scale-out. Load above 2× single-task capacity will auto-scale. Local Docker Compose is single-instance.
