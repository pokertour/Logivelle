<!doctype html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><title>Logivelle · {{ __('Activity report') }}</title>
<style>
body{font:12px "DejaVu Sans",sans-serif;color:#142339;margin:28px}h1{font-size:23px;margin:6px 0}h2{font-size:14px;color:#09675e;margin:20px 0 6px}table{width:100%;border-collapse:collapse;table-layout:fixed}td,th{padding:6px;border-bottom:1px solid #d5dee8;word-wrap:break-word;text-align:right}td:first-child,th:first-child{text-align:left;width:40%}th{background:#edf4f6}section{page-break-inside:avoid}small{color:#49617a}
</style></head><body>
<b>LOGIVELLE / {{ __(\App\Reports::PERIODS[$report['cadence']]) }}</b>
<h1>{{ $report['application'] ?? __('All applications') }}</h1>
{{ $report['from'] }} – {{ \Carbon\CarbonImmutable::parse($report['until'])->subDay()->toDateString() }} UTC
@if($report['previous']) · {{ __('Previous period') }} {{ $report['previous_from'] }} – {{ \Carbon\CarbonImmutable::parse($report['from'])->subDay()->toDateString() }} UTC @endif
<h2>{{ __('Activity report') }}</h2>
<table><tr><th>{{ __('Metric') }}</th><th>{{ __('Current') }}</th>@if($report['previous'])<th>{{ __('Previous') }}</th><th>{{ __('Change') }}</th>@endif</tr>
@foreach($report['current'] as $key=>$total)
<tr><td>{{ __(ucfirst($key)) }}</td><td>{{ $total }}</td>@if($report['previous'])<td>{{ $report['previous'][$key] }}</td><td>{{ sprintf('%+d',$total-$report['previous'][$key]) }}</td>@endif</tr>
@endforeach</table>
<h2>{{ $report['application']===null?__('Applications'):__('Streams') }}</h2>
<table><tr><th>{{ __('Name') }}</th><th>{{ __('Events') }}</th><th>{{ __('Errors') }}</th><th>{{ __('Incidents') }}</th></tr>
@foreach($report['sources'] as $row)<tr><td>{{ $row->name }}</td><td>{{ $row->events }}</td><td>{{ $row->errors }}</td><td>{{ $row->incidents }}</td></tr>@endforeach</table>
@foreach(['top_errors'=>'Top errors','top_incidents'=>'Top incidents'] as $key=>$title)
<section><h2>{{ __($title) }}</h2><table>
@forelse($report[$key] as $row)<tr><td>{{ $row->application }} / {{ $row->stream }}</td><td>#{{ $row->issue_id }}</td><td>× {{ $row->hits }}</td></tr>
@empty<tr><td>—</td></tr>@endforelse</table></section>
@endforeach
<p><small>{{ __('Based on retained events and current incident thresholds.') }}</small></p>
</body></html>
