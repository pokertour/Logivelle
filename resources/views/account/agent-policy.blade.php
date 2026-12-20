<form data-panel-form method="post" action="/admin/agents/deploy" class="agent-policy">@csrf
<input name="ids[]" type="hidden" value="{{ $agent->id }}">
<label>{{ __('Update mode') }}<select name="policy" class="ctrl block">
@foreach(['manual','automatic','scheduled'] as $mode)<option value="{{ $mode }}" @selected($mode===$agent->policy)>{{ $mode==='automatic' ? __('Automatic updates') : __($mode) }}</option>@endforeach
</select></label>
<label>{{ __('Day') }}<select name="weekday" class="ctrl block">@foreach(range(1,7) as $day)<option value="{{ $day }}" @selected($day===$agent->weekday)>{{ now()->startOfWeek(1)->addDays($day-1)->translatedFormat('l') }}</option>@endforeach</select></label>
<label>UTC<select class="ctrl block" name="hour">@foreach(range(0,23) as $hour)<option value="{{ $hour }}" @selected($hour===$agent->hour)>{{ sprintf('%02d:00',$hour) }}</option>@endforeach</select></label>
<label>{{ __('Dedicated to') }}<select class="ctrl block" name="dedicated_to"><option value="">{{ __('Shared') }}</option>
@foreach($projects as $id=>$name)<option value="{{ $id }}" @selected($id===$agent->dedicated_to)>{{ $name }}</option>@endforeach
</select></label>
<button name="action" value="configure" class="btn">{{ __('Save') }}</button></form>
