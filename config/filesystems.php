<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Task Attachments Disk
    |--------------------------------------------------------------------------
    |
    | Where images attached to tasks are stored. Use "s3" with any
    | S3-compatible bucket (Backblaze B2's free 10 GB works well) in
    | production, since the server's own disk does not survive deploys.
    |
    */

    'attachments_disk' => env('ATTACHMENTS_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            // ATTACHMENTS_KEY_ID wins, so a bucket key can be set even when an
            // integration (such as Neon on Vercel) already owns AWS_ACCESS_KEY_ID.
            'key' => env('ATTACHMENTS_KEY_ID', env('AWS_ACCESS_KEY_ID')),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            // Accept an endpoint pasted without its scheme, such as
            // s3.us-east-005.backblazeb2.com, since the AWS SDK requires a full URI.
            'endpoint' => (static fn (?string $endpoint): ?string => $endpoint === null || $endpoint === '' || str_contains($endpoint, '://')
                ? ($endpoint ?: null)
                : 'https://'.$endpoint)(env('AWS_ENDPOINT')),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            // Only send checksums when an operation needs them, so S3-compatible
            // stores such as Backblaze B2 accept uploads from newer AWS SDKs.
            'request_checksum_calculation' => 'when_required',
            'response_checksum_validation' => 'when_required',
            'throw' => false,
            'report' => true,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
