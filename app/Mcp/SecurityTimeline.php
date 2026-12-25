<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class SecurityTimeline extends ScopedTool
{
    protected string $name = 'security_timeline';

    protected string $description = 'Review 50 security events per page and signal counts for an optional IP or account.';
}
