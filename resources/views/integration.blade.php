<x-frame>
<x-shell>
<x-slot:title>{{ __('Integrations') }}</x-slot:title>
<livewire:integration :project="request()->route('project')" :stream="request()->route('stream')" />
</x-shell>
</x-frame>
