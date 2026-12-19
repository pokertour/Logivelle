@php($data=json_decode($selected->payload,true))
<section class="panel card space-y-4" wire:key="selected-{{ $selected->id }}">
<div class="line"><button class="btn" wire:click="$set('detail',null)"><flux:icon.arrow-left class="size-4"/> Retour aux résultats</button>
<span class="muted">Événement #{{ $selected->id }} · {{ $selected->received }} UTC</span></div>
<div class="flex items-center flex-wrap gap-3"><span class="badge {{ $selected->level }}">{{ $selected->level }}</span><h2>{{ $selected->message }}</h2></div>
<p class="muted">{{ $selected->project }} / {{ $selected->stream }} · {{ $selected->environment }} · {{ $states[$selected->status] }}</p>
@if($access!=='reader')
<div class="flex flex-wrap gap-2">
@foreach(['resolved'=>'Résoudre','ignored'=>'Ignorer','open'=>'Rouvrir'] as $state=>$action)
@if($selected->status!==$state)<button class="btn {{ $state==='resolved'?'primary':'' }}" wire:click="change({{ $selected->issue_id }},'{{ $state }}')">{{ $action }}</button>@endif
@endforeach</div>
@elseif(!$current)
<a class="nav active" href="/{{ $selected->project_id }}">Ouvrir l’application pour gérer ce groupe →</a>
@endif
@if(!empty($data['exception']))
<h2>Trace de l’exception</h2>
<pre><b>{{ $data['exception']['class']??'Exception' }}</b>
{{ $data['exception']['file']??'' }}{{ isset($data['exception']['line'])?':'.$data['exception']['line']:'' }}
@foreach((array)($data['exception']['trace']??[]) as $frame)
<span class="text-violet-300">#{{ $loop->index }}</span>  {{ is_string($frame)?$frame:json_encode($frame,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) }}
@endforeach</pre>
@endif
<details @if(empty($data['exception'])) open @endif><summary>Données JSON</summary><pre>{{ json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}</pre></details>
</section>
