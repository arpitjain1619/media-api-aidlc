# Application Design Plan

## Design Artifacts to Produce

- [ ] `components.md` — component definitions and responsibilities per clean-arch layer
- [ ] `component-methods.md` — method signatures and I/O types (business rules detailed in Functional Design)
- [ ] `services.md` — application service / use-case definitions and orchestration patterns
- [ ] `component-dependency.md` — dependency relationships and data flow
- [ ] `application-design.md` — consolidated design document

---

## Design Questions

Please answer each question below by filling in the letter choice after the `[Answer]:` tag.

---

### Question 1 — Clean Architecture Folder Structure
Where should the clean architecture layers live within the Laravel 13 project?

A) Under `app/` using sub-namespaces — `app/Domain/`, `app/Application/`, `app/Infrastructure/`
(keeps everything inside Laravel's default `app/` namespace; minimal config change)

B) Under a top-level `src/` directory — `src/Domain/`, `src/Application/`, `src/Infrastructure/`
(separates application code from Laravel's own `app/` scaffolding; requires composer autoload update)

C) Hybrid — domain and application layers in `src/`, infrastructure (controllers, requests, providers) in `app/`
(most idiomatic for Laravel while keeping pure layers fully framework-free)

X) Other (please describe after [Answer]: tag below)

[Answer]: A

---

### Question 2 — PHP 8.4 Readonly Classes for Value Objects and DTOs
Should PHP 8.4 `readonly` classes be used for Value Objects and Data Transfer Objects?

A) Yes — use `readonly class` for all Value Objects and DTOs
(immutability enforced by the language; no setters needed; clean and modern)

B) No — use standard classes with private constructor and public getters
(more familiar pattern; easier to mock in tests)

X) Other (please describe after [Answer]: tag below)

[Answer]: A

---

### Question 3 — File Download Strategy
How should `GET /v1/media/{key}` serve the file to the client?

A) Stream through PHP — the API fetches the object from S3 and pipes the response body to the client
(content stays private behind auth; works for all file sizes but adds PHP memory/CPU pressure for large videos)

B) Pre-signed URL redirect — the API generates a short-lived S3 pre-signed URL and returns HTTP 302
(offloads bandwidth and latency to S3; client downloads directly; simpler for large videos)

C) Pre-signed URL in response body — returns `{"success": true, "data": {"url": "...", "expires_at": "..."}}` with HTTP 200
(client decides when/how to use the URL; no redirect magic; most explicit contract)

X) Other (please describe after [Answer]: tag below)

[Answer]: A

---

### Question 4 — JWT Token Response: Access Token Only vs Token Pair
Should the `POST /v1/auth/token` endpoint return an access token only, or an access + refresh token pair?

A) Access token only — single signed JWT, TTL configured via `JWT_TTL` env var
(simpler; stateless; client must re-authenticate when it expires)

B) Access + refresh token pair — short-lived access token (e.g., 15 min) + longer-lived refresh token (e.g., 7 days); expose `POST /v1/auth/refresh`
(better security hygiene; access token exposure window is limited)

X) Other (please describe after [Answer]: tag below)

[Answer]: B

---

### Question 5 — Storage Interface Granularity (ISP)
How should the storage abstraction be split to follow the Interface Segregation Principle?

A) Single interface — `MediaStorageRepositoryInterface` with `upload(...)` and `download(...)` methods
(simpler; both use cases share one contract)

B) Two interfaces — `UploadStorageInterface` and `DownloadStorageInterface`, both implemented by `S3StorageAdapter`
(strict ISP compliance; upload use case only sees upload method; download use case only sees download method)

X) Other (please describe after [Answer]: tag below)

[Answer]: B
