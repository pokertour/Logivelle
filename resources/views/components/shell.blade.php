<div class="shell" x-data="{menu:false}" @keydown.escape.window="menu=false">
<button x-cloak x-show="menu" class="backdrop" aria-label="{{ __('Close menu') }}" @click="menu=false"></button>
<aside :class="{shown:menu}">
<x-brand/>
<h3>{{ __('Monitoring') }}</h3>
<x-link class="nav " href="/"><flux:icon.squares-2x2 class="size-5"/> {{ __('Overview') }}</x-link>
<livewire:bell/>
<h3>Applications</h3>
@foreach(\App\Alerts::projects(auth()->user())->orderBy('name')->get(['id','name']) as $p)
<section x-data="{expanded:@js(request()->is($p->id.'/*',(string)$p->id))}">
<div class="line"><x-link class="nav project grow min-w-0"  href="/{{ $p->id }}"><span class="avatar tone{{ $p->id%4 }}">{{ mb_strtoupper(mb_substr($p->name,0,1)) }}</span><span class="truncate">{{ $p->name }}</span></x-link>
<button class="fold" @click="expanded=!expanded" :aria-expanded="expanded" aria-label="{{ $p->name }}"><flux:icon.chevron-down class="size-4"/></button></div>
<nav x-cloak x-show="expanded" x-transition.opacity class="branch">
@foreach(['ops/tail'=>'Live','incidents'=>'Incidents','agents'=>'Agents','pipeline'=>'Parsing & storage','settings'=>'Streams and settings'] as $path=>$label)
<x-link class="nav" href="/{{ $p->id }}/{{ $path }}">{{ __($label) }}</x-link>
@endforeach
<details @if(request()->is($p->id.'/ops/monitors',$p->id.'/ops/releases',$p->id.'/ops/volume',$p->id.'/data',$p->id.'/diagnostics')) open @endif>
<summary class="nav">{{ __('More tools') }} <flux:icon.chevron-down class="size-3"/></summary>
@foreach(['ops/monitors'=>'Monitors & rules','ops/releases'=>'Deployments','ops/volume'=>'Storage volume','data'=>'Exports and API','diagnostics'=>'Ingestion diagnostics'] as $path=>$label)
<x-link class="nav" href="/{{ $p->id }}/{{ $path }}">{{ __($label) }}</x-link>
@endforeach
</details>
</nav></section>
@endforeach
@if(auth()->user()->admin)
<livewire:account/>
<h3>Instance</h3>
<section x-data="{expanded:@js(request()->is('admin','admin/*'))}">
<div class="line"><x-link class="nav grow" href="/admin"><flux:icon.shield-check class="size-5"/>Administration</x-link>
<button class="fold" @click="expanded=!expanded" :aria-expanded="expanded" aria-label="Administration"><flux:icon.chevron-down class="size-4"/></button></div>
<nav x-cloak x-show="expanded" x-transition.opacity class="branch">
<x-admin-links sidebar/>
</nav></section>
@endif
<div class="grow"></div>
@if(auth()->user()->admin)
@php($latest = \App\Instance::get('updates')['tag'] ?? null)
@if($latest && version_compare(substr($latest, 1), config('app.version'), '>'))
<x-link class="update-notice" href="/admin/tools">
    <flux:icon.arrow-up-circle class="size-4 shrink-0"/>
    <span>{{ __('Update available') }}</span>
    <code>{{ $latest }}</code>
</x-link>
@endif
@endif
<a class="build-info" href="https://github.com/pokertour/Logivelle/releases/tag/v{{ config('app.version') }}" target="_blank" rel="noopener noreferrer" title="{{ __('Release notes') }}"><span>Logivelle v{{ config('app.version') }}</span><span>{{ config('app.revision') }} ↗</span></a>
<div class="identity">
<x-link href="/profile" class="nav min-w-0">
<span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</span>
<span class="min-w-0"><b class="block truncate">{{ auth()->user()->name }}</b><small>{{ __('My profile') }}</small></span>
</x-link>
<form action="/logout" method="post">@csrf
<button class="btn" title="{{ __('Sign out') }}" aria-label="{{ __('Sign out') }}"><flux:icon.arrow-right-start-on-rectangle class="size-4"/></button>
</form>
</div>
</aside>
<main class="min-w-0">
<header class="line">
<div class="flex items-center gap-3"><button class="mobile" @click="menu=true" aria-label="Menu"><flux:icon.bars-3 class="size-5"/></button>
<flux:icon.home class="size-4"/><span>/</span><x-link href="/">{{ __('Monitoring') }}</x-link> <span>/</span><b>{{ $title }}</b></div>
<div class="flex items-center gap-4">
@if(request()->routeIs('home'))<span class="refresh"><i></i> {{ __('Refresh') }} · 30 s</span>@endif
<x-language/>
<button class="btn" aria-label="{{ __('Toggle theme') }}" @click="$flux.dark = !$flux.dark"><flux:icon.moon class="size-4 dark:hidden"/><flux:icon.sun class="size-4 hidden dark:block"/></button>
</div></header>
{{ $slot }}
</main></div>
