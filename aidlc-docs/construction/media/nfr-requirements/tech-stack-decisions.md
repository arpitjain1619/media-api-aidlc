# Tech Stack Decisions — Unit 3: Media

## No New Packages

All required functionality is covered by existing dependencies.

| Capability | Implementation | Package |
|---|---|---|
| S3 PutObject / GetObject / Multipart | `Aws\S3\S3Client` | `aws/aws-sdk-php ^3.319` (existing) |
| MIME type detection | `finfo_open(FILEINFO_MIME_TYPE)` | PHP built-in (`fileinfo` extension, already in Dockerfile) |
| UUID v4 for S3 key | `Ramsey\Uuid\Uuid::uuid4()` | `ramsey/uuid ^4.7` (existing) |
| Streaming download | `fpassthru()` + `StreamedResponse` | PHP built-in + Laravel (existing) |
| Multipart chunk reading | `fread($stream, 5_242_880)` | PHP built-in |

## S3Client Configuration

The S3Client is already bootstrapped in Foundation's Docker infrastructure (environment variables, LocalStack endpoint). The adapter receives a pre-configured client via DI.

```php
// AppServiceProvider — Unit 3 additions:
$this->app->singleton(S3Client::class, function (): S3Client {
    $config = [
        'version'     => 'latest',
        'region'      => config('filesystems.disks.s3.region', env('AWS_DEFAULT_REGION', 'us-east-1')),
        'credentials' => [
            'key'    => config('filesystems.disks.s3.key', env('AWS_ACCESS_KEY_ID')),
            'secret' => config('filesystems.disks.s3.secret', env('AWS_SECRET_ACCESS_KEY')),
        ],
    ];
    $endpoint = env('AWS_ENDPOINT');
    if ($endpoint !== null) {
        $config['endpoint']                = $endpoint;
        $config['use_path_style_endpoint'] = true;
    }
    return new S3Client($config);
});

$this->app->singleton(S3StorageAdapter::class, function () use ($app): S3StorageAdapter {
    return new S3StorageAdapter(
        client: $app->make(S3Client::class),
        bucket: env('AWS_S3_BUCKET', 'media-api-bucket'),
    );
});

$this->app->bind(UploadStorageInterface::class, S3StorageAdapter::class);
$this->app->bind(DownloadStorageInterface::class, S3StorageAdapter::class);
$this->app->bind(FileValidatorInterface::class, MimeTypeValidator::class);
```

## Streaming Strategy

**Upload**: PHP-FPM receives multipart/form-data; the file lands in a system temp directory (`/tmp`). `UploadedFile::getRealPath()` gives the temp path. The adapter opens an `fopen($path, 'rb')` stream and passes it directly to S3Client — no memory copy.

**Download**: `S3Client::getObject(['@http' => ['stream' => true]])` returns a `Psr7\Stream`. `.detach()` gives a PHP resource. `fpassthru()` writes it directly to the output buffer. Laravel's `StreamedResponse` ensures headers are sent before the callback runs, so Content-Length is correct.

## LocalStack Compatibility

`AWS_ENDPOINT=http://localstack:4566` + `use_path_style_endpoint=true` routes all S3 calls to LocalStack. The `init.sh` script (Foundation) already creates the bucket. No code changes between local and production.
