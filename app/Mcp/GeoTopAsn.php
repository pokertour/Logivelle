<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GeoTopAsn extends ScopedTool
{
    protected string $name = 'geo_top_asn';

    protected string $description = 'Top 25 network ASNs by event count.';
}
