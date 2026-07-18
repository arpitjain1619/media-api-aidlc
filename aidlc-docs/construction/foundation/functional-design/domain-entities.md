# Domain Entities & Interfaces — Unit 1: Foundation

> Foundation defines and stubs all Domain-layer contracts. Implementations are provided in Units 2 and 3.
> No business entities are owned by Foundation itself — it owns only the shared contracts and infrastructure.

---

## Domain Contracts (Stubs defined in Unit 1)

### `App\Domain\Auth\Contract\TokenGeneratorInterface`

```php
namespace App\Domain\Auth\Contract;

interface TokenGeneratorInterface
{
    public function issue(string $subject): TokenPair;
    public function validateAccess(string $token): string;
    public function refresh(string $refreshToken): TokenPair;
}
```

**Ownership**: Defined here (Unit 1). Implemented by `JwtTokenAdapter` in Unit 2.

---

### `App\Domain\Media\Contract\UploadStorageInterface`

```php
namespace App\Domain\Media\Contract;

interface UploadStorageInterface
{
    public function upload(
        \App\Domain\Media\ValueObject\S3Key $key,
        mixed $stream,
        \App\Domain\Media\ValueObject\MimeType $mimeType,
        int $sizeBytes
    ): void;
}
```

**Ownership**: Defined here (Unit 1). Implemented by `S3StorageAdapter` in Unit 3.

---

### `App\Domain\Media\Contract\DownloadStorageInterface`

```php
namespace App\Domain\Media\Contract;

interface DownloadStorageInterface
{
    public function download(\App\Domain\Media\ValueObject\S3Key $key): DownloadResult;
}
```

**Ownership**: Defined here (Unit 1). Implemented by `S3StorageAdapter` in Unit 3.

---

### `App\Domain\Media\Contract\FileValidatorInterface`

```php
namespace App\Domain\Media\Contract;

interface FileValidatorInterface
{
    public function validate(
        mixed $uploadedFile,
        \DateTimeImmutable $uploadedAt
    ): \App\Domain\Media\Entity\MediaFile;
}
```

**Ownership**: Defined here (Unit 1). Implemented by `MimeTypeValidator` in Unit 3.

---

## Shared Value Objects (Supporting structs — defined in Unit 1 for use across units)

### `TokenPair`

Simple data struct returned by `TokenGeneratorInterface::issue()` and `::refresh()`:

```php
namespace App\Domain\Auth\ValueObject;

readonly class TokenPair
{
    public function __construct(
        public readonly AccessToken $accessToken,
        public readonly RefreshToken $refreshToken,
    ) {}
}
```

### `DownloadResult`

Simple data struct returned by `DownloadStorageInterface::download()`:

```php
namespace App\Domain\Media\ValueObject;

readonly class DownloadResult
{
    public function __construct(
        public readonly mixed $stream,
        public readonly string $mimeType,
        public readonly int $contentLength,
    ) {}
}
```

---

## Exception Hierarchy (all defined in Unit 1)

```
\RuntimeException
  +-- App\Domain\Auth\Exception\InvalidCredentialsException
  +-- App\Domain\Auth\Exception\InvalidTokenException
  +-- App\Domain\Media\Exception\InvalidMimeTypeException
  +-- App\Domain\Media\Exception\FileSizeLimitExceededException
  +-- App\Domain\Media\Exception\FileNotFoundException
  +-- App\Domain\Media\Exception\StorageException
```

All are simple marker exceptions with a string message constructor. No extra properties needed — the `GlobalExceptionHandler` maps by class.
