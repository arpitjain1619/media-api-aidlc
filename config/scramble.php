<?php

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;

$docsMiddleware = env('DOCS_PUBLIC', false)
    ? []
    : ['auth:api'];

return [
    /*
     * API route prefix scanned by Scramble for endpoint discovery.
     */
    'api_path' => 'v1',

    'api_domain' => null,

    /*
     * The path where the OpenAPI JSON spec is served.
     * Access: GET /docs/api.json
     */
    'export_path' => 'docs/api.json',

    'info' => [
        'version'     => env('API_VERSION', '1.0.0'),
        'description' => 'Media API — upload and download image/video files via AWS S3.',
    ],

    /*
     * Middleware applied to the docs endpoint.
     * Controlled by DOCS_PUBLIC env var (BR-06):
     *   DOCS_PUBLIC=true  → public (local dev)
     *   DOCS_PUBLIC=false → requires valid JWT (production default)
     */
    'middleware' => $docsMiddleware,

    'servers' => null,

    'extensions' => [],
];
