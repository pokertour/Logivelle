<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GeoSearch extends ScopedTool
{
    protected string $name = 'geo_search';

    protected string $description = 'Search enriched events, for example geo.country_code:FR. Returns at most 50 events.';
}
