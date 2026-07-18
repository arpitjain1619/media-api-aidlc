# Execution Plan

## Detailed Analysis Summary

### Change Impact Assessment

| Impact Area | Assessment |
|---|---|
| User-facing changes | Yes — new REST API with versioned endpoints (`/v1/`) |
| Structural changes | Yes — clean architecture (Domain / Application / Infrastructure layers) |
| Data model changes | Yes — DTOs for upload request, download response, JWT claims, error envelope |
| API changes | Yes — new endpoints: `POST /v1/auth/token`, `POST /v1/media`, `GET /v1/media/{key}` |
| NFR impact | Yes — Security Baseline (15 blocking rules), PBT Partial, Docker/LocalStack, ECS/Fargate |

### Risk Assessment

| Factor | Rating |
|---|---|
| **Risk Level** | Medium |
| **Rollback Complexity** | Easy (greenfield — delete and restart) |
| **Testing Complexity** | Moderate (security baseline + PBT partial enforcement) |

**Risk drivers:**
- Security Baseline enforced (15 blocking rules across all construction stages)
- Clean architecture layering adds structural complexity
- Docker + LocalStack integration must work seamlessly for local dev
- File uploads up to 5 GB require careful streaming (not in-memory) for S3 PUT

---

## Workflow Visualization

```mermaid
flowchart TD
    Start(["User Request"])

    subgraph INCEPTION["INCEPTION PHASE"]
        WD["Workspace Detection\nCOMPLETED"]
        RE["Reverse Engineering\nSKIPPED"]
        RA["Requirements Analysis\nCOMPLETED"]
        US["User Stories\nSKIPPED"]
        WP["Workflow Planning\nIN PROGRESS"]
        AD["Application Design\nEXECUTE"]
        UG["Units Generation\nEXECUTE"]
    end

    subgraph CONSTRUCTION["CONSTRUCTION PHASE - Per Unit Loop"]
        FD["Functional Design\nEXECUTE"]
        NFRA["NFR Requirements\nEXECUTE"]
        NFRD["NFR Design\nEXECUTE"]
        ID["Infrastructure Design\nEXECUTE"]
        CG["Code Generation\nEXECUTE"]
        BT["Build and Test\nEXECUTE"]
    end

    subgraph OPERATIONS["OPERATIONS PHASE"]
        OPS["Operations\nPLACEHOLDER"]
    end

    Start --> WD
    WD --> RE
    RE --> RA
    RA --> US
    US --> WP
    WP --> AD
    AD --> UG
    UG --> FD
    FD --> NFRA
    NFRA --> NFRD
    NFRD --> ID
    ID --> CG
    CG -.->|"Next Unit"| FD
    CG --> BT
    BT -.-> OPS
    BT --> End(["Complete"])

    style WD fill:#4CAF50,stroke:#1B5E20,stroke-width:3px,color:#fff
    style RE fill:#BDBDBD,stroke:#424242,stroke-width:2px,stroke-dasharray: 5 5,color:#000
    style RA fill:#4CAF50,stroke:#1B5E20,stroke-width:3px,color:#fff
    style US fill:#BDBDBD,stroke:#424242,stroke-width:2px,stroke-dasharray: 5 5,color:#000
    style WP fill:#4CAF50,stroke:#1B5E20,stroke-width:3px,color:#fff
    style AD fill:#FFA726,stroke:#E65100,stroke-width:3px,stroke-dasharray: 5 5,color:#000
    style UG fill:#FFA726,stroke:#E65100,stroke-width:3px,stroke-dasharray: 5 5,color:#000
    style FD fill:#FFA726,stroke:#E65100,stroke-width:3px,stroke-dasharray: 5 5,color:#000
    style NFRA fill:#FFA726,stroke:#E65100,stroke-width:3px,stroke-dasharray: 5 5,color:#000
    style NFRD fill:#FFA726,stroke:#E65100,stroke-width:3px,stroke-dasharray: 5 5,color:#000
    style ID fill:#FFA726,stroke:#E65100,stroke-width:3px,stroke-dasharray: 5 5,color:#000
    style CG fill:#4CAF50,stroke:#1B5E20,stroke-width:3px,color:#fff
    style BT fill:#4CAF50,stroke:#1B5E20,stroke-width:3px,color:#fff
    style OPS fill:#BDBDBD,stroke:#424242,stroke-width:2px,stroke-dasharray: 5 5,color:#000
    style Start fill:#CE93D8,stroke:#6A1B9A,stroke-width:3px,color:#000
    style End fill:#CE93D8,stroke:#6A1B9A,stroke-width:3px,color:#000
    style INCEPTION fill:#BBDEFB,stroke:#1565C0,stroke-width:3px,color:#000
    style CONSTRUCTION fill:#C8E6C9,stroke:#2E7D32,stroke-width:3px,color:#000
    style OPERATIONS fill:#FFF59D,stroke:#F57F17,stroke-width:3px,color:#000

    linkStyle default stroke:#333,stroke-width:2px
```

### Text Alternative

```
INCEPTION PHASE
  [DONE] Workspace Detection
  [SKIP] Reverse Engineering       — greenfield, no existing code
  [DONE] Requirements Analysis
  [SKIP] User Stories              — M2M API, no user personas
  [DONE] Workflow Planning
  [RUN]  Application Design        — new components, service layer, clean arch layers
  [RUN]  Units Generation          — 3 units: Foundation, Authentication, Media

CONSTRUCTION PHASE (per-unit loop x3)
  [RUN]  Functional Design         — DTOs, PBT-01 property identification
  [RUN]  NFR Requirements          — Security Baseline, PBT framework selection
  [RUN]  NFR Design                — Security patterns, logging, throttling, streaming
  [RUN]  Infrastructure Design     — S3, Docker, LocalStack, ECS/Fargate
  [RUN]  Code Generation           — PHP 8.4 + Laravel 13, always executes
  [RUN]  Build and Test            — PHPUnit + Eris PBT + Docker smoke tests

OPERATIONS PHASE
  [----] Operations                — placeholder
```

---

## Phases to Execute

### INCEPTION PHASE

- [x] Workspace Detection — COMPLETED
- [x] Reverse Engineering — SKIPPED (greenfield project, no existing code)
- [x] Requirements Analysis — COMPLETED
- [x] User Stories — SKIPPED
  - **Rationale**: Machine-to-machine API authenticated by `client_id`/`client_secret`. No user personas, no user journeys, no acceptance criteria requiring story format.
- [x] Workflow Planning — IN PROGRESS
- [ ] Application Design — **EXECUTE**
  - **Rationale**: New project with multiple new components spanning three clean architecture layers (Domain, Application, Infrastructure). Service layer design, component interfaces, and dependency graph must be defined before code generation.
- [ ] Units Generation — **EXECUTE**
  - **Rationale**: Three distinct units of work with sequential dependencies (Foundation must exist before Auth; Auth must exist before Media). Decomposition prevents context overload in a single code-generation pass.

### CONSTRUCTION PHASE (Per-Unit Loop — 3 units)

- [ ] Functional Design — **EXECUTE** (per unit)
  - **Rationale**: New DTOs, business rules (MIME validation, S3 key generation, JWT claims), and PBT-01 (property identification) is a blocking rule in partial PBT mode.
- [ ] NFR Requirements — **EXECUTE** (per unit)
  - **Rationale**: Security Baseline active (15 blocking rules). PBT-09 (framework selection) requires framework to be documented in tech stack decisions. Streaming strategy for 5 GB video uploads must be defined.
- [ ] NFR Design — **EXECUTE** (per unit)
  - **Rationale**: Security patterns must be incorporated into design: throttle middleware, structured logging with request-ID injection, S3 encryption configuration, JWT validation chain, CORS policy.
- [ ] Infrastructure Design — **EXECUTE** (per unit)
  - **Rationale**: S3 bucket/SDK configuration, Docker Compose with LocalStack S3 emulation, Nginx + PHP-FPM container config, ECS task definition outline, environment variable mapping.
- [ ] Code Generation — **EXECUTE** (always, per unit)
- [ ] Build and Test — **EXECUTE** (always, after all units)

### OPERATIONS PHASE

- [ ] Operations — PLACEHOLDER (future deployment and monitoring workflows)

---

## Proposed Unit Breakdown

### Unit 1 — Foundation

**Scope**: Laravel project scaffolding, clean architecture folder structure, Docker/LocalStack setup, cross-cutting middleware.

**Delivers**:
- Laravel 13 project with PHP 8.4 clean architecture structure
- `docker-compose.yml` with `app` (PHP-FPM), `nginx`, `localstack` services
- LocalStack S3 bucket bootstrap script
- Request ID middleware (injects `X-Request-ID` into every log entry)
- Global exception handler (generic error envelope, no stack traces)
- Structured JSON logging (stdout, SECURITY-03)
- Base response envelope helpers (`{"success": true/false, "data"/"error": {...}}`)
- API versioning route group (`/v1`)
- Scramble OpenAPI integration (`GET /docs/api.json`)

**Dependencies**: None

### Unit 2 — Authentication

**Scope**: Self-issued JWT via `POST /v1/auth/token`.

**Delivers**:
- Domain: `ClientCredentials` value object, `AuthToken` value object
- Application: `IssueTokenUseCase`
- Infrastructure: `JwtTokenAdapter` (tymon/jwt-auth), `AuthController`, `TokenRequest` Form Request
- Throttle middleware on token endpoint (SECURITY-12 brute-force protection)
- JWT validation middleware applied to all protected routes

**Dependencies**: Unit 1 (Foundation)

### Unit 3 — Media

**Scope**: File upload (`POST /v1/media`) and file download (`GET /v1/media/{key}`).

**Delivers**:
- Domain: `MediaFile` entity, `S3Key` value object, `StorageRepositoryInterface`, `FileValidatorInterface`
- Application: `UploadMediaUseCase`, `DownloadMediaUseCase`
- Infrastructure: `S3StorageAdapter` (streaming PUT for large files), `MimeTypeValidator`, `MediaController`, `UploadMediaRequest` Form Request
- Date-based S3 key generation: `{YYYY}/{MM}/{DD}/{uuid}.{ext}`
- MIME validation by file content inspection (not extension)
- Per-category size limits (images 20 MB, videos 5 GB)

**Dependencies**: Unit 1 (Foundation), Unit 2 (Auth middleware must protect these endpoints)

---

## Success Criteria

| Criterion | Detail |
|---|---|
| Primary Goal | Production-ready Laravel 13 / PHP 8.4 REST API with clean architecture |
| Key Deliverables | Working `/v1/auth/token`, `/v1/media` (upload), `/v1/media/{key}` (download) |
| Quality Gates | All Security Baseline rules compliant; PBT-02, 03, 07, 08, 09 passing; Docker Compose `up` with LocalStack working |
| Local Dev | `docker compose up` starts the full stack; `client_id`/`client_secret` from `.env`; S3 on LocalStack |
| Production | Documented ECS/Fargate deployment targeting real S3 |
