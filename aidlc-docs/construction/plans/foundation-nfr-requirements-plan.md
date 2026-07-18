# NFR Requirements Plan — Unit 1: Foundation

## Artifacts to Produce
- [x] `nfr-requirements.md` — scalability, performance, availability, security NFRs for Foundation
- [x] `tech-stack-decisions.md` — confirmed tech stack with versions, PBT framework, Docker base images

---

## NFR Question

### Question 1 — Expected Peak Concurrent Requests
What is the expected peak number of concurrent API requests (across all endpoints)?
This drives PHP-FPM pool sizing and ECS task CPU/memory allocation.

A) Low — up to 20 concurrent requests (small team / internal tooling use case)

B) Medium — up to 100 concurrent requests (moderate production load)

C) High — up to 500+ concurrent requests (high-traffic production; requires horizontal scaling from day one)

X) Other (please describe after [Answer]: tag below)

[Answer]: B
