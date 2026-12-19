<?php

return [
    'root' => env('LOGIVELLE_ARCHIVE_ROOT', storage_path('app/archives')),
    's3_endpoint' => env('LOGIVELLE_S3_ENDPOINT'),
    'ftp_port' => (int) env('LOGIVELLE_FTP_PORT', 21),
    'ftp_hosts' => array_filter(array_map('trim', explode(',', env('LOGIVELLE_FTP_HOSTS', '')))),
];
