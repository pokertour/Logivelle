@php($data=json_decode($selected->payload,true))
<section class="panel card space-y-4" wire:key="selected-{{ $selected->id }}">
<div class="line"><button class="btn" wire:click="$set('detail',null)"><flux:icon.arrow-left class="size-4"/> {{ __('Back to results') }}</button>
<span class="muted">{{ __('Event') }} #{{ $selected->id }} · {{ $selected->received }} UTC</span></div>
<div class="flex items-center flex-wrap gap-3"><span class="badge {{ $selected->level }}">{{ $selected->level }}</span><h2>{{ $selected->message }}</h2></div>
@if($selected->request_id)<x-link class="btn w-fit" :href="'/'.$selected->project_id.'/ops/tail?q='.rawurlencode('request_id:'.$selected->request_id)">{{ __('Related events') }} · {{ $selected->request_id }} →</x-link>@endif
<p class="muted">{{ $selected->project }} / {{ $selected->stream }} · {{ $selected->environment }} · {{ $states[$selected->status] }}</p>
@if($access!=='reader')
<div class="flex flex-wrap gap-2">
@foreach(['resolved'=>__('Resolve'),'ignored'=>__('Ignore'),'open'=>__('Reopen')] as $state=>$action)
@if($selected->status!==$state)<button class="btn {{ $state==='resolved'?'primary':'' }}" wire:click="change({{ $selected->issue_id }},'{{ $state }}')">{{ $action }}</button>@endif
@endforeach</div>
@elseif(!$current)
<x-link class="btn" href="/{{ $selected->project_id }}">{{ __('Open the application to manage this group') }} →</x-link>
@endif
@if(!empty($data['exception']))
<h2>{{ __('Exception trace') }}</h2>
<pre><b>{{ $data['exception']['class']??'Exception' }}</b>
{{ $data['exception']['file']??'' }}{{ isset($data['exception']['line'])?':'.$data['exception']['line']:'' }}
@foreach((array)($data['exception']['trace']??[]) as $frame)
<span class="text-violet-300">#{{ $loop->index }}</span>  {{ is_string($frame)?$frame:json_encode($frame,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) }}
@endforeach</pre>
@endif
<details @if(empty($data['exception'])) open @endif><summary>{{ __('JSON payload') }}</summary><pre>{{ json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}</pre></details>
</section>
