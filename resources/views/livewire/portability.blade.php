<div class="content space-y-5">
    <h1><flux:icon.arrows-right-left class="cue green"/>Administration / {{ __('Data transfer') }}</h1>
    <p class="muted">{{ __('Move stream settings without credentials or restore a separate database copy.') }}</p>
    @if($errors->any())<p role="alert" class="text-red-500">{{ $errors->first() }}</p>@endif
    <div class="grid gap-5 lg:grid-cols-2 items-start">
        <section class="card space-y-4 min-w-0">
            <h2><flux:icon.adjustments-horizontal class="cue blue"/>{{ __('Stream configuration') }}</h2>
            <label>{{ __('Stream') }}
                <select wire:model.live="stream" class="ctrl w-full">
                    <option value="0">{{ __('Select a stream') }}</option>
                    @foreach($streams as $item)<option value="{{ $item->id }}" @disabled($item->parser_id)>{{ $item->project }} / {{ $item->name }}</option>@endforeach
                </select>
            </label>
            <div class="flex flex-wrap gap-2">
                <button class="btn" wire:click="exportSettings" @disabled(!$current)><flux:icon.arrow-down-tray class="size-4"/>{{ __('Export settings') }}</button>
                <button class="btn" @click="copyLogivelle($refs.configText.value, () => $refs.configText.select())" @disabled(!$document)>{{ __('Copy') }}</button>
            </div>
            <textarea x-ref="configText" rows="7" class="ctrl font-mono w-full" wire:model.live.debounce.300ms="document" maxlength="4096" aria-label="JSON" placeholder="{{ __('Paste a stream configuration here') }}"></textarea>
            @if($current && $incoming)
                @foreach(['preset'=>'Parser','geo_path'=>'GeoIP','retention_hours'=>'Retention in hours'] as $key=>$label)
                    <div class="line flex-wrap wrap-anywhere"><span class="muted">{{ __($label) }}</span><span>{{ $current->$key??'—' }} → <strong>{{ $incoming[$key]??'—' }}</strong></span></div>
                @endforeach
                <x-confirm :message="__('Apply to this stream? Shorter retention can permanently delete older logs.')" action="$wire.applySettings()">{{ __('Apply settings') }}</x-confirm>
            @elseif($document!=='')<p class="muted">{{ $incoming?__('Select a stream'):__('Invalid configuration.') }}</p>@endif
            <p class="muted">{{ __('Only built-in parsers, GeoIP paths and retention are transferred. Keys and privacy settings stay unchanged.') }}</p>
        </section>
        <section class="card space-y-4 min-w-0">
            <h2><flux:icon.circle-stack class="cue green"/>{{ __('Backup and restore') }} · {{ DB::getDriverName() }}</h2>
            @if($directory)
                <p class="muted">{{ __('Snapshots include sensitive data and archived logs. Copy both files off the server and keep APP_KEY separately.') }}</p>
                <code class="block wrap-anywhere">{{ $directory }}</code>
                <button class="btn primary" wire:click="backup" wire:loading.attr="disabled"><flux:icon.plus class="size-4"/>{{ __('Create snapshot') }}</button>
                <p wire:loading wire:target="backup,restore">{{ __('Checking database integrity…') }}</p>
                @foreach($files as $file)
                    @php($name=basename($file,'.mac'))
                    <div class="line flex-wrap border-t border-current/10 pt-3" wire:key="{{ $name }}">
                        <code class="wrap-anywhere">{{ $name }}</code>
                        <x-confirm :message="__('Restore to a new file without changing the active database?')" action="$wire.restore('{{ $name }}')">{{ __('Restore copy') }}</x-confirm>
                    </div>
                @endforeach
                @if($restored)<p class="wrap-anywhere green">{{ __('Restored copy') }} · {{ $restored }}</p>@endif
            @endif
            <p class="muted">{{ __('The active database is unchanged. Check the restored data before switching.') }}</p>
            <x-link class="btn w-fit" href="/admin/tools">{{ __('Recovery assistant') }} →</x-link>
        </section>
    </div>
</div>
