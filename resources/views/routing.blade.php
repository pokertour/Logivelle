<x-frame>
<x-shell>
<x-slot:title>{{ __('Stream routing') }}</x-slot:title>
<livewire:routing :project="request()->route('project')" />
</x-shell>
</x-frame>
