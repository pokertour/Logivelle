<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class SearchLogs extends ScopedTool
{
    protected string $name = 'search_logs';

    protected string $description = 'Search up to 50 matching events, newest first. Use before_id to page.';
}
