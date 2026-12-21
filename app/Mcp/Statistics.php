<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class Statistics extends ScopedTool
{
    protected string $name = 'log_statistics';

    protected string $description = 'Count filtered events and group the top 25 values by field.';
}
