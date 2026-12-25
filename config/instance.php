<?php

return [
    'snapshots' => is_file(base_path('.logivelle-container')) ? '/data/snapshots' : storage_path('app/private/snapshots'),
    'geo' => env('LOGIVELLE_GEO_ROOT', is_file(base_path('.logivelle-container')) ? '/data/geo' : storage_path('app/private/geo')),
    'ingest_proxies' => env('LOGIVELLE_INGEST_PROXIES'),
    'ingest_proxy_secret' => env('LOGIVELLE_INGEST_PROXY_SECRET'),
    'github' => env('LOGIVELLE_GITHUB_TOKEN'),
];
