@props(['counts'])
<div class="flex flex-wrap gap-3">
@forelse($counts as $code=>$hits)
<span class="btn">HTTP {{ $code }} · {{ __([201=>'Accepted',204=>'OK',401=>'Unauthorized',403=>'Ingestion paused',413=>'Too large',415=>'Content type',422=>'Invalid format',429=>'Rate limit'][$code]??'Response') }} × {{ $hits }}</span>
@empty<span class="muted">{{ __('No requests recorded') }}</span>@endforelse
</div>
