@php($labels=['interval'=>'Sync interval','batch'=>'Batch size','buffer_percent'=>'Buffer','environment'=>'Default environment','disabled'=>'Disabled','inventories'=>'Detected sources','paths'=>'Files'])
<dl class="fleet-diff">
@forelse($changes as $field=>[$before,$after])
<dt>{{ __($labels[$field]??$field) }}</dt><dd><span class="muted">{{ $before===''?'—':$before }}</span> → <strong>{{ $after===''?'—':$after }}</strong></dd>
@empty<dt>{{ __('No changes') }}</dt>
@endforelse
</dl>
