<div class="contents">
@php $managedProjects=auth()->user()->admin ? [] : \App\Access::members()->where('user_id',auth()->id())->where('role','admin')->pluck('project_id')->all(); @endphp
@php
$openCounts=DB::table('issues as i')->join('streams as s','s.id','i.stream_id')->join('projects as p','p.id','s.project_id')
    ->whereIn('p.id',\App\Alerts::projects(auth()->user())->select('id'))->where('s.deleting',false)
    ->whereColumn('i.severity','>=','p.incident_rank')->whereIn('i.status',['open','working','waiting'])
    ->groupBy('p.id')->selectRaw('p.id, count(*) as hits')->pluck('hits','id');
@endphp
@foreach(\App\Alerts::projects(auth()->user())->orderBy('name')->get(['id','name']) as $p)
<section :style="{order:prefs.stars.includes({{ $p->id }})?-1:0}" wire:key="project-{{ $p->id }}" x-data="{expanded:@js(request()->is($p->id.'/*',(string)$p->id))}">
<div class="line lv-project">
<button class="lv-star" :aria-pressed="prefs.stars.includes({{ $p->id }})" @click="star({{ $p->id }})" title="{{ __('Pin shortcut') }}" aria-label="{{ __('Pin shortcut') }} · {{ $p->name }}">★</button>
<x-link title="{{ $p->name }}" class="nav project grow min-w-0"  href="/{{ $p->id }}"><span x-text="prefs.icons[{{ $p->id }}] || $el.dataset.letter" data-letter="{{ mb_strtoupper(mb_substr($p->name,0,1)) }}" class="avatar tone{{ $p->id%4 }}">{{ mb_strtoupper(mb_substr($p->name,0,1)) }}</span><span class="truncate">{{ $p->name }}</span><small class="lv-count" title="{{ __('Active incidents') }}">{{ $openCounts[$p->id]??0 }}</small></x-link>
<button class="fold" @click="expanded=!expanded" :aria-expanded="expanded" aria-label="{{ $p->name }}"><flux:icon.chevron-down class="size-4"/></button></div>
<nav x-cloak x-show="expanded" x-transition.opacity class="branch">
@foreach(['ops/tail'=>'Live','pulse'=>'Pulse','incidents'=>'Incidents','intelligence'=>'Intelligence','agents'=>'Agents','settings'=>'Streams and settings'] as $path=>$label)
<x-link class="nav" href="/{{ $p->id }}/{{ $path }}">{{ __($label) }}</x-link>
@endforeach
<button class="nav" @click="icon({{ $p->id }})">{{ __('Change icon') }}</button>
<details @if(request()->is($p->id.'/insights',$p->id.'/investigation',$p->id.'/pipeline',$p->id.'/privacy',$p->id.'/ops/monitors',$p->id.'/ops/releases',$p->id.'/ops/volume',$p->id.'/data',$p->id.'/diagnostics')) open @endif>
<summary class="nav">{{ __('More tools') }} <flux:icon.chevron-down class="size-3"/></summary>
<div class="branch">
@if(auth()->user()->admin || in_array($p->id,$managedProjects))
<x-link class="nav" href="/{{ $p->id }}/privacy">{{ __("Privacy") }}</x-link>
@endif
@foreach(['insights'=>'Log insights','investigation'=>'Security investigation','pipeline'=>'Parsing & storage','ops/monitors'=>'Monitors & rules','ops/releases'=>'Deployments','ops/volume'=>'Storage volume','data'=>'Exports and API','diagnostics'=>'Ingestion diagnostics'] as $path=>$label)
<x-link class="nav" href="/{{ $p->id }}/{{ $path }}">{{ __($label) }}</x-link>
@endforeach
</div>
</details>
</nav></section>
@endforeach
</div>
