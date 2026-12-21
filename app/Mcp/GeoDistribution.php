<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GeoDistribution extends ScopedTool
{
    protected string $name = 'geo_distribution';

    protected string $description = 'Event counts by country code.';
}
