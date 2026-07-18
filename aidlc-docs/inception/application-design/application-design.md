# Application Design — Consolidated

## Design Decisions

| Decision | Choice | Reference |
|---|---|---|
| Folder structure | `app/Domain/`, `app/Application/`, `app/Infrastructure/` | Q1=A |
| Value Objects / DTOs | PHP 8.4 `readonly class` | Q2=A |
| Download strategy | Stream through PHP via `StreamedResponse` + `fpassthru` | Q3=A |
| JWT token response | Access + refresh token pair; `POST /v1/auth/refresh` added | Q4=B |
| Storage interface split | Two interfaces: `UploadStorageInterface` + `DownloadStorageInterface` | Q5=B |

---

## Project Folder Structure

```
app/
+-- Domain/
|   +-- Auth/
|   |   +-- ValueObject/
|   |   |   +-- ClientCredentials.php
|   |   |   +-- AccessToken.php
|   |   |   +-- RefreshToken.php
|   |   +-- Exception/
|   |   |   +-- InvalidCredentialsException.php
|   |   |   +-- InvalidTokenException.php
|   |   +-- Contract/
|   |       +-- TokenGeneratorInterface.php
|   +-- Media/
|       +-- Entity/
|       |   +-- MediaFile.php
|       +-- ValueObject/
|       |   +-- S3Key.php
|       |   +-- MimeType.php
|       |   +-- FileSize.php
|       +-- Exception/
|       |   +-- InvalidMimeTypeException.php
|       |   +-- FileSizeLimitExceededException.php
|       |   +-- FileNotFoundException.php
|       |   +-- StorageException.php
|       +-- Contract/
|           +-- UploadStorageInterface.php
|           +-- DownloadStorageInterface.php
|           +-- FileValidatorInterface.php
+-- Application/
|   +-- Auth/
|   |   +-- UseCase/
|   |   |   +-- IssueTokenUseCase.php
|   |   |   +-- RefreshTokenUseCase.php
|   |   +-- DTO/
|   |       +-- IssueTokenCommand.php
|   |       +-- RefreshTokenCommand.php
|   |       +-- TokenPairResult.php
|   +-- Media/
|       +-- UseCase/
|       |   +-- UploadMediaUseCase.php
|       |   +-- DownloadMediaUseCase.php
|       +-- DTO/
|           +-- UploadMediaCommand.php
|           +-- UploadMediaResult.php
|           +-- DownloadMediaCommand.php
|           +-- DownloadMediaResult.php
+-- Infrastructure/
    +-- Auth/
    |   +-- Adapter/
    |   |   +-- JwtTokenAdapter.php
    |   +-- Http/
    |       +-- Controller/
    |       |   +-- AuthController.php
    |       +-- Request/
    |       |   +-- IssueTokenRequest.php
    |       |   +-- RefreshTokenRequest.php
    |       +-- Middleware/
    |           +-- JwtAuthMiddleware.php
    +-- Media/
    |   +-- Adapter/
    |   |   +-- S3StorageAdapter.php
    |   |   +-- MimeTypeValidator.php
    |   +-- Http/
    |       +-- Controller/
    |       |   +-- MediaController.php
    |       +-- Request/
    |           +-- UploadMediaRequest.php
    +-- Foundation/
        +-- Http/
        |   +-- Middleware/
        |   |   +-- RequestIdMiddleware.php
        |   +-- Response/
        |       +-- ApiResponse.php
        +-- Exception/
        |   +-- GlobalExceptionHandler.php
        +-- Provider/
            +-- AppServiceProvider.php
```

---

## Endpoints Summary

| Method | Path | Auth | Controller | Use Case |
|---|---|---|---|---|
| POST | `/v1/auth/token` | None (throttled) | `AuthController::token` | `IssueTokenUseCase` |
| POST | `/v1/auth/refresh` | None (throttled) | `AuthController::refresh` | `RefreshTokenUseCase` |
| POST | `/v1/media` | JWT Bearer | `MediaController::upload` | `UploadMediaUseCase` |
| GET | `/v1/media/{key}` | JWT Bearer | `MediaController::download` | `DownloadMediaUseCase` |
| GET | `/docs/api.json` | Configurable | Scramble built-in | N/A |

---

## Component Count Summary

| Layer | Count |
|---|---|
| Domain Value Objects | 5 (`ClientCredentials`, `AccessToken`, `RefreshToken`, `S3Key`, `MimeType`, `FileSize`) |
| Domain Entities | 1 (`MediaFile`) |
| Domain Interfaces | 4 (`TokenGeneratorInterface`, `UploadStorageInterface`, `DownloadStorageInterface`, `FileValidatorInterface`) |
| Domain Exceptions | 6 |
| Application Use Cases | 4 |
| Application DTOs | 7 |
| Infrastructure Adapters | 3 (`JwtTokenAdapter`, `S3StorageAdapter`, `MimeTypeValidator`) |
| Infrastructure Controllers | 2 |
| Infrastructure Form Requests | 3 |
| Infrastructure Middleware | 3 (`JwtAuthMiddleware`, `RequestIdMiddleware`, `ThrottleRequests`) |
| Infrastructure Helpers | 2 (`ApiResponse`, `GlobalExceptionHandler`) |

---

## Key Design Constraints (Security Baseline)

| Rule | Design Decision |
|---|---|
| SECURITY-05 | All input validated via Laravel Form Requests; MIME by `finfo` content inspection |
| SECURITY-08 | All routes except auth endpoints behind `JwtAuthMiddleware`; CORS configured to allowed origins only |
| SECURITY-09 | `GlobalExceptionHandler` returns generic messages; `APP_DEBUG=false` in production |
| SECURITY-11 | Auth endpoints throttled via `ThrottleRequests` middleware |
| SECURITY-15 | All S3 calls wrapped in try/catch; `GlobalExceptionHandler` as top-level safety net |

---

## References

- Detailed method signatures: `component-methods.md`
- Service orchestration flows: `services.md`
- Dependency matrix and data flow diagrams: `component-dependency.md`
- Full requirements: `../requirements/requirements.md`
