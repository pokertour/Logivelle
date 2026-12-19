<div class="shell" x-data="{menu:false}" @keydown.escape.window="menu=false">
<button x-cloak x-show="menu" class="backdrop" aria-label="{{ __('Close menu') }}" @click="menu=false"></button>
<aside :class="{shown:menu}">
<x-brand/>
<h3>{{ __('Monitoring') }}</h3>
<x-link class="nav " href="/"><flux:icon.squares-2x2 class="size-5"/> {{ __('Overview') }}</x-link>
<h3>Applications</h3>
@foreach(\App\Alerts::projects(auth()->user())->orderBy('name')->get(['id','name']) as $p)
<x-link class="nav project" href="/{{ $p->id }}"><span class="avatar tone{{ $p->id%4 }}">{{ mb_strtoupper(mb_substr($p->name,0,1)) }}</span><span class="truncate">{{ $p->name }}</span></x-link>
@endforeach
@if(auth()->user()->admin)
<livewire:account/>
<h3>Instance</h3>
<x-link class="nav" href="/admin"><flux:icon.shield-check class="size-5"/>Administration</x-link>
@endif
<div class="grow"></div>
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
