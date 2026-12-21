<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class Dashboards extends ScopedTool
{
    protected string $name = 'list_dashboards';

    protected string $description = 'Read personal and shared saved filters and dashboards for an application.';
}
