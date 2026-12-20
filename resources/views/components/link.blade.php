@props(['href'])
@php($active=($href==='/admin/storage' && request()->is('admin/storage/*')) || (($href==='/profile' && $attributes->has('class')) && request()->is('notifications','security')) || request()->is(ltrim($href,'/')?:'/'))
<a href="{{ $href }}" wire:navigate {{ $attributes->class(['active'=>$active && str_contains($attributes->get('class',''),'nav')]) }} @if($active) aria-current="page" @endif>{{ $slot }}@if($active && str_contains($attributes->get("class",""),"nav"))<span class="locator" aria-hidden="true"></span>@endif</a>
