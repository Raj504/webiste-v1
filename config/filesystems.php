<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application. Just store away!
    |
    */

    'default' => env('FILESYSTEM_DRIVER', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Gym Photo Disk
    |--------------------------------------------------------------------------
    |
    | Which disk gym photos are stored on. It stays on the local "public" disk
    | by default so a fresh checkout works with no extra setup. Set
    | GYM_IMAGES_DISK=r2 in the server's .env to use Cloudflare R2 instead.
    |
    | Only new uploads follow this setting. The database stores a path, not a
    | full URL, so switching disks means copying the existing files across to
    | the same paths - no database change.
    |
    */

    'gym_images' => env('GYM_IMAGES_DISK', 'public'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Here you may configure as many filesystem "disks" as you wish, and you
    | may even configure multiple disks of the same driver. Defaults have
    | been setup for each driver as an example of the required options.
    |
    | Supported Drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
        ],

        /*
         | Cloudflare R2. It speaks the S3 API, so it uses the same driver.
         |
         | Two things differ from real S3 and both matter:
         |
         | 1. There is no 'visibility' key here on purpose. R2 ignores the
         |    x-amz-acl header and answers "NotImplemented", so asking for
         |    public visibility makes every upload fail. Make the bucket itself
         |    public in the Cloudflare dashboard instead.
         | 2. R2 has no regions, so the region is always the literal "auto".
         |
         | R2_PUBLIC_URL is the address the browser loads photos from: either
         | the bucket's own .r2.dev address or a custom domain in front of it.
         */
        'r2' => [
            'driver' => 's3',
            'key' => env('R2_ACCESS_KEY_ID'),
            'secret' => env('R2_SECRET_ACCESS_KEY'),
            'region' => 'auto',
            'bucket' => env('R2_BUCKET'),
            'endpoint' => env('R2_ENDPOINT'),
            'url' => env('R2_PUBLIC_URL'),
            'use_path_style_endpoint' => true,
            'throw' => false,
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
