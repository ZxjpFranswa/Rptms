<?php

return [
    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Dedicated Document & Attachment Storage Disk
    |--------------------------------------------------------------------------
    | Defaults to "local" (storage/app/private) for development and tests.
    | Set FILESYSTEM_DOCUMENTS_DISK=s3 in production to isolate taxpayer
    | documents on AWS S3, Cloudflare R2, DigitalOcean Spaces, or on-premise
    | MinIO without consuming application server disk space.
    */
    'documents_disk' => env('FILESYSTEM_DOCUMENTS_DISK', env('FILESYSTEM_DISK', 'local')),

    /*
    |--------------------------------------------------------------------------
    | Optional Nginx X-Accel-Redirect Offload Prefix (Local / NAS Disk)
    |--------------------------------------------------------------------------
    | When behind Nginx with an internal location pointing to storage/app/private
    | (e.g. "/internal-documents"), setting this offloads file streaming from
    | PHP-FPM workers directly to Nginx after Laravel authorization passes.
    */
    'documents_accel_redirect_prefix' => env('DOCUMENTS_ACCEL_REDIRECT_PREFIX', ''),

    /*
    |--------------------------------------------------------------------------
    | Upload Quotas & Rate Limits (20k+ Taxpayer Scalability Protection)
    |--------------------------------------------------------------------------
    */
    'upload_rate_limit_per_minute' => (int) env('UPLOAD_RATE_LIMIT_PER_MINUTE', 30),
    'max_application_storage_mb' => (int) env('MAX_APPLICATION_STORAGE_MB', 50),
    'max_land_photos_per_application' => (int) env('MAX_LAND_PHOTOS_PER_APPLICATION', 10),

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
        ],
        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
        ],
        // S3-compatible object storage (AWS S3, Cloudflare R2, MinIO, Spaces)
        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION', 'auto'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'visibility' => 'private',
            'throw' => false,
        ],
    ],
    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],
];
