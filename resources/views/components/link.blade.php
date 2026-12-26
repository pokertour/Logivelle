@props(['href'])
@php
    $nav = in_array('nav', explode(' ', $attributes->get('class', '')), true);
    $active = request()->is(ltrim($href, '/') ?: '/')
        || ($href === '/admin' && request()->is('admin/users/*'))
        || ($href === '/admin/storage' && request()->is('admin/storage/*'))
        || ($nav && $href === '/profile' && request()->is('notifications', 'security'))
        || ($nav && $href === '/'.request()->segment(1).'/settings' && request()->is('*/routing', '*/integrations/*'));
@endphp
<a href="{{ $href }}" wire:navigate {{ $attributes->class(['active'=>$active && $nav]) }} @if($active) aria-current="page" @endif>{{ $slot }}@if($active && $nav)<span class="locator" aria-hidden="true"></span>@endif</a>
