<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class SecurityTimeline extends ScopedTool
{
    protected string $name = 'security_timeline';

    protected string $description = 'Review the latest 50 security events and counts over 24 hours.';
}
