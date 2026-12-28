<dialog class="confirm-box stream-editor" wire:key="stream-editor-{{ $editor }}" wire:ignore.self
    x-data x-init="$nextTick(() => $el.showModal())" @cancel.prevent="$wire.closeStream()" aria-labelledby="stream-heading">
<form wire:submit="{{ $access === 'admin' ? 'saveStream' : 'addStream' }}" class="space-y-4">
<div class="line">
<h2 id="stream-heading"><flux:icon.signal class="cue green"/>{{ $editor ? __('Edit stream') : __('Add stream') }}@if($editor) · {{ $streams->firstWhere('id',$editor)?->name }}@endif</h2>
<button class="btn" type="button" wire:click="closeStream" aria-label="{{ __('Cancel') }}"><flux:icon.x-mark class="size-4"/></button>
</div>
<label>{{ __('Stream name') }}<input class="ctrl" wire:model="stream" maxlength="80" required autofocus placeholder="api-production"></label>
@if($access === 'admin')
<div class="grid sm:grid-cols-2 gap-3">
<label>{{ __('Log source') }}
<select class="ctrl" wire:model.live="inputMode">
<option value="both">API + Logivelle Agent</option>
<option value="api">{{ __('API only') }}</option>
<option value="agent">{{ __('Managed agents only') }}</option>
</select></label>
<label>{{ __('Retention in hours') }}<input class="ctrl" type="number" wire:model="retention" min="1" max="87600" placeholder="{{ __('Inherit') }} · {{ $current->days*24 }} h"></label>
</div>
@if($editor && $inputMode === 'agent' && $streams->firstWhere('id',$editor)?->active)
<p class="text-amber-500">{{ __('Saving will revoke the current API key.') }}</p>
@endif
@if($editor)<p class="muted">{{ __('Leave hours blank to inherit. Shortening retention permanently deletes older events on the next cleanup.') }}</p>@endif
<div class="stream-block space-y-3">
<label>{{ __('Text parser') }}
<select class="ctrl" wire:model="format">
<option value="">{{ __('Default') }} · {{ __('Plain text') }} / NDJSON</option>
<optgroup label="{{ __('Built-in formats') }}">
@foreach(\App\LogParser::formats() as $key)<option value="{{ $key }}">{{ $labels[$key]??ucfirst($key) }}</option>@endforeach
</optgroup>
@if(count($formats))<optgroup label="{{ __('Custom parsers') }}">@foreach($formats as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</optgroup>@endif
</select></label>
<p class="muted">{{ __('Native JSON events bypass the text parser.') }}</p>
<details class="space-y-3" @if($geoPath || $errors->has('geoPath')) open @endif><summary>GeoIP</summary>
<label>{{ __('GeoIP source field') }}<input class="ctrl" wire:model="geoPath" maxlength="100" placeholder="context.ip"></label>
<small class="muted">{{ __('Leave blank to disable. Use a trusted context or tags field. Requires instance GeoIP.') }}</small>
@error('geoPath')<p role="alert">{{ $message }}</p>@enderror
</details>
</div>
<div class="stream-block space-y-3">
<h2><flux:icon.shield-check class="cue purple"/>{{ __('Ingestion security') }}</h2>
@include('livewire.ingestion-policy')
</div>
@else
<p class="muted">{{ __('Automatic') }} · API + Logivelle Agent · Standard · {{ $current->days*24 }} h</p>
@endif
@if($errors->any())<p class="text-rose-500" role="alert">{{ $errors->first() }}</p>@endif
<div class="flex gap-2 justify-end">
<button type="button" class="btn" wire:click="closeStream">{{ __('Cancel') }}</button>
<button class="btn primary" wire:loading.attr="disabled">{{ $editor ? __('Save') : __('Create and integrate') }}</button>
</div>
</form>
</dialog>
