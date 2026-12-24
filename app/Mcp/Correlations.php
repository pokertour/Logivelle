<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class Correlations extends ScopedTool
{
    protected string $name = 'correlate_requests';

    protected string $description = 'Find matching request IDs across accessible streams and applications in the last ten minutes, anchored in the selected application.';
}
