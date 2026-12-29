@php
$scroll = "document.querySelector('.page-content')?.scrollIntoView()";
$name = $paginator->getPageName();
@endphp
<div>
@if($paginator->hasPages())
<nav class="pager" aria-label="{{ __('Pagination') }}">
<p class="muted">{{ __('Showing :from–:to of :total', ['from'=>$paginator->firstItem(),'to'=>$paginator->lastItem(),'total'=>$paginator->total()]) }}</p>
<div class="pager-pages">
<button type="button" class="btn" aria-label="{{ __('Previous page') }}" wire:click="previousPage('{{ $name }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" @disabled($paginator->onFirstPage())><flux:icon.chevron-left class="size-4"/></button>
@foreach($elements as $element)
@if(is_string($element))
<span class="muted" aria-hidden="true">{{ $element }}</span>
@else
@foreach($element as $page => $url)
<button type="button" class="btn" wire:key="paginator-{{ $name }}-{{ $page }}" @if($page === $paginator->currentPage()) aria-current="page" @else wire:click="gotoPage({{ $page }}, '{{ $name }}')" x-on:click="{{ $scroll }}" @endif>{{ $page }}</button>
@endforeach
@endif
@endforeach
<button type="button" class="btn" aria-label="{{ __('Next page') }}" wire:click="nextPage('{{ $name }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" @disabled(!$paginator->hasMorePages())><flux:icon.chevron-right class="size-4"/></button>
</div>
</nav>
@endif
</div>
