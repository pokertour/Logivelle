<div class="content space-y-5">
    <div class="line flex-wrap gap-3">
        <h1><flux:icon.lock-closed class="cue green"/>{{ $project ? DB::table('projects')->where('id',$project)->value('name') : __('Administration') }} / {{ __('Privacy') }}</h1>
        @if($project)
            <select class="ctrl" wire:model.live="stream" aria-label="{{ __('Stream') }}">
                <option value="0">{{ __('Application defaults') }}</option>
                @foreach($streams as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach
            </select>
        @else
            <div class="flex gap-2 flex-wrap">
                <button class="btn" wire:click="profile('standard')">{{ __('Standard') }}</button>
                <button class="btn" wire:click="profile('private')"><flux:icon.shield-check class="size-4 green"/>{{ __('Privacy preset') }}</button>
                <button class="btn" @click="$refs.controls.focus()">{{ __('Custom') }}</button>
            </div>
        @endif
    </div>
    <p class="muted">{{ __('Storage changes affect future events only. MCP restrictions also cover existing events.') }}</p>
    <div class="grid gap-5 xl:grid-cols-2 items-start">
        <form wire:submit="save" class="card space-y-4 min-w-0" x-ref="controls" tabindex="-1">
            <h2><flux:icon.adjustments-horizontal class="cue blue"/>{{ __('Data controls') }}</h2>
            <p class="muted">{{ $project ? __('Inherited settings follow the parent policy.') : __('Lock a setting to enforce it across all applications and streams.') }}</p>
            @php($labels=['ip'=>'IP addresses','email'=>'Email addresses','user'=>'User identifiers','geo'=>'GeoIP precision','raw'=>'Raw text copy','mcp'=>'MCP access','rotation'=>'Key rotation','rules'=>'Custom exclusions'])
            @foreach(\App\Privacy::OPTIONS as $key=>$values)
                @php($forced=$project && in_array($key,$locked,true))
                <div class="grid gap-2 sm:grid-cols-2 items-center" wire:key="policy-{{ $stream }}-{{ $key }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label for="privacy-{{ $key }}">{{ __($labels[$key]) }}</label>
                        @if(!$project)<label class="inline-flex items-center gap-2 muted"><input type="checkbox" wire:model.live="locked" value="{{ $key }}">{{ __('Lock') }}</label>
                        @elseif($forced)<span class="muted">{{ __('Locked') }}</span>@endif
                    </div>
                    @if($forced)<strong>{{ __($effective[$key]) }}</strong>
                    @else
                        <select class="ctrl w-full" id="privacy-{{ $key }}" wire:model.live="policy.{{ $key }}">
                            @if($project)<option value="Inherit">{{ __('Inherit') }} · {{ __($policy[$key]==='Inherit'?$effective[$key]:$parent[$key]) }}</option>@endif
                            @foreach($values as $value)<option value="{{ $value }}">{{ __($value) }}</option>@endforeach
                        </select>
                    @endif
                </div>
            @endforeach
            @if($effective['raw']==='Keep' && ($effective['user']!=='Original'||($effective['rules']==='Enabled' && !empty($effective['paths']))))
                <p class="muted">{{ __('User protection or custom exclusions also discard the raw text copy.') }}</p>
            @endif
            @if($policy['rules']==='Enabled' && !($project && in_array('rules',$locked)))
                <label>{{ __('Remove these paths') }}<input class="ctrl w-full" wire:model.live.debounce.500ms="policy.paths" placeholder="context.phone, tags.device"></label>
            @endif
            @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
            <button type="submit" class="btn primary ml-auto" wire:loading.attr="disabled">{{ __('Save') }}</button>
        </form>
        <div class="space-y-4 min-w-0">
            <section class="card space-y-3">
                <h2><flux:icon.eye class="cue green"/>{{ __('Privacy preview') }}</h2>
                <p class="muted">{{ __('Use synthetic JSON only. This example skips parsing and GeoIP lookup.') }}</p>
                <textarea class="ctrl font-mono w-full" rows="4" maxlength="4096" wire:model.live.debounce.450ms="sample" aria-label="{{ __('Before') }}"></textarea>
                <h3>{{ __('After storage rules') }}</h3>
                <pre class="privacy-json">{{ $preview===null ? __('Enter a JSON event with a message.') : json_encode($preview,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}</pre>
                <h3>{{ __('MCP access') }} · {{ __($mode) }}</h3>
                @if($mode==='Original')<p class="muted">{{ __('Authorized tools can read stored event content.') }}</p>
                @else
                    <p class="muted">{{ __('Only event metadata and protected indexed identities are returned. The strictest MCP mode applies to the whole application.') }}</p>
                    <pre class="privacy-json">{{ json_encode($projection,JSON_PRETTY_PRINT) }}</pre>
                @endif
            </section>
            <p class="muted">{{ __('Rotation breaks correlation across periods. Pseudonyms remain personal data.') }}</p>
        </div>
    </div>
</div>
