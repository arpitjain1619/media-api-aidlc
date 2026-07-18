# Unit of Work Plan

## Decomposition Approach

The application is a **single Laravel 13 monolith** with clean architecture layers.
Units of work are sequential **development batches** — not independently deployable services.
Each unit builds on the previous and must be complete before the next begins.

## Proposed Units (from Execution Plan + Application Design)

| Unit | Name | Core Deliverables |
|---|---|---|
| 1 | Foundation | Laravel scaffolding, clean arch folder structure, Docker/LocalStack, middleware, error handling, OpenAPI (Scramble) |
| 2 | Authentication | `POST /v1/auth/token`, `POST /v1/auth/refresh`, JWT issue/refresh, brute-force throttle |
| 3 | Media | `POST /v1/media` (upload), `GET /v1/media/{key}` (download), file validation, S3 adapter |

## Artifacts to Generate

- [x] `unit-of-work.md` — unit definitions, responsibilities, and code organisation strategy
- [x] `unit-of-work-dependency.md` — dependency matrix and sequencing rationale
- [x] `unit-of-work-story-map.md` — functional requirements mapped to units (no user stories in this project)

---

## Planning Questions

Please answer each question below by filling in the letter choice after the `[Answer]:` tag.

---

### Question 1 — Development Sequencing Model
How should units be developed relative to each other?

A) Strictly sequential — Unit 1 fully complete (code + tests passing) before Unit 2 begins
(safest; each unit is a stable foundation; recommended for solo development)

B) Overlapping — start Unit 2 once Unit 1's interfaces are defined, even if implementation is incomplete
(faster for teams; requires interface stubs / mocks for the next unit's dependencies)

X) Other (please describe after [Answer]: tag below)

[Answer]: B

---

### Question 2 — Unit Completion Gate
What must be true for a unit to be considered complete before moving to the next?

A) Code written + all unit tests passing (no integration tests required per unit)

B) Code written + unit tests + integration tests against LocalStack passing for that unit's endpoints

C) Code written + tests passing + Docker Compose `up` smoke test confirming the unit's endpoints respond correctly

X) Other (please describe after [Answer]: tag below)

[Answer]: B
