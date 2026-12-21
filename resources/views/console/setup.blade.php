@php
    $available = $streams->where('deleting', false)->sortBy('id');
    $target = $available->firstWhere('active', true) ?? $available->first();
    $step = $received ? 4 : (! $target ? 1 : ($target->active ? 3 : 2));
@endphp
<section class="card space-y-4 setup-guide" x-data="{ expanded: true }" wire:key="setup-{{ $project }}">
    <div class="line flex-wrap gap-2">
        <h2><flux:icon.bolt class="cue green"/>{{ __('Your first log') }} · {{ $step }}/4</h2>
        <button class="btn" :aria-expanded="expanded" @click="expanded=!expanded" x-text="expanded ? @js(__('Minimize')) : @js(__('Resume guide'))"></button>
    </div>
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        @foreach([__('Application'), __('Data streams'), __('Stream key'), __('First log')] as $label)
            <div class="pt-2 border-t-2 {{ $loop->iteration <= $step ? 'text-emerald-500' : 'muted' }}">
                {{ $loop->iteration <= $step ? '✓' : $loop->iteration }} {{ $label }}
            </div>
        @endforeach
    </div>
    <div x-show="expanded" x-transition.opacity>
        <div wire:key="setup-{{ $step }}-{{ $target?->id }}" class="space-y-3">
        @if($received)
            <h2 role="status">{{ __('First log received!') }}</h2>
            <x-link class="btn primary" :href="'/'.$project.'?detail='.$received">{{ __('View log') }}</x-link>
        @elseif(!$target)
            <p>{{ __('Create a stream for each source you want to distinguish, such as your API or a background worker.') }}</p>
            <form wire:submit="addStream" class="flex flex-wrap gap-2">
                <input class="ctrl" wire:model="stream" required maxlength="80" aria-label="{{ __('Stream name') }}" placeholder="api-production">
                <button class="btn primary">{{ __('Add stream') }}</button>
            </form>
        @elseif($target->agents_only)
            <x-link class="btn primary" :href="'/'.$project.'/agents'">{{ __('Managed agents only') }} →</x-link>
        @elseif(!$target->active)
            @if(auth()->user()->admin)
            <x-link class="btn" href="/admin/agents">{{ __('Connect an agent without a stream key') }}</x-link>
            @else
            <p class="muted">{{ __('An instance administrator can route an agent without a stream key.') }}</p>
            @endif
            <p>{{ __('Generate a private key so your server can send logs to :stream.', ['stream'=>$target->name]) }}</p>
            <p class="muted">{{ __('Copy this key now. It will not be shown again.') }}</p>
            @if($target->key_expires_at)
                <x-link class="btn primary" :href="'/'.$project.'/settings'">{{ __('Streams and settings') }}</x-link>
            @else
                <button class="btn primary" wire:click="rotate({{ $target->id }}, false, true)" wire:loading.attr="disabled">{{ __('Create key') }}</button>
            @endif
        @else
            <div x-show="key" x-cloak class="space-y-2">
                <b>{{ __('Copy this key now. It will not be shown again.') }}</b>
                <pre tabindex="0" x-text="key"></pre>
                <button class="btn" @click="navigator.clipboard?.writeText(key).then(() => $dispatch('toast',{message:@js(__('Copied'))})).catch(() => $dispatch('toast',{type:'error',message:@js(__('Select and copy the code manually.'))}))" x-show="!!navigator.clipboard">{{ __('Copy') }}</button>
                <button class="btn" @click="key=''">{{ __('Hide') }}</button>
            </div>
            @if($target->ingest_mode==='standard')
            <p>{{ __('Run this in Bash on your server and paste the key when prompted. Input stays hidden.') }}</p>
            @php
                $command = '(' . PHP_EOL . 'export LOGIVELLE_URL='.escapeshellarg(rtrim(config('app.url'),'/')).PHP_EOL
                    .'read -rsp "Stream key: " LOGIVELLE_KEY; echo'.PHP_EOL.trim(file_get_contents(base_path('integrations/curl.sh'))).PHP_EOL.')';
            @endphp
            <x-snippet :label="$target->name.' · cURL'" :code="$command"/>
            @else
            <p>{{ __('Open Integrations to send a signed test.') }}</p>
            @endif
            <div class="line flex-wrap gap-2">
                <span class="muted" wire:poll.visible.5s>{{ __('Waiting for the first log…') }}</span>
                <x-link class="btn" :href="'/'.$project.'/integrations/'.$target->id">{{ __('Integrations') }}</x-link>
            </div>
            <details><summary>{{ __('No log yet?') }}</summary>
                <p>{{ __('Check the server URL and proxy. For HTTP 401, verify the stream key. If lost, rotate it in settings and update your senders.') }}</p>
                <x-link class="btn" :href="'/'.$project.'/settings'">{{ __('Streams and settings') }}</x-link>
            </details>
        @endif
        </div>
    </div>
</section>
