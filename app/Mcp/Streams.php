<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class Streams extends ScopedTool
{
    protected string $name = 'list_streams';

    protected string $description = 'List streams and parser presets in an application.';
}
