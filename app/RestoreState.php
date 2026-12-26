<?php

namespace App;

final class RestoreState
{
    /** Run only on an isolated copy, never on a running instance. */
    public static function sql(): string
    {
        $tables = [
            'sessions', 'cache', 'cache_locks', 'password_reset_tokens', 'invitations', 'read_tokens',
            'oauth_auth_codes', 'oauth_device_codes', 'oauth_refresh_tokens', 'oauth_access_tokens',
            'deliveries', 'monitor_notices', 'jobs', 'log_replays',
        ];
        $statements = array_map(fn ($name) => "DELETE FROM $name;", $tables);
        $statements[] = 'UPDATE users SET remember_token=NULL, session_version=session_version+1;';
        $statements[] = 'UPDATE issues SET escalate_due=NULL WHERE escalate_due IS NOT NULL;';
        $statements[] = "UPDATE agent_jobs SET state='failed', updated_at=CURRENT_TIMESTAMP WHERE state IN ('queued','running');";

        return implode("\n", $statements);
    }
}
