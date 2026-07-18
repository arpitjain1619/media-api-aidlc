<?php

declare(strict_types=1);

namespace App\Infrastructure\Foundation\Provider;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Unit 2 — Authentication bindings
        $this->app->bind(
            \App\Domain\Auth\Contract\TokenGeneratorInterface::class,
            \App\Infrastructure\Auth\Adapter\JwtTokenAdapter::class,
        );
        $this->app->when(\App\Infrastructure\Auth\Adapter\JwtTokenAdapter::class)
            ->needs('$accessSecret')
            ->give(static fn () => (string) config('jwt.secret', ''));
        $this->app->when(\App\Infrastructure\Auth\Adapter\JwtTokenAdapter::class)
            ->needs('$refreshSecret')
            ->give(static fn () => (string) config('jwt.refresh_secret', ''));
        $this->app->when(\App\Infrastructure\Auth\Adapter\JwtTokenAdapter::class)
            ->needs('$accessTtlMin')
            ->give(static fn () => (int) config('jwt.ttl', 15));
        $this->app->when(\App\Infrastructure\Auth\Adapter\JwtTokenAdapter::class)
            ->needs('$refreshTtlMin')
            ->give(static fn () => (int) config('jwt.refresh_ttl', 10080));

        // Unit 3 — Media storage bindings
        $this->app->singleton(\Aws\S3\S3Client::class, static function (): \Aws\S3\S3Client {
            $config = [
                'version'     => 'latest',
                'region'      => env('AWS_DEFAULT_REGION', 'us-east-1'),
            ];
            if (env('AWS_ACCESS_KEY_ID')) {
                $config['credentials'] = [
                    'key'    => env('AWS_ACCESS_KEY_ID'),
                    'secret' => env('AWS_SECRET_ACCESS_KEY', ''),
                ];
            }
            if ($endpoint = env('AWS_ENDPOINT')) {
                $config['endpoint']                = $endpoint;
                $config['use_path_style_endpoint'] = true;
            }
            return new \Aws\S3\S3Client($config);
        });

        $this->app->singleton(
            \App\Infrastructure\Media\Adapter\S3StorageAdapter::class,
            static fn ($app) => new \App\Infrastructure\Media\Adapter\S3StorageAdapter(
                client: $app->make(\Aws\S3\S3Client::class),
                bucket: (string) env('AWS_S3_BUCKET', 'media-api-bucket'),
            )
        );

        $this->app->bind(
            \App\Domain\Media\Contract\UploadStorageInterface::class,
            \App\Infrastructure\Media\Adapter\S3StorageAdapter::class,
        );
        $this->app->bind(
            \App\Domain\Media\Contract\DownloadStorageInterface::class,
            \App\Infrastructure\Media\Adapter\S3StorageAdapter::class,
        );
        $this->app->bind(
            \App\Domain\Media\Contract\FileValidatorInterface::class,
            \App\Infrastructure\Media\Adapter\MimeTypeValidator::class,
        );
    }

    public function boot(): void {}
}
