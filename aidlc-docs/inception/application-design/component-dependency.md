# Component Dependencies

## Dependency Rules

| Layer | May depend on | Must NOT depend on |
|---|---|---|
| Domain | Nothing (pure PHP) | Application, Infrastructure, Laravel, AWS SDK |
| Application | Domain interfaces and VOs only | Infrastructure, Laravel, AWS SDK |
| Infrastructure | Domain + Application + Laravel + AWS SDK | Nothing restricted |

---

## Dependency Matrix

### Auth Flow

```
POST /v1/auth/token
POST /v1/auth/refresh

Infrastructure/Auth/Http/Controller/AuthController
  |-- depends on --> Application/Auth/UseCase/IssueTokenUseCase
  |                    |-- depends on --> Domain/Auth/Contract/TokenGeneratorInterface (abstraction)
  |                    |-- depends on --> Domain/Auth/ValueObject/ClientCredentials
  |                    |-- depends on --> Application/Auth/DTO/IssueTokenCommand
  |                    `-- depends on --> Application/Auth/DTO/TokenPairResult
  |
  |-- depends on --> Application/Auth/UseCase/RefreshTokenUseCase
  |                    |-- depends on --> Domain/Auth/Contract/TokenGeneratorInterface (abstraction)
  |                    |-- depends on --> Application/Auth/DTO/RefreshTokenCommand
  |                    `-- depends on --> Application/Auth/DTO/TokenPairResult
  |
  `-- depends on --> Infrastructure/Foundation/Http/Response/ApiResponse

Infrastructure/Auth/Adapter/JwtTokenAdapter
  `-- implements --> Domain/Auth/Contract/TokenGeneratorInterface
```

### Media Upload Flow

```
POST /v1/media

Infrastructure/Media/Http/Controller/MediaController
  |-- depends on --> Application/Media/UseCase/UploadMediaUseCase
  |                    |-- depends on --> Domain/Media/Contract/FileValidatorInterface (abstraction)
  |                    |-- depends on --> Domain/Media/Contract/UploadStorageInterface (abstraction)
  |                    |-- depends on --> Domain/Media/ValueObject/S3Key
  |                    |-- depends on --> Application/Media/DTO/UploadMediaCommand
  |                    `-- depends on --> Application/Media/DTO/UploadMediaResult
  |
  `-- depends on --> Infrastructure/Foundation/Http/Response/ApiResponse

Infrastructure/Media/Adapter/MimeTypeValidator
  `-- implements --> Domain/Media/Contract/FileValidatorInterface

Infrastructure/Media/Adapter/S3StorageAdapter
  `-- implements --> Domain/Media/Contract/UploadStorageInterface
```

### Media Download Flow

```
GET /v1/media/{key}

Infrastructure/Media/Http/Controller/MediaController
  |-- depends on --> Application/Media/UseCase/DownloadMediaUseCase
  |                    |-- depends on --> Domain/Media/Contract/DownloadStorageInterface (abstraction)
  |                    |-- depends on --> Domain/Media/ValueObject/S3Key
  |                    |-- depends on --> Application/Media/DTO/DownloadMediaCommand
  |                    `-- depends on --> Application/Media/DTO/DownloadMediaResult
  `-- returns --> StreamedResponse (Laravel)

Infrastructure/Media/Adapter/S3StorageAdapter
  `-- implements --> Domain/Media/Contract/DownloadStorageInterface
```

---

## Full Dependency Graph

```
+---------------------------+     +---------------------------+     +---------------------------+
|      DOMAIN LAYER         |     |    APPLICATION LAYER      |     |   INFRASTRUCTURE LAYER    |
|---------------------------|     |---------------------------|     |---------------------------|
|                           |     |                           |     |                           |
| Auth:                     |<----| IssueTokenUseCase         |<----| AuthController            |
|  ClientCredentials (VO)   |     | RefreshTokenUseCase       |     | JwtTokenAdapter           |
|  AccessToken (VO)         |     |                           |     | IssueTokenRequest         |
|  RefreshToken (VO)        |     | uses:                     |     | RefreshTokenRequest       |
|  TokenGeneratorInterface  |     |  TokenGeneratorInterface  |     | JwtAuthMiddleware         |
|  InvalidCredentials (Ex)  |     |  IssueTokenCommand (DTO)  |     |                           |
|                           |     |  RefreshTokenCommand (DTO)|     |                           |
|                           |     |  TokenPairResult (DTO)    |     |                           |
|                           |     |                           |     |                           |
| Media:                    |<----| UploadMediaUseCase        |<----| MediaController           |
|  MediaFile (Entity)       |     | DownloadMediaUseCase      |     | S3StorageAdapter          |
|  S3Key (VO)               |     |                           |     | MimeTypeValidator         |
|  MimeType (VO)            |     | uses:                     |     | UploadMediaRequest        |
|  FileSize (VO)            |     |  FileValidatorInterface   |     |                           |
|  UploadStorageInterface   |     |  UploadStorageInterface   |     |                           |
|  DownloadStorageInterface |     |  DownloadStorageInterface |     |                           |
|  FileValidatorInterface   |     |  UploadMediaCommand (DTO) |     |                           |
|  InvalidMimeType (Ex)     |     |  UploadMediaResult (DTO)  |     |                           |
|  FileSizeExceeded (Ex)    |     |  DownloadMediaCommand(DTO)|     |                           |
|                           |     |  DownloadMediaResult (DTO)|     |                           |
+---------------------------+     +---------------------------+     +---------------------------+
                                                                    |                           |
                                                                    | Foundation:               |
                                                                    |  RequestIdMiddleware      |
                                                                    |  ApiResponse              |
                                                                    |  GlobalExceptionHandler   |
                                                                    |  AppServiceProvider       |
                                                                    +---------------------------+
```

---

## Data Flow Diagrams

### Upload Flow

```
Client
  | POST /v1/media (multipart/form-data)
  v
[JwtAuthMiddleware] -- validates Bearer token --> 401 if invalid
  |
[RequestIdMiddleware] -- injects X-Request-ID
  |
[UploadMediaRequest] -- validates file field present
  |
[MediaController.upload()]
  | builds UploadMediaCommand { stream, mimeType, sizeBytes, uploadedAt }
  v
[UploadMediaUseCase.execute()]
  | 1. FileValidatorInterface.validate() -- MIME + size check
  |    -- InvalidMimeTypeException / FileSizeLimitExceededException --> 422
  | 2. S3Key::generate(uploadedAt, extension)
  | 3. UploadStorageInterface.upload(key, stream, mimeType, sizeBytes)
  |    -- StorageException --> 500
  | 4. return UploadMediaResult { s3Key }
  v
[MediaController]
  | ApiResponse::success({ key: s3Key }, 201)
  v
Client receives { "success": true, "data": { "key": "2026/06/10/uuid.jpg" } }
```

### Download Flow

```
Client
  | GET /v1/media/{key}
  v
[JwtAuthMiddleware] -- validates Bearer token --> 401 if invalid
  |
[RequestIdMiddleware]
  |
[MediaController.download()]
  | builds DownloadMediaCommand { s3Key }
  v
[DownloadMediaUseCase.execute()]
  | 1. DownloadStorageInterface.download(S3Key)
  |    -- FileNotFoundException --> 404
  |    -- StorageException --> 500
  | 2. return DownloadMediaResult { stream, mimeType, contentLength }
  v
[MediaController]
  | StreamedResponse with Content-Type, Content-Length
  | callback: fpassthru($stream) -- pipes S3 body to HTTP response, no buffering
  v
Client receives streamed file bytes
```

### Auth Flow

```
Client
  | POST /v1/auth/token { client_id, client_secret }
  v
[ThrottleRequests] -- 5 attempts/min per IP (SECURITY-12)
  |
[IssueTokenRequest] -- validates fields present
  |
[AuthController.token()]
  | builds IssueTokenCommand { clientId, clientSecret }
  v
[IssueTokenUseCase.execute()]
  | 1. ClientCredentials VO construction -- validates non-empty
  | 2. Compare against env vars
  |    -- mismatch --> InvalidCredentialsException --> 401
  | 3. TokenGeneratorInterface::issue(clientId)
  | 4. return TokenPairResult
  v
[AuthController]
  | ApiResponse::success({ token, refresh_token, expires_in, token_type })
  v
Client receives JWT pair
```
