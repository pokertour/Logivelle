<form class="languages" method="post" aria-label="{{ __('Language') }}">
@csrf
@foreach(['fr'=>'Français','en'=>'English'] as $code=>$label)
<button formaction="/language/{{ $code }}" title="{{ $label }}" aria-label="{{ $label }}" aria-pressed="{{ app()->isLocale($code)?'true':'false' }}" @disabled(app()->isLocale($code))>{{ strtoupper($code) }}</button>
@endforeach
</form>
