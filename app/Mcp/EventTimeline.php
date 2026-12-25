<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class EventTimeline extends ScopedTool
{
    protected string $name = 'event_timeline';

    protected string $description = 'Correlate an event across authorized applications. Matches are evidence, not proof of causation.';
}
