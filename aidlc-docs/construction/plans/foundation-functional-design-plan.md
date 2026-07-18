# Functional Design Plan — Unit 1: Foundation

## Artifacts to Produce
- [x] `business-logic-model.md` — ApiResponse envelope, exception-to-HTTP mapping, request ID lifecycle
- [x] `business-rules.md` — error code taxonomy, request ID rules, CORS policy rules
- [x] `domain-entities.md` — domain interface stubs and their contracts

---

## Design Question

### Question 1 — Request-ID Propagation Strategy
When a request arrives with an `X-Request-ID` header (e.g., set by an upstream API Gateway or load balancer), should the middleware:

A) Accept and forward the upstream value — use the incoming `X-Request-ID` as the correlation ID for this request's log context and response header (enables end-to-end tracing across the gateway and the app)

B) Always generate a fresh UUID — ignore any incoming `X-Request-ID` and generate a new UUID v4 for every request (simpler; avoids trusting client-supplied values)

C) Hybrid — accept upstream `X-Request-ID` only when the request originates from a trusted internal source (e.g., ECS task internal network); generate fresh for all other origins

X) Other (please describe after [Answer]: tag below)

[Answer]: A
