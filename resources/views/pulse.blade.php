<x-frame>
<x-shell>
<x-slot:title>{{ __('Logivelle Pulse') }}</x-slot:title>
<livewire:pulse :project="request()->route('project')" />
</x-shell>
</x-frame>
