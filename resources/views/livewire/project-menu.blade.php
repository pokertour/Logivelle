<div class="contents">
@php($managedProjects=auth()->user()->admin ? [] : DB::table('members')->where('user_id',auth()->id())->where('role','admin')->pluck('project_id')->all())
@foreach(\App\Alerts::projects(auth()->user())->orderBy('name')->get(['id','name']) as $p)
<section wire:key="project-{{ $p->id }}" x-data="{expanded:@js(request()->is($p->id.'/*',(string)$p->id))}">
<div class="line"><x-link class="nav project grow min-w-0"  href="/{{ $p->id }}"><span class="avatar tone{{ $p->id%4 }}">{{ mb_strtoupper(mb_substr($p->name,0,1)) }}</span><span class="truncate">{{ $p->name }}</span></x-link>
<button class="fold" @click="expanded=!expanded" :aria-expanded="expanded" aria-label="{{ $p->name }}"><flux:icon.chevron-down class="size-4"/></button></div>
<nav x-cloak x-show="expanded" x-transition.opacity class="branch">
@foreach(['ops/tail'=>'Live','incidents'=>'Incidents','intelligence'=>'Intelligence','insights'=>'Log insights','investigation'=>'Security investigation','agents'=>'Agents','pipeline'=>'Parsing & storage','settings'=>'Streams and settings'] as $path=>$label)
<x-link class="nav" href="/{{ $p->id }}/{{ $path }}">{{ __($label) }}</x-link>
@endforeach
@if(auth()->user()->admin || in_array($p->id,$managedProjects))
<x-link class="nav" href="/{{ $p->id }}/privacy">{{ __("Privacy") }}</x-link>
@endif
<details @if(request()->is($p->id.'/ops/monitors',$p->id.'/ops/releases',$p->id.'/ops/volume',$p->id.'/data',$p->id.'/diagnostics')) open @endif>
<summary class="nav">{{ __('More tools') }} <flux:icon.chevron-down class="size-3"/></summary>
@foreach(['ops/monitors'=>'Monitors & rules','ops/releases'=>'Deployments','ops/volume'=>'Storage volume','data'=>'Exports and API','diagnostics'=>'Ingestion diagnostics'] as $path=>$label)
<x-link class="nav" href="/{{ $p->id }}/{{ $path }}">{{ __($label) }}</x-link>
@endforeach
</details>
</nav></section>
@endforeach
</div>
