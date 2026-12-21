<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class Event extends ScopedTool
{
    protected string $name = 'get_event';

    protected string $description = 'Inspect an event by ID including masked archived details, excluding raw lines and stack traces.';
}
