<div class="shell" x-data="lvAppearance({{ auth()->id() }})" @keydown.escape.window="menu=false" @resize.window="if(innerWidth>=1024)menu=false">
<button class="skip-main" @click="$refs.content.focus()">{{ __('Skip to content') }}</button>
<button tabindex="-1" x-cloak x-show="menu" class="backdrop" aria-label="{{ __('Close menu') }}" @click="menu=false"></button>
<aside id="navigation" x-trap.noscroll.inert="menu" :class="{shown:menu}" aria-label="{{ __('Navigation') }}">
<button class="mobile close-nav btn" @click="menu=false" aria-label="{{ __('Close menu') }}"><flux:icon.x-mark class="size-5"/></button>
<x-brand/>
<div class="compact-preferences"><x-language/>
<button class="btn" aria-label="{{ __('Toggle theme') }}" @click="prefs.skin='';$flux.dark = !$flux.dark"><flux:icon.moon class="size-4 dark:hidden"/><flux:icon.sun class="size-4 hidden dark:block"/></button></div>
<h3>{{ __('Monitoring') }}</h3>
<x-link class="nav " href="/"><flux:icon.squares-2x2 class="size-5"/> {{ __('Overview') }}</x-link>
<livewire:bell/>
<x-link class="nav" href="/reports"><flux:icon.chart-bar class="size-5"/> {{ __("Reports") }}</x-link>
<h3>Applications</h3><div class="lv-projects">
@if(request()->is('admin/applications'))
<livewire:project-menu/>
@else
@include('livewire.project-menu')
@endif
</div>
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
<a class="build-info" href="https://github.com/pokertour/Logivelle/releases/tag/v{{ config('app.version') }}" target="_blank" rel="noopener noreferrer" title="{{ __('Release notes') }}"><span>Logivelle v{{ config('app.version') }}</span><span>{{ config('app.revision') }} <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></span></a>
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
<div role="status" x-cloak x-data="{online:navigator.onLine}" @offline.window="online=false" @online.window="online=true" x-show="!online" class="p-3 text-center text-amber-500">{{ __('Offline · displayed data may be out of date.') }}</div>
<header class="line">
<div class="flex items-center gap-3"><button class="mobile" aria-controls="navigation" :aria-expanded="menu" @click="menu=true" aria-label="Menu"><flux:icon.bars-3 class="size-5"/></button>
<x-link href="/" aria-label="{{ __('Overview') }}"><flux:icon.home class="size-4"/></x-link><span>/</span>@if(request()->is('admin','admin/*'))<x-link href="/admin">Administration</x-link>
@elseif($crumb = request()->route('project') ? \App\Alerts::projects(auth()->user())->where('id',request()->route('project'))->value('name') : null)<x-link class="crumb" href="/{{ (int) request()->route('project') }}">{{ $crumb }}</x-link>
@else<x-link href="/">{{ __('Monitoring') }}</x-link>@endif <span>/</span><b>{{ $title }}</b></div>
<div class="flex items-center gap-4">
<button class="btn" aria-label="{{ __('Appearance') }}" title="{{ __('Appearance') }}" @click="$refs.appearance.showModal()"><flux:icon.adjustments-horizontal class="size-4"/></button><livewire:quick-find/>
@if(request()->routeIs('home'))<span class="refresh"><i></i> {{ __('Refresh') }} · 30 s</span>@endif
<div class="wide-preferences flex items-center gap-4"><x-language/>
<button class="btn" aria-label="{{ __('Toggle theme') }}" @click="prefs.skin='';$flux.dark = !$flux.dark"><flux:icon.moon class="size-4 dark:hidden"/><flux:icon.sun class="size-4 hidden dark:block"/></button></div>
<x-link class="compact-inbox btn" href="/inbox" aria-label="{{ __('Inbox') }}"><flux:icon.bell class="size-5"/></x-link>
</div></header>
<div class="page-content" tabindex="-1" x-ref="content">{{ $slot }}</div>
</main><x-appearance/></div>
