<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class Incidents extends ScopedTool
{
    protected string $name = 'list_incidents';

    protected string $description = 'List up to 50 active incidents by descending ID.';
}
