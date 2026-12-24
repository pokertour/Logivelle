<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class MonitorHistory extends ScopedTool
{
    protected string $name = 'monitor_history';

    protected string $description = 'Read up to 50 monitors with recent state changes, thresholds and maintenance intervals.';
}
