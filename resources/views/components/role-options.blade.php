@props(['selected'=>'reader'])
@foreach(['reader'=>'Reader','developer'=>'Developer','admin'=>'Application administrator'] as $value=>$label)
<option value="{{ $value }}" @selected($selected===$value)>{{ __($label) }}</option>
@endforeach
