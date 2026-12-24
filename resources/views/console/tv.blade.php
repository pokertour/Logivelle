<div x-cloak x-show="tv" class="tv-bar line">
    <strong>{{ $current?->name ?? __('Overview') }} · {{ $views->firstWhere('id',$viewId)?->name }}</strong>
    <div class="flex flex-wrap gap-2">
        <select class="ctrl" x-model.number="seconds" @change="$nextTick(()=>restart())" aria-label="{{ __('Rotation interval') }}">
            @foreach([15,30,60,120] as $duration)<option value="{{ $duration }}">{{ $duration }} s</option>@endforeach
        </select>
        <button class="btn" @click="paused=!paused;restart()" x-text="paused?@js(__('Resume')):@js(__('Pause'))"></button>
        <button class="btn" @click="advance();restart()" :disabled="busy">{{ __('Next dashboard') }} →</button>
        <button class="btn" @click="leave()">{{ __('Exit') }} ×</button>
    </div>
</div>
