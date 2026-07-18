# NFR Design Plan — Unit 1: Foundation

## Artifacts to Produce
- [x] `nfr-design-patterns.md` — structured logging, CORS, exception handler, health check, security hardening patterns
- [x] `logical-components.md` — Monolog pipeline, middleware stack order, response header chain

---

## NFR Design Question

### Question 1 — Access Log Fields in Structured JSON
Beyond the mandatory fields (`request_id`, `timestamp`, `level`, `message`), should the structured log include HTTP request context on every entry for the same request?

A) Minimal — only the mandatory fields; HTTP method/path are NOT auto-included in every log line
(keeps log volume low; request context available from the access log / ALB logs separately)

B) Extended — include `http.method`, `http.path`, `http.status_code`, and `duration_ms` on the final log entry emitted at the end of each request lifecycle
(single-source observability; useful when ALB/Nginx access logs are not centralised)

X) Other (please describe after [Answer]: tag below)

[Answer]: A
