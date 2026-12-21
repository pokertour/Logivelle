<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GeoTopCountries extends ScopedTool
{
    protected string $name = 'geo_top_countries';

    protected string $description = 'Top 25 countries by event count.';
}
