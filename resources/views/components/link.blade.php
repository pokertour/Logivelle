@props(['href'])
@php($active=request()->is(ltrim($href,'/')?:'/') || (is_numeric(trim($href,'/')) && request()->is(trim($href,'/').'/settings')))
<a href="{{ $href }}" wire:navigate {{ $attributes->class(['active'=>$active && str_contains($attributes->get('class',''),'nav')]) }} @if($active) aria-current="page" @endif>{{ $slot }}@if($active && str_contains($attributes->get("class",""),"nav"))<span class="locator" aria-hidden="true"></span>@endif</a>
