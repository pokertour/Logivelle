<?php

return [
    'endpoints' => array_values(array_filter(array_map(
        static fn ($value) => rtrim(trim($value), '/'),
        explode(',', env('LOGIVELLE_TICKET_ENDPOINTS', 'https://api.github.com,https://gitlab.com'))
    ))),
];
