@php
$scroll = "document.querySelector('.page-content')?.scrollIntoView()";
$name = $paginator->getPageName();
@endphp
<div>
@if($paginator->hasPages())
<nav class="pager" aria-label="{{ __('Pagination') }}">
<button type="button" class="btn" wire:click="previousPage('{{ $name }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" @disabled($paginator->onFirstPage())>{!! __('pagination.previous') !!}</button>
<button type="button" class="btn" wire:click="nextPage('{{ $name }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" @disabled(!$paginator->hasMorePages())>{!! __('pagination.next') !!}</button>
</nav>
@endif
</div>
