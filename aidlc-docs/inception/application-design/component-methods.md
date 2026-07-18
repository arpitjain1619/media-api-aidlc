# Component Methods

> Method signatures and I/O types are defined here.
> Detailed business rules (validation logic, algorithms, edge cases) are defined in Functional Design (Construction phase).

---

## Domain Layer

### `ClientCredentials` (readonly class)

```php
namespace App\Domain\Auth\ValueObject;

readonly class ClientCredentials
{
    public function __construct(
        public readonly string $clientId,
        public readonly string $clientSecret,
    );
    // Throws \InvalidArgumentException if either field is empty
}
```

### `AccessToken` (readonly class)

```php
namespace App\Domain\Auth\ValueObject;

readonly class AccessToken
{
    public function __construct(
        public readonly string $token,
        public readonly \DateTimeImmutable $expiresAt,
    );
}
```

### `RefreshToken` (readonly class)

```php
namespace App\Domain\Auth\ValueObject;

readonly class RefreshToken
{
    public function __construct(
        public readonly string $token,
        public readonly \DateTimeImmutable $expiresAt,
    );
}
```

### `TokenGeneratorInterface`

```php
namespace App\Domain\Auth\Contract;

interface TokenGeneratorInterface
{
    // Issues a new access + refresh token pair for the given subject
    public function issue(string $subject): TokenPair;

    // Validates an access token; throws InvalidTokenException on failure
    public function validateAccess(string $token): string; // returns subject

    // Validates a refresh token and issues a new pair; throws InvalidTokenException on failure
    public function refresh(string $refreshToken): TokenPair;
}
```

> `TokenPair` is a simple struct: `{ accessToken: AccessToken, refreshToken: RefreshToken }`

---

### `S3Key` (readonly class)

```php
namespace App\Domain\Media\ValueObject;

readonly class S3Key
{
    public function __construct(
        public readonly string $value, // e.g., "2026/06/10/uuid.jpg"
    );

    // Factory: generates a new key from upload date + UUID + extension
    public static function generate(\DateTimeImmutable $uploadedAt, string $extension): self;

    // Returns the file extension component
    public function extension(): string;
}
```

### `MimeType` (readonly class)

```php
namespace App\Domain\Media\ValueObject;

readonly class MimeType
{
    public function __construct(
        public readonly string $value, // e.g., "image/jpeg"
    );
    // Throws InvalidMimeTypeException if not in allowlist

    public function isImage(): bool;
    public function isVideo(): bool;
    public function toExtension(): string; // e.g., "image/jpeg" -> "jpg"
}
```

### `FileSize` (readonly class)

```php
namespace App\Domain\Media\ValueObject;

readonly class FileSize
{
    public function __construct(
        public readonly int $bytes,
        public readonly MimeType $mimeType,
    );
    // Throws FileSizeLimitExceededException if bytes exceed per-category limit
}
```

### `MediaFile` (entity)

```php
namespace App\Domain\Media\Entity;

class MediaFile
{
    public function __construct(
        public readonly MimeType $mimeType,
        public readonly FileSize $size,
        public readonly \DateTimeImmutable $uploadedAt,
        private readonly mixed $stream, // PHP resource
    );

    public function stream(): mixed; // returns the resource handle
}
```

### `UploadStorageInterface`

```php
namespace App\Domain\Media\Contract;

interface UploadStorageInterface
{
    // Streams a file to storage under the given key
    // Throws StorageException on failure
    public function upload(S3Key $key, mixed $stream, MimeType $mimeType, int $sizeBytes): void;
}
```

### `DownloadStorageInterface`

```php
namespace App\Domain\Media\Contract;

interface DownloadStorageInterface
{
    // Returns a readable stream for the given key
    // Throws FileNotFoundException if key does not exist
    // Throws StorageException on other failures
    public function download(S3Key $key): DownloadResult;
}
```

> `DownloadResult` is a simple struct: `{ stream: resource, mimeType: string, contentLength: int }`

### `FileValidatorInterface`

```php
namespace App\Domain\Media\Contract;

interface FileValidatorInterface
{
    // Inspects file content, validates MIME type and size, returns MediaFile entity
    // Throws InvalidMimeTypeException or FileSizeLimitExceededException on failure
    public function validate(mixed $uploadedFile, \DateTimeImmutable $uploadedAt): MediaFile;
}
```

---

## Application Layer

### `IssueTokenUseCase`

```php
namespace App\Application\Auth\UseCase;

class IssueTokenUseCase
{
    public function __construct(private readonly TokenGeneratorInterface $tokenGenerator);

    // Returns TokenPairResult; throws InvalidCredentialsException if credentials don't match
    public function execute(IssueTokenCommand $command): TokenPairResult;
}
```

### `RefreshTokenUseCase`

```php
namespace App\Application\Auth\UseCase;

class RefreshTokenUseCase
{
    public function __construct(private readonly TokenGeneratorInterface $tokenGenerator);

    // Returns new TokenPairResult; throws InvalidTokenException if refresh token is invalid/expired
    public function execute(RefreshTokenCommand $command): TokenPairResult;
}
```

### `IssueTokenCommand` (readonly class)

```php
readonly class IssueTokenCommand
{
    public function __construct(
        public readonly string $clientId,
        public readonly string $clientSecret,
    );
}
```

### `RefreshTokenCommand` (readonly class)

```php
readonly class RefreshTokenCommand
{
    public function __construct(
        public readonly string $refreshToken,
    );
}
```

### `TokenPairResult` (readonly class)

```php
readonly class TokenPairResult
{
    public function __construct(
        public readonly string $accessToken,
        public readonly string $refreshToken,
        public readonly int $expiresIn,   // seconds until access token expires
        public readonly string $tokenType, // "Bearer"
    );
}
```

---

### `UploadMediaUseCase`

```php
namespace App\Application\Media\UseCase;

class UploadMediaUseCase
{
    public function __construct(
        private readonly FileValidatorInterface $validator,
        private readonly UploadStorageInterface $storage,
    );

    // Validates, generates key, uploads; returns UploadMediaResult
    // Throws InvalidMimeTypeException, FileSizeLimitExceededException, StorageException
    public function execute(UploadMediaCommand $command): UploadMediaResult;
}
```

### `DownloadMediaUseCase`

```php
namespace App\Application\Media\UseCase;

class DownloadMediaUseCase
{
    public function __construct(
        private readonly DownloadStorageInterface $storage,
    );

    // Resolves key, fetches stream; returns DownloadMediaResult
    // Throws FileNotFoundException, StorageException
    public function execute(DownloadMediaCommand $command): DownloadMediaResult;
}
```

### `UploadMediaCommand` (readonly class)

```php
readonly class UploadMediaCommand
{
    public function __construct(
        public readonly mixed $stream,                     // PHP resource
        public readonly string $mimeType,
        public readonly int $sizeBytes,
        public readonly \DateTimeImmutable $uploadedAt,
    );
}
```

### `UploadMediaResult` (readonly class)

```php
readonly class UploadMediaResult
{
    public function __construct(
        public readonly string $s3Key,
    );
}
```

### `DownloadMediaCommand` (readonly class)

```php
readonly class DownloadMediaCommand
{
    public function __construct(
        public readonly string $s3Key,
    );
}
```

### `DownloadMediaResult` (readonly class)

```php
readonly class DownloadMediaResult
{
    public function __construct(
        public readonly mixed $stream,        // PHP resource
        public readonly string $mimeType,
        public readonly int $contentLength,
    );
}
```

---

## Infrastructure Layer

### `JwtTokenAdapter`

```php
// Implements TokenGeneratorInterface
public function issue(string $subject): TokenPair;
public function validateAccess(string $token): string;
public function refresh(string $refreshToken): TokenPair;
```

### `S3StorageAdapter`

```php
// Implements UploadStorageInterface + DownloadStorageInterface
public function upload(S3Key $key, mixed $stream, MimeType $mimeType, int $sizeBytes): void;
public function download(S3Key $key): DownloadResult;
```

### `MimeTypeValidator`

```php
// Implements FileValidatorInterface
public function validate(mixed $uploadedFile, \DateTimeImmutable $uploadedAt): MediaFile;
```

### `AuthController`

```php
public function token(IssueTokenRequest $request): JsonResponse;    // POST /v1/auth/token
public function refresh(RefreshTokenRequest $request): JsonResponse; // POST /v1/auth/refresh
```

### `MediaController`

```php
public function upload(UploadMediaRequest $request): JsonResponse;       // POST /v1/media
public function download(string $key, Request $request): StreamedResponse; // GET /v1/media/{key}
```

### `ApiResponse`

```php
public static function success(mixed $data, int $status = 200): JsonResponse;
public static function error(string $code, string $message, array $details = [], int $status = 400): JsonResponse;
```

### `RequestIdMiddleware`

```php
public function handle(Request $request, Closure $next): Response;
// Generates UUID v4 if X-Request-ID header absent
// Injects into Log::withContext(['request_id' => ...])
// Passes X-Request-ID through in response headers
```
