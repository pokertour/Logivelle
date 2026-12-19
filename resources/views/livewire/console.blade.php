<div class="shell" x-data="{tab:'feed',key:'',menu:false}" x-on:key-created="key=$event.detail.token" @keydown.escape.window="menu=false">
@php($states=['open'=>'Ouvert','resolved'=>'Résolu','ignored'=>'Ignoré'])
<button x-cloak x-show="menu" class="backdrop" aria-label="Fermer le menu" @click="menu=false"></button>
<aside :class="{shown:menu}">
<x-brand/>
<h3>Supervision</h3>
<a class="nav {{ !$current?'active':'' }}" href="/"><flux:icon.squares-2x2 class="size-5"/> Vue globale</a>
<h3>Applications</h3>
@foreach($projects as $p)
<a class="nav project" :class="{active:{{ $current?->id===$p->id?'true':'false' }} && tab==='feed'}" href="/{{ $p->id }}"><span class="avatar tone{{ $p->id%4 }}">{{ mb_strtoupper(mb_substr($p->name,0,1)) }}</span><span class="truncate">{{ $p->name }}</span></a>
@endforeach
<h3>Gestion</h3>
@include('console.account')
<div class="grow"></div>
<form action="/logout" method="post" class="logout">@csrf
<span class="avatar">{{ strtoupper(substr(auth()->user()->email,0,1)) }}</span>
<span class="truncate grow">{{ auth()->user()->email }}</span>
<button title="Déconnexion" aria-label="Déconnexion"><flux:icon.arrow-right-start-on-rectangle class="size-5"/></button>
</form>
</aside>
<main class="min-w-0">
<header class="line">
<div class="flex items-center gap-3"><button class="mobile" @click="menu=true" aria-label="Menu"><flux:icon.bars-3 class="size-5"/></button>
<flux:icon.home class="size-4"/><span>/</span><a href="/">Supervision</a> <span>/</span><b>{{ $current?->name??'Vue globale' }}</b></div>
<div class="flex items-center gap-4">
<span class="refresh"><i></i> Actualisation · 30 s</span>
<button class="btn" aria-label="Changer le thème" @click="$flux.dark = !$flux.dark"><flux:icon.moon class="size-4 dark:hidden"/><flux:icon.sun class="size-4 hidden dark:block"/></button>
</div></header>
<div class="content space-y-5">
@if($errors->any())<p role="alert" class="text-red-500">{{ $errors->first() }}</p>@endif
<div class="line">
<h1 x-show="tab==='feed'">{{ $current?->name ?? 'Vue globale' }}</h1>
@if($current)
<h1 x-cloak x-show="tab==='config'">{{ $current->name }} · Réglages</h1>
<button class="btn" @click="tab=tab==='feed'?'config':'feed';key=''"><flux:icon.adjustments-horizontal class="size-4"/><span x-text="tab==='feed'?'Flux et réglages':'Retour aux événements'"></span></button>
@endif
</div>
<div x-show="tab==='feed'" class="space-y-5" wire:poll.visible.30s>
@if($selected)
@include('console.detail')
@else
<div class="period muted">24 heures · heure en cours incluse · UTC</div>
@include('console.activity')
<section class="panel journal">
<div class="line toolbar">
<div class="tabs">
@foreach(['issues'=>'Groupes','events'=>'Journal'] as $k=>$label)
<button class="{{ $mode===$k?'active':'' }}" wire:click="$set('mode','{{ $k }}')">{{ $label }}</button>
@endforeach
</div>
<button class="btn" wire:click="clearFilters"><flux:icon.arrow-path class="size-4"/> Réinitialiser les filtres</button>
</div>
<div class="filters">@include('console.filters')</div>
<div class="event columns"><span>Niveau</span><span>Message</span><span>État</span><span>{{ $mode==='issues'?'Occurrences':'ID' }}</span><span>Dernière réception · UTC</span><span></span></div>
@forelse($rows as $r)
<button class="event" wire:key="event-{{ $r->id }}" wire:click="$set('detail',{{ $r->id }})" @click="window.scrollTo(0,0)">
<span class="badge {{ $r->level }}">{{ $r->level }}</span>
<span class="min-w-0 message"><b class="truncate block">{{ $r->message }}</b><small class="muted">{{ $r->project }} / {{ $r->stream }} · {{ $r->environment }}</small></span>
<span class="state {{ $r->status }}">{{ $states[$r->status] }}</span>
<b>{{ $mode==='issues'?$r->occurrences:'#'.$r->id }}</b>
<time class="muted">{{ $r->received }}</time>
<flux:icon.chevron-right class="size-4 muted"/>
</button>
@empty
<div class="text-center py-14 px-5"><flux:icon.signal class="mx-auto mb-4 size-8 text-violet-500"/><b>Aucun événement</b>
<p class="muted mt-2">{{ !$projects->count() ? (auth()->user()->admin?'Créez une application dans le menu Gestion.':'Demandez un accès à votre administrateur.') : ($current && !$streams->count()?'Ouvrez Flux et réglages pour ajouter un flux.':'Vérifiez les filtres ou envoyez un événement à /api/v1/events.') }}</p></div>
@endforelse
</section>
{{ $rows->links() }}
@endif
</div>
@if($current)
<div x-cloak x-show="tab==='config'" class="space-y-5">
@include('console.settings')
</div>
@endif
</div>
</main>
</div>
