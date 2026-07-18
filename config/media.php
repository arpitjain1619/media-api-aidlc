<?php

return [
    'allowed_mime_types' => [
        'image' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'video' => ['video/mp4', 'video/quicktime', 'video/x-msvideo'],
    ],

    'size_limits' => [
        'image' => 20 * 1024 * 1024,        // 20 MB
        'video' => 5 * 1024 * 1024 * 1024,  // 5 GB
    ],
];
