@props(['sidebar'=>false])
@foreach(\App\AdminSections::LINKS as $path=>$label)
<x-link :class="$sidebar?'nav':''" :href="$path">{{ __($label) }}</x-link>
@endforeach
