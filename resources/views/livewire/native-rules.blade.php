<details class="card" id="native-rules" wire:key="rules-{{ $stream }}" @if(request()->has('native')) open @endif>
<summary>{{ __('Native JSON rules') }} · {{ $streams->firstWhere('id',$stream)?->name }}</summary>
<form class="space-y-4 mt-4" wire:submit="saveNative">
<p class="muted">{{ __('Only new JSON events are affected. Masking runs before indexing. The first matching condition sets the level.') }}</p>
<div class="line flex-wrap gap-3">
@foreach(['ip'=>['IP','context.ip'],'user'=>['User','context.attempted_email'],'category'=>['Category','context.reason']] as $key=>[$label,$example])
<label>{{ __($label) }}<input class="ctrl" placeholder="{{ $example }}" wire:model="native.{{ $key }}"></label>
@endforeach
</div>
@foreach($native['masks'] as $i=>$mask)
<div class="line gap-2"><label>{{ __('Mask field') }}<input required class="ctrl" placeholder="context.phone" wire:model="native.masks.{{ $i }}"></label>
<button type="button" class="btn" wire:click="editNative('masks',{{ $i }})">{{ __('Remove') }}</button></div>
@endforeach
@foreach($native['conditions'] as $i=>$rule)
<div class="line flex-wrap items-end gap-2">
<label>{{ __('Field') }}<input class="ctrl" required placeholder="context.reason" wire:model="native.conditions.{{ $i }}.path"></label>
<label>{{ __('Equals') }}<input class="ctrl" required placeholder="bad_password" wire:model="native.conditions.{{ $i }}.equals"></label>
<label>{{ __('Level') }}<select class="ctrl" wire:model="native.conditions.{{ $i }}.level">@foreach(\App\NativeRules::LEVELS as $level)<option>{{ $level }}</option>@endforeach</select></label>
<button type="button" class="btn" wire:click="editNative('conditions',{{ $i }})">{{ __('Remove') }}</button>
</div>
@endforeach
@foreach($errors->get('native.*') as $messages)<p role="alert">{{ $messages[0] }}</p>@endforeach
<div class="line flex-wrap gap-2">
<button class="btn" type="button" wire:click="editNative('masks')">+ {{ __('Mask field') }}</button>
<button class="btn" type="button" wire:click="editNative('conditions')">+ {{ __('Level condition') }}</button>
<button class="btn primary">{{ __('Save JSON rules') }}</button>
</div>
</form>
</details>
