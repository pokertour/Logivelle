<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class Streams extends ScopedTool
{
    protected string $name = 'list_streams';

    protected string $description = 'List streams, source types, authentication modes, retention, routing version and parser settings in an application.';
}
