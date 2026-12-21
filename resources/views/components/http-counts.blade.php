@props(['counts'])
<div class="http-results">
@forelse($counts as $code=>$hits)
<span @class(['http-result','positive'=>$code>=200 && $code<300,'caution'=>$code>=400])>
    <b>HTTP {{ $code }}</b> {{ __([201=>'Accepted',204=>'OK',401=>'Unauthorized',403=>'Forbidden',409=>'Conflict',413=>'Too large',415=>'Content type',422=>'Invalid format',429=>'Rate limit'][$code]??'Response') }} <strong>× {{ $hits }}</strong>
</span>
@empty<span class="muted">{{ __('No requests recorded') }}</span>@endforelse
</div>
