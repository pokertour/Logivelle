<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class Insights extends ScopedTool
{
    protected string $name = 'log_insights';

    protected string $description = 'Analyze the last ten minutes of traffic, authentication failures and error patterns plus recent deployment comparisons. Indicators are heuristic.';
}
