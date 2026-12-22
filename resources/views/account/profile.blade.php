<div class="space-y-4" data-panel>
<section class="card line">
<div class="min-w-0 break-all"><h2>{{ auth()->user()->name }}</h2><p class="muted">{{ auth()->user()->email }}</p></div>
<span class="state">{{ auth()->user()->admin?__('Administrator'):__('Member') }}</span>
</section>
<form x-on:submit.prevent="$wire.widgets(Array.from($el.querySelectorAll('input:checked'), item => item.value))" class="card space-y-3" action="/profile/dashboard" method="post">@csrf
<h2><flux:icon.squares-2x2 class="cue green"/>{{ __('Dashboard widgets') }}</h2>
<div class="widget-choices">
@foreach(['events'=>'Events','incidents'=>'Incidents','active'=>'Active incidents','errors'=>'Errors','chart'=>'Hourly activity'] as $key=>$label)
<label><input name="widgets[]" type="checkbox" value="{{ $key }}" @checked(!auth()->user()->dashboard||in_array($key,json_decode(auth()->user()->dashboard,true)))> {{ __($label) }}</label>
@endforeach
</div><button class="btn primary">{{ __('Save') }}</button></form>
@include('account.mcp',['global'=>false])
<livewire:account :profile="true"/>
</div>
