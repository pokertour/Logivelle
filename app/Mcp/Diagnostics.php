<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class Diagnostics extends ScopedTool
{
    protected string $name = 'agent_diagnostics';

    protected string $description = 'Recent collection diagnostics for the application. Requires developer or administrator access.';
}
