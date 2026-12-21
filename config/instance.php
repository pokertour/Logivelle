<?php

return [
    'geo' => env('LOGIVELLE_GEO_ROOT', storage_path('app/private/geo')),
    'ingest_proxies' => env('LOGIVELLE_INGEST_PROXIES'),
    'ingest_proxy_secret' => env('LOGIVELLE_INGEST_PROXY_SECRET'),
    'github' => env('LOGIVELLE_GITHUB_TOKEN'),
];
