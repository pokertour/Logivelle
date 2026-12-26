<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ActivityReport extends ScopedTool
{
    protected string $name = 'activity_report';

    protected string $description = 'Compare the last closed UTC day, week or month with the previous period and rank streams and issue IDs.';
}
