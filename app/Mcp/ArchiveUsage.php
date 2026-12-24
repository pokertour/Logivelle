<?php

namespace App\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ArchiveUsage extends ScopedTool
{
    protected string $name = 'archive_usage';

    protected string $description = 'Read active archive block counts and stored bytes grouped by compression algorithm.';
}
