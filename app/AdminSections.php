<?php

namespace App;

final class AdminSections
{
    public const LINKS = [
        '/admin' => 'Users',
        '/admin/applications' => 'Applications',
        '/admin/agents' => 'Agents',
        '/admin/fleet' => 'Fleet operations',
        '/admin/storage' => 'Archive storage',
        '/admin/sso' => 'SSO',
        '/admin/security' => 'Security',
        '/admin/privacy' => 'Privacy',
        '/admin/tickets' => 'Tickets',
        '/admin/health' => 'Instance health',
        '/admin/tools' => 'Maintenance',
        '/admin/portability' => 'Data transfer',
    ];

    public static function current(string $path): string
    {
        foreach (array_reverse(self::LINKS) as $link => $label) {
            if (str_starts_with('/'.$path.'/', $link.'/')) {
                return $label;
            }
        }

        return 'Users';
    }
}
