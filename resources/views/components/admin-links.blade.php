@props(['sidebar'=>false])
@foreach(['/admin'=>'Users','/admin/applications'=>'Applications','/admin/agents'=>'Agents','/admin/fleet'=>'Fleet operations','/admin/storage'=>'Archive storage','/admin/sso'=>'SSO','/admin/security'=>'Security','/admin/privacy'=>'Privacy','/admin/tickets'=>'Tickets','/admin/health'=>'Instance health','/admin/tools'=>'Maintenance','/admin/portability'=>'Data transfer'] as $path=>$label)
<x-link :class="$sidebar?'nav':''" :href="$path">{{ __($label) }}</x-link>
@endforeach
