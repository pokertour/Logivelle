<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class Anomalies extends ScopedTool
{
    protected string $name = 'detect_anomalies';

    protected string $description = 'Review explained traffic, error, stream and geographic anomalies. Scores indicate review priority only.';
}
