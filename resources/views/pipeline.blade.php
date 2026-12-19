<x-frame>
<x-shell>
<x-slot:title>{{ __('Parsing & storage') }}</x-slot:title>
<livewire:pipeline :project="request()->route('project')" />
</x-shell>
</x-frame>
