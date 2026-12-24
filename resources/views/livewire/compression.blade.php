<div class="space-y-3 border-t border-current/10 pt-4" wire:poll.visible.60s>
    <h2><flux:icon.circle-stack class="cue green"/>{{ __('Archive compression') }}</h2>
    <div class="grid gap-3 sm:grid-cols-2">
        @foreach(['zstd'=>'Zstandard · 3','gzip'=>'gzip · 6'] as $key=>$label)
            @php($usage=$codecs->firstWhere('codec',$key))
            <div class="panel p-4">
                <div class="line"><strong>{{ $label }}</strong>@if($app->archive_codec===$key)<span class="tech-tag">{{ __('Selected') }}</span>@endif</div>
                <p class="font-mono mt-2">{{ number_format($usage?->stored??0,0,'.',' ') }} B</p>
                <small class="muted">{{ __('Blocks') }} · {{ $usage?->blocks??0 }}</small>
            </div>
        @endforeach
    </div>
    @if(!\App\ArchiveCodec::available())<p role="alert">{{ __('Install /usr/bin/zstd to read Zstandard blocks. New blocks fall back to gzip.') }}</p>@endif
    @if($app->repack_failed)<p role="alert">{{ __('Conversion paused after an error. Verify archives and storage access before retrying.') }}</p>@endif
    @if($app->repack)
        <div class="line"><span>{{ __('Conversion in progress') }} · {{ $codecs->where('codec','!=',$app->archive_codec)->sum('blocks') }}</span>
        <button class="btn" wire:click="compression('{{ $app->archive_codec }}',false)">{{ __('Stop conversion') }}</button></div>
    @else
        <form class="space-y-3" x-data="{codec:@js($app->archive_codec),convert:false}" @submit.prevent="$wire.compression(codec, convert)">
            <div class="line flex-wrap gap-2">
                <label>{{ __('New blocks') }}
                    <select class="ctrl" x-model="codec"><option value="zstd" @disabled(!\App\ArchiveCodec::available())>Zstandard · 3</option><option value="gzip">gzip · 6</option></select>
                </label>
                <button class="btn primary">{{ __('Apply') }}</button>
            </div>
            <label class="flex items-center gap-2"><input type="checkbox" x-model="convert">{{ __('Also convert existing blocks in the background') }}</label>
        </form>
    @endif
    <small class="muted">{{ __('Up to 10 blocks every five minutes. Each replacement is verified before switching. Allow temporary space for both copies.') }}</small>
</div>
